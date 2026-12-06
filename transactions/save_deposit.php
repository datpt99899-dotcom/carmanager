<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/helpers.php";
require_perm('gd.coc');
require_post();

const PAY_METHODS = ['cash', 'bank', 'loan'];
$back = 'transactions/index.php';
$manhanvien = get_current_employee_id($pdo);
$makhachhang = (int)($_POST['makhachhang'] ?? 0);
$khachMoi = (int)($_POST['khach_moi'] ?? 0) === 1;
$tenKhachMoi = trim((string)($_POST['khach_hoten'] ?? ''));
$sdtKhachMoi = preg_replace('/\s+/', '', trim((string)($_POST['khach_sdt'] ?? '')));
$diachiKhachMoi = trim((string)($_POST['khach_diachi'] ?? ''));
$maxe = (int)($_POST['maxe'] ?? 0);
$giaban_chot = parse_money_input($_POST['giaban_chot'] ?? '');   // null = lấy giá bán dự kiến của xe
$tiencoc_ban = parse_money_input($_POST['tiencoc_ban'] ?? '');
$hinhthuc = (string)($_POST['hinhthucthanhtoan'] ?? 'cash');   // hình thức DỰ KIẾN cho phần còn lại (cash/bank/loan)
$hinhthucCoc = (string)($_POST['hinhthuc_coc'] ?? 'cash');     // hình thức NHẬN TIỀN CỌC (cash/bank): bản cũ ghi nhầm cả "Trả góp" vào đây

try {
  if ($manhanvien <= 0) throw new RuntimeException('Tài khoản của bạn chưa có hồ sơ nhân viên nên không thể lập phiếu.');
  if ($maxe <= 0) throw new RuntimeException('Vui lòng chọn xe cần nhận cọc.');
  if (!$khachMoi && $makhachhang <= 0) throw new RuntimeException('Vui lòng chọn khách hàng hoặc bấm "+ Khách mới nhanh".');
  if ($khachMoi) {
    if ($tenKhachMoi === '' || !preg_match('/^0\d{8,10}$/', $sdtKhachMoi)) {
      throw new RuntimeException('Khách mới cần nhập đủ Họ tên và Số điện thoại hợp lệ (9–11 chữ số, bắt đầu bằng 0).');
    }
  }
  if (!in_array($hinhthuc, PAY_METHODS, true)) throw new RuntimeException('Hình thức thanh toán không hợp lệ.');
  if (!in_array($hinhthucCoc, ['cash', 'bank'], true)) throw new RuntimeException('Tiền cọc chỉ nhận bằng tiền mặt hoặc chuyển khoản (không thể "Trả góp").');
  if ($tiencoc_ban === null || $tiencoc_ban <= 0) throw new RuntimeException('Tiền cọc phải lớn hơn 0.');

  $pdo->beginTransaction();
  if ($khachMoi) {
    $chkKh = $pdo->prepare('SELECT makhachhang FROM khachhang WHERE sodienthoai = ? LIMIT 1');
    $chkKh->execute([$sdtKhachMoi]);
    $foundKh = (int)($chkKh->fetchColumn() ?: 0);
    if ($foundKh > 0) {
      $makhachhang = $foundKh;
    } else {
      $insKh = $pdo->prepare('INSERT INTO khachhang (hoten, sodienthoai, diachi, nguonkhach, nhanvien_phutrach) VALUES (?, ?, ?, ?, ?)');
      $insKh->execute([$tenKhachMoi, $sdtKhachMoi, $diachiKhachMoi !== '' ? $diachiKhachMoi : null, 'Khách đặt cọc tại showroom', $manhanvien]);
      $makhachhang = (int)$pdo->lastInsertId();
    }
  } else {
    $st = $pdo->prepare('SELECT 1 FROM khachhang WHERE makhachhang = ?'); $st->execute([$makhachhang]);
    if (!$st->fetchColumn()) throw new RuntimeException('Khách hàng không tồn tại.');
  }

  $st = $pdo->prepare('SELECT trangthai, giaban_dukien, bienso FROM xe WHERE maxe = ? FOR UPDATE'); $st->execute([$maxe]);
  $car = $st->fetch();
  if (!$car) throw new RuntimeException('Không tìm thấy xe.');
  if ($car['trangthai'] !== 'READY') throw new RuntimeException('Xe ' . $car['bienso'] . ' không ở trạng thái "Sẵn sàng bán" nên không thể đặt cọc.');

  $price = $giaban_chot ?? (float)($car['giaban_dukien'] ?? 0);
  if ($price <= 0) throw new RuntimeException('Xe chưa có giá bán. Hãy nhập giá bán chốt hoặc cập nhật giá bán dự kiến của xe.');
  if ($tiencoc_ban > $price) throw new RuntimeException('Tiền cọc không được lớn hơn giá bán chốt.');
  car_check_price_floor($pdo, $maxe, $price);   // FR-14: dưới giá sàn chỉ Quản lý/Giám đốc

  $pdo->prepare("INSERT INTO phieuban (maxe, makhachhang, manhanvien, giaban_chot, tiencoc_ban, hinhthucthanhtoan, hinhthuc_coc, trangthai_giaodich)
                 VALUES (?,?,?,?,?,?,?, 'DEPOSITED')")
      ->execute([$maxe, $makhachhang, $manhanvien, $price, $tiencoc_ban, $hinhthuc, $hinhthucCoc]);
  $maphieuban = (int)$pdo->lastInsertId();

  car_set_status($pdo, $maxe, 'DEPOSITED', $manhanvien, 'Đặt cọc');
  ledger_add($pdo, 'THU', 'COC_BAN', $tiencoc_ban, 'Thu tiền cọc bán xe', $hinhthucCoc, $manhanvien, ['maphieuban' => $maphieuban]);
  audit_log($pdo, 'DAT_COC', 'phieuban', $maphieuban, ['maxe' => $maxe, 'makhachhang' => $makhachhang, 'giaban_chot' => $price, 'tiencoc' => $tiencoc_ban]);

  $pdo->commit();
  flash_set('success', 'Tạo phiếu đặt cọc thành công.');
} catch (RuntimeException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  flash_set('error', $e->getMessage());
} catch (PDOException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  if ($e->getCode() === '23000') flash_set('error', 'Xe này đang có phiếu cọc/bán còn hiệu lực (có thể vừa được người khác đặt).');
  else { error_log('save_deposit: ' . $e->getMessage()); flash_set('error', 'Không tạo được phiếu cọc. Vui lòng thử lại.'); }
}
redirect($back);
