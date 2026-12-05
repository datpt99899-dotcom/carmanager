<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/helpers.php";
require_once __DIR__ . "/../config/finance.php";
require_perm('gd.ban');
require_post();

$back = 'transactions/index.php';
$manhanvien = get_current_employee_id($pdo);
$maphieuban = (int)($_POST['maphieuban'] ?? 0);
$giaban_nhap = parse_money_input($_POST['giaban_chot'] ?? '');   // null = giữ giá đã chốt lúc đặt cọc
$hinhthuc = (string)($_POST['hinhthucthanhtoan'] ?? 'cash');
$trangthaivay = trim((string)($_POST['trangthaivay'] ?? ''));
$nganHang = trim((string)($_POST['ngan_hang'] ?? ''));
$tienVay = parse_money_input($_POST['tien_vay'] ?? '');
$hanGiaiNgan = trim((string)($_POST['han_giai_ngan'] ?? ''));
$hinhthucThu = (string)($_POST['hinhthuc_thu'] ?? 'cash'); // hình thức khách trả phần của mình ngay khi bán (khi vay)
$noidungbangiao = trim((string)($_POST['noidungbangiao'] ?? ''));

try {
  if ($manhanvien <= 0) throw new RuntimeException('Tài khoản của bạn chưa có hồ sơ nhân viên nên không thể xác nhận bán.');
  if ($maphieuban <= 0) throw new RuntimeException('Vui lòng chọn phiếu cọc cần xác nhận bán.');
  if (!in_array($hinhthuc, ['cash', 'bank', 'loan'], true)) throw new RuntimeException('Hình thức thanh toán không hợp lệ.');
  if (mb_strlen($trangthaivay) > 20) throw new RuntimeException('Trạng thái vay quá dài (tối đa 20 ký tự).');
  if (!in_array($hinhthucThu, ['cash', 'bank'], true)) throw new RuntimeException('Hình thức thu tiền không hợp lệ.');
  if (mb_strlen($noidungbangiao) > 2000) throw new RuntimeException('Nội dung bàn giao quá dài.');

  $pdo->beginTransaction();
  $st = $pdo->prepare('SELECT * FROM phieuban WHERE maphieuban = ? FOR UPDATE'); $st->execute([$maphieuban]); $p = $st->fetch();
  if (!$p || $p['trangthai_giaodich'] !== 'DEPOSITED') throw new RuntimeException('Phiếu không ở trạng thái "Đã cọc" nên không thể xác nhận bán.');
  $maxe = (int)$p['maxe'];

  $price = $giaban_nhap ?? (float)$p['giaban_chot'];
  if ($price <= 0) throw new RuntimeException('Giá bán phải lớn hơn 0.');
  $coc = (float)$p['tiencoc_ban'];
  if ($price + 0.004 < $coc) throw new RuntimeException('Giá bán chốt không được thấp hơn số tiền khách đã cọc.');
  car_check_price_floor($pdo, $maxe, $price);   // FR-14: dưới giá sàn chỉ Quản lý/Giám đốc

  $gv = $pdo->prepare('SELECT giavon FROM xe WHERE maxe = ? FOR UPDATE'); $gv->execute([$maxe]);
  $giavonChot = (float)$gv->fetchColumn(); // chụp giá vốn lúc bán: lợi nhuận đã chốt không đổi theo thay đổi sau này
  $conLai = round($price - $coc, 2);
  $laVay = $hinhthuc === 'loan';
  $maNganHang = null; $phanKhachTra = $conLai;
  if ($laVay) {
    // Bán trả góp: chỉ xác nhận khi NGÂN HÀNG ĐÃ DUYỆT; phần ngân hàng giải ngân là CÔNG NỢ PHẢI THU (chưa phải tiền đã thu).
    if ($trangthaivay !== 'APPROVED') throw new RuntimeException('Chỉ xác nhận bán trả góp khi ngân hàng đã duyệt khoản vay (trạng thái vay = "Đã duyệt"). Nếu khoản vay bị từ chối hoặc đang chờ, hãy đổi hình thức thanh toán hoặc chờ kết quả.');
    if (mb_strlen($nganHang) < 2 || mb_strlen($nganHang) > 150) throw new RuntimeException('Vui lòng nhập tên ngân hàng cho vay (2–150 ký tự).');
    if ($tienVay === null || $tienVay <= 0) throw new RuntimeException('Số tiền ngân hàng giải ngân phải lớn hơn 0.');
    if ($tienVay > $conLai + 0.004) throw new RuntimeException('Số tiền vay (' . money($tienVay) . ') không được lớn hơn số còn phải thanh toán sau cọc (' . money($conLai) . ').');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $hanGiaiNgan) || !checkdate((int)substr($hanGiaiNgan, 5, 2), (int)substr($hanGiaiNgan, 8, 2), (int)substr($hanGiaiNgan, 0, 4)) || $hanGiaiNgan < date('Y-m-d'))
      throw new RuntimeException('Hạn ngân hàng giải ngân phải là một ngày hợp lệ, từ hôm nay trở đi.');
    $maNganHang = ensure_partner($pdo, $nganHang, 'ngan_hang');
    $phanKhachTra = round($conLai - $tienVay, 2);
  } else {
    $trangthaivay = '';
  }

  $pdo->prepare("UPDATE phieuban SET giaban_chot=?, hinhthucthanhtoan=?, trangthaivay=?, nganhang_hotro=?, trangthai_giaodich='SOLD', ngayban=NOW(), giavon_chot=? WHERE maphieuban=?")
      ->execute([$price, $hinhthuc, $trangthaivay ?: null, $maNganHang, $giavonChot, $maphieuban]);
  car_set_status($pdo, $maxe, 'SOLD', $manhanvien, 'Xác nhận bán');

  // Sổ giao dịch: chỉ THU phần khách trả NGAY (giá bán − cọc − phần ngân hàng giải ngân). Cọc đã THU lúc đặt cọc.
  if ($phanKhachTra > 0) {
    ledger_add($pdo, 'THU', 'THANH_TOAN_BAN', $phanKhachTra, 'Thu tiền bán xe (phần khách trả sau cọc)', $laVay ? $hinhthucThu : $hinhthuc, $manhanvien, ['maphieuban' => $maphieuban]);
  }
  if ($laVay) {
    debt_create($pdo, 'PHAI_THU', 'NGAN_HANG', $maNganHang, $nganHang, $maphieuban, null, $tienVay, $hanGiaiNgan, $manhanvien, 'Giải ngân khoản vay mua xe');
  }
  if ($noidungbangiao !== '') {
    $pdo->prepare('INSERT INTO bangiaoxe (maphieuban, noidungbangiao) VALUES (?, ?)')->execute([$maphieuban, $noidungbangiao]);
  }
  audit_log($pdo, 'XAC_NHAN_BAN', 'phieuban', $maphieuban, ['maxe' => $maxe, 'giaban_da_chot' => (float)$p['giaban_chot'], 'giaban_cuoi' => $price, 'tiencoc' => $coc, 'thu_them' => max(0, $phanKhachTra), 'ngan_hang_giai_ngan' => $laVay ? $tienVay : 0]);

  $pdo->commit();
  flash_set('success', 'Xác nhận bán xe thành công.' . ($laVay ? ' Ngân hàng ' . $nganHang . ' sẽ giải ngân ' . money($tienVay) . ' (đã ghi vào Công nợ).' : ''));
} catch (RuntimeException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  flash_set('error', $e->getMessage());
} catch (PDOException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  if ($e->getCode() === '23000' && stripos($e->getMessage(), 'bangiaoxe') !== false) flash_set('error', 'Phiếu này đã có biên bản bàn giao.');
  else { error_log('save_sale: ' . $e->getMessage()); flash_set('error', 'Không xác nhận được. Vui lòng thử lại.'); }
}
redirect($back);
