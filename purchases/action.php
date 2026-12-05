<?php
// Mọi thao tác ghi của quy trình thu mua đi qua đây. Mỗi hành động có quyền riêng, chạy trong một transaction,
// khóa dòng đề xuất (FOR UPDATE) nên hai người thao tác cùng lúc không làm hỏng dữ liệu.
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/purchase.php';
require_once __DIR__ . '/../config/finance.php';
require_post();

$id = (int)($_POST['id'] ?? 0);
$action = (string)($_POST['action'] ?? '');
$note = trim((string)($_POST['note'] ?? ''));
$nv = get_current_employee_id($pdo);
$role = $_SESSION['user']['role'] ?? '';
$today = date('Y-m-d');
$PERM = ['add_inspection' => 'kiemdinh.tao', 'add_version' => 'mua.tao', 'submit' => 'mua.tao', 'reopen_edit' => 'mua.tao',
         'approve' => 'mua.duyet', 'reject' => 'mua.duyet', 'need_more' => 'mua.duyet', 'cancel' => 'mua.huy',
         'pay_deposit' => 'mua.chi', 'refund_deposit' => 'mua.chi', 'complete' => 'mua.hoantat', 'reopen_new' => 'xe.molai'];
if (!isset($PERM[$action])) { flash_set('error', 'Thao tác không hợp lệ.'); redirect('purchases/index.php'); }
require_perm($PERM[$action]);

$redirectTo = 'purchases/view.php?id=' . $id;
try {
  if ($nv <= 0) throw new RuntimeException('Tài khoản của bạn chưa có hồ sơ nhân viên.');
  $pdo->beginTransaction();
  $st = $pdo->prepare('SELECT * FROM phieunhap WHERE maphieunhap = ? FOR UPDATE'); $st->execute([$id]); $p = $st->fetch(PDO::FETCH_ASSOC);
  if (!$p) throw new RuntimeException('Không tìm thấy đề xuất mua.');
  $ver = purchase_latest_version($pdo, $id);
  $msg = 'Đã thực hiện.';
  $needNote = function (int $min = 5) use ($note) { if (mb_strlen($note) < $min || mb_strlen($note) > 255) throw new RuntimeException("Vui lòng nhập lý do ({$min}–255 ký tự)."); };
  $notOwnDecision = function () use ($p, $nv) {
    if (policy_value($GLOBALS['pdo'], 'MAKER_CHECKER', '1') === '1' && (int)$p['manhanvien'] === $nv)
      throw new RuntimeException('Người lập đề xuất không được tự duyệt/từ chối đề xuất của chính mình (chính sách tách nhiệm vụ).');
  };

  switch ($action) {
    case 'add_inspection': {
      if (!in_array($p['trangthai'], ['NHAP', 'CAN_BO_SUNG'], true)) throw new RuntimeException('Chỉ ghi kiểm định khi đề xuất ở trạng thái Nháp hoặc Cần bổ sung.');
      $ketqua = (string)($_POST['ketqua'] ?? ''); $ngay = trim((string)($_POST['ngaykiemdinh'] ?? $today));
      if (!in_array($ketqua, ['DAT', 'DAT_CO_DIEU_KIEN', 'KHONG_DAT'], true)) throw new RuntimeException('Kết quả kiểm định không hợp lệ.');
      if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ngay) || !checkdate((int)substr($ngay, 5, 2), (int)substr($ngay, 8, 2), (int)substr($ngay, 0, 4)) || $ngay > $today) throw new RuntimeException('Ngày kiểm định không hợp lệ (không được ở tương lai).');
      $rows = []; $serious = 0;
      foreach ((array)($_POST['hm_ten'] ?? []) as $i => $ten) {
        $ten = trim((string)$ten); if ($ten === '') continue;
        $muc = (string)($_POST['hm_mucdo'][$i] ?? 'BINH_THUONG'); $cp = $_POST['hm_chiphi'][$i] ?? 0;
        if (!in_array($muc, ['BINH_THUONG', 'LUU_Y', 'NGHIEM_TRONG'], true)) throw new RuntimeException('Mức độ hạng mục không hợp lệ.');
        if (!is_numeric($cp) || (float)$cp < 0 || (float)$cp > 1e11) throw new RuntimeException('Chi phí dự kiến của "' . $ten . '" không hợp lệ.');
        if (mb_strlen($ten) > 100) throw new RuntimeException('Tên hạng mục tối đa 100 ký tự.');
        if ($muc === 'NGHIEM_TRONG') $serious = 1;
        $rows[] = [trim((string)($_POST['hm_nhom'][$i] ?? '')) ?: 'Chung', $ten, trim((string)($_POST['hm_tinhtrang'][$i] ?? '')) ?: null, $muc, (float)$cp];
      }
      if (!$rows) throw new RuntimeException('Phải có ít nhất một hạng mục kiểm định.');
      $pdo->prepare('INSERT INTO kiemdinh_xe (maxe, maphieunhap, nguoikiemdinh, ngaykiemdinh, ketqua, co_loi_nghiem_trong, ghichu) VALUES (?,?,?,?,?,?,?)')
          ->execute([$p['maxe'], $id, $nv, $ngay, $ketqua, $serious, $note !== '' ? $note : null]);
      $kd = (int)$pdo->lastInsertId();
      $ins = $pdo->prepare('INSERT INTO hangmuc_kiemdinh (makiemdinh, nhom, ten_hangmuc, tinhtrang, mucdo, chiphi_dukien) VALUES (?,?,?,?,?,?)');
      foreach ($rows as $r) $ins->execute(array_merge([$kd], $r));
      audit_log($pdo, 'KIEM_DINH_XE', 'phieunhap', $id, ['ketqua' => $ketqua, 'so_hangmuc' => count($rows), 'loi_nghiem_trong' => $serious]);
      $msg = 'Đã ghi nhận kiểm định.'; break;
    }
    case 'add_version': {
      if ($p['trangthai'] !== 'NHAP') throw new RuntimeException('Chỉ lập dự toán khi đề xuất ở trạng thái Nháp.');
      $n = [];
      foreach (['gia_dexuat_mua', 'gia_ban_kyvong', 'chiphi_sau_mua', 'chiphi_ban', 'chiphi_von_thue', 'loinhuan_muctieu'] as $k) {
        $v = $_POST[$k] ?? ''; if (!is_numeric($v) || (float)$v < 0 || (float)$v > 1e12) throw new RuntimeException('Giá trị "' . $k . '" không hợp lệ.');
        $n[$k] = (float)$v;
      }
      if ($n['gia_dexuat_mua'] <= 0 || $n['gia_ban_kyvong'] <= 0) throw new RuntimeException('Giá đề xuất mua và giá bán kỳ vọng phải lớn hơn 0.');
      $max = purchase_max_price($n['gia_ban_kyvong'], $n['chiphi_sau_mua'], $n['chiphi_ban'], $n['chiphi_von_thue'], $n['loinhuan_muctieu']);
      if ($max <= 0) throw new RuntimeException('Với các chi phí và lợi nhuận mục tiêu này, giá mua tối đa ≤ 0: không có phương án mua có lãi.');
      if ($n['gia_dexuat_mua'] > $max) throw new RuntimeException('Giá đề xuất mua (' . money($n['gia_dexuat_mua']) . ') vượt giá mua tối đa (' . money($max) . ').');
      $no = ($ver ? (int)$ver['sophienban'] : 0) + 1;
      $pdo->prepare('INSERT INTO phienban_dexuat (maphieunhap, sophienban, gia_dexuat_mua, gia_ban_kyvong, chiphi_sau_mua, chiphi_ban, chiphi_von_thue, loinhuan_muctieu, gia_mua_toida, ghichu, nguoitao) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
          ->execute([$id, $no, $n['gia_dexuat_mua'], $n['gia_ban_kyvong'], $n['chiphi_sau_mua'], $n['chiphi_ban'], $n['chiphi_von_thue'], $n['loinhuan_muctieu'], $max, $note !== '' ? mb_substr($note, 0, 255) : null, $nv]);
      audit_log($pdo, 'LAP_DU_TOAN_MUA', 'phieunhap', $id, array_merge($n, ['phienban' => $no, 'gia_mua_toida' => $max]));
      $msg = 'Đã lập dự toán phiên bản ' . $no . '. Giá mua tối đa: ' . money($max) . '.'; break;
    }
    case 'submit': {
      if ($p['trangthai'] !== 'NHAP') throw new RuntimeException('Chỉ trình duyệt được đề xuất ở trạng thái Nháp.');
      $c = $pdo->prepare('SELECT COUNT(*) FROM kiemdinh_xe WHERE maphieunhap = ?'); $c->execute([$id]);
      if ((int)$c->fetchColumn() < 1) throw new RuntimeException('Cần ít nhất một biên bản kiểm định trước khi trình duyệt.');
      if (!$ver || (int)$ver['dakhoa'] === 1) throw new RuntimeException('Cần lập một phiên bản dự toán mới trước khi trình duyệt.');
      if ($p['hinhthucgiayto'] === null || $p['hinhthucgiayto'] === '') throw new RuntimeException('Chưa có hình thức giấy tờ.');
      $pdo->prepare('UPDATE phienban_dexuat SET dakhoa = 1 WHERE maphienban = ?')->execute([$ver['maphienban']]);
      $pdo->prepare('UPDATE phieunhap SET ngaytrinh = NOW() WHERE maphieunhap = ?')->execute([$id]);
      purchase_set_status($pdo, $id, 'CHO_DUYET', $nv, 'Trình duyệt dự toán v' . $ver['sophienban']);
      $msg = 'Đã trình duyệt. Dự toán phiên bản ' . $ver['sophienban'] . ' đã khóa.'; break;
    }
    case 'approve': {
      if ($p['trangthai'] !== 'CHO_DUYET' || !$ver) throw new RuntimeException('Chỉ duyệt được đề xuất đang chờ duyệt.');
      $notOwnDecision();
      $limit = (float)policy_value($pdo, 'HAN_MUC_DUYET_MUA', '0');
      if ($role !== 'giamdoc' && (float)$ver['gia_dexuat_mua'] > $limit)
        throw new RuntimeException('Giá đề xuất ' . money($ver['gia_dexuat_mua']) . ' vượt hạn mức duyệt của Quản lý (' . money($limit) . '). Cần Tổng Giám đốc duyệt.');
      $days = max(1, (int)policy_value($pdo, 'HAN_HIEU_LUC_DE_XUAT_MUA', '7'));
      $pdo->prepare('UPDATE phieunhap SET nguoiduyet = ?, ngayduyet = NOW(), lydo_duyet = ?, han_hieu_luc = DATE_ADD(CURDATE(), INTERVAL ? DAY) WHERE maphieunhap = ?')
          ->execute([$nv, $note !== '' ? mb_substr($note, 0, 255) : null, $days, $id]);
      purchase_set_status($pdo, $id, 'DA_DUYET', $nv, $note);
      $msg = 'Đã duyệt. Đề xuất có hiệu lực ' . $days . ' ngày; giá mua tối đa ' . money($ver['gia_mua_toida']) . '.'; break;
    }
    case 'reject': {
      if ($p['trangthai'] !== 'CHO_DUYET') throw new RuntimeException('Chỉ từ chối được đề xuất đang chờ duyệt.');
      $needNote(); $notOwnDecision();
      $pdo->prepare('UPDATE phieunhap SET nguoiduyet = ?, ngayduyet = NOW(), lydo_duyet = ? WHERE maphieunhap = ?')->execute([$nv, $note, $id]);
      purchase_set_status($pdo, $id, 'TU_CHOI', $nv, $note);
      $msg = 'Đã từ chối đề xuất. Xe chuyển sang "Không mua".'; break;
    }
    case 'need_more': {
      if ($p['trangthai'] !== 'CHO_DUYET') throw new RuntimeException('Chỉ yêu cầu bổ sung với đề xuất đang chờ duyệt.');
      $needNote();
      $pdo->prepare('UPDATE phieunhap SET lydo_duyet = ? WHERE maphieunhap = ?')->execute([$note, $id]);
      purchase_set_status($pdo, $id, 'CAN_BO_SUNG', $nv, $note);
      $msg = 'Đã yêu cầu bổ sung thông tin.'; break;
    }
    case 'reopen_edit': {
      if (!in_array($p['trangthai'], ['CAN_BO_SUNG', 'DA_DUYET'], true)) throw new RuntimeException('Không thể quay về Nháp từ trạng thái hiện tại.');
      $pdo->prepare('UPDATE phieunhap SET nguoiduyet = NULL, ngayduyet = NULL, han_hieu_luc = NULL WHERE maphieunhap = ?')->execute([$id]);
      purchase_set_status($pdo, $id, 'NHAP', $nv, $note !== '' ? $note : 'Quay về Nháp để chỉnh sửa/điều chỉnh giá');
      $msg = 'Đề xuất đã về Nháp. Hãy lập dự toán phiên bản mới và trình duyệt lại.'; break;
    }
    case 'cancel': {
      $needNote();
      if ((float)$p['tiencoc_mua'] > 0) throw new RuntimeException('Đã chi cọc ' . money($p['tiencoc_mua']) . ' cho chủ xe. Kế toán cần ghi nhận hoàn cọc trước khi hủy.');
      purchase_set_status($pdo, $id, 'DA_HUY', $nv, $note);
      $msg = 'Đã hủy đề xuất. Xe chuyển sang "Không mua".'; break;
    }
    case 'pay_deposit': {
      if ($p['trangthai'] !== 'DA_DUYET' || !$ver) throw new RuntimeException('Chỉ chi cọc cho đề xuất đã duyệt.');
      if ($p['han_hieu_luc'] && $p['han_hieu_luc'] < $today) throw new RuntimeException('Đề xuất đã quá hạn hiệu lực; cần điều chỉnh và duyệt lại.');
      $amt = parse_money_input($_POST['sotien'] ?? ''); $method = (string)($_POST['hinhthuc'] ?? '');
      if ($amt === null || $amt <= 0) throw new RuntimeException('Số tiền cọc phải lớn hơn 0.');
      if (!in_array($method, ['cash', 'bank'], true)) throw new RuntimeException('Hình thức thanh toán không hợp lệ.');
      if ((float)$p['tiencoc_mua'] + $amt > (float)$ver['gia_mua_toida'] + 0.004) throw new RuntimeException('Tổng tiền cọc không được vượt giá mua tối đa đã duyệt (' . money($ver['gia_mua_toida']) . ').');
      ledger_add($pdo, 'CHI', 'COC_MUA', $amt, 'Chi tiền cọc mua xe cho chủ xe', $method, $nv, ['maphieunhap' => $id]);
      $pdo->prepare('UPDATE phieunhap SET tiencoc_mua = tiencoc_mua + ? WHERE maphieunhap = ?')->execute([$amt, $id]);
      audit_log($pdo, 'CHI_COC_MUA', 'phieunhap', $id, ['sotien' => $amt, 'hinhthuc' => $method]);
      $msg = 'Đã ghi nhận chi cọc ' . money($amt) . '.'; break;
    }
    case 'refund_deposit': {
      if ($p['trangthai'] === 'HOAN_TAT') throw new RuntimeException('Đề xuất đã hoàn tất mua, không hoàn cọc được.');
      if ((float)$p['tiencoc_mua'] <= 0) throw new RuntimeException('Đề xuất này chưa chi cọc.');
      $method = (string)($_POST['hinhthuc'] ?? ''); if (!in_array($method, ['cash', 'bank'], true)) throw new RuntimeException('Hình thức nhận lại tiền không hợp lệ.');
      $needNote();
      $amt = (float)$p['tiencoc_mua'];
      ledger_add($pdo, 'THU', 'HOAN_COC_MUA', $amt, 'Chủ xe hoàn lại tiền cọc mua xe', $method, $nv, ['maphieunhap' => $id]);
      $pdo->prepare('UPDATE phieunhap SET tiencoc_mua = 0 WHERE maphieunhap = ?')->execute([$id]);
      audit_log($pdo, 'HOAN_COC_MUA', 'phieunhap', $id, ['sotien' => $amt, 'lydo' => $note]);
      $msg = 'Đã ghi nhận nhận lại ' . money($amt) . ' tiền cọc.'; break;
    }
    case 'complete': {
      if ($p['trangthai'] !== 'DA_DUYET' || !$ver) throw new RuntimeException('Chỉ hoàn tất mua với đề xuất đã duyệt.');
      if (!$p['han_hieu_luc'] || $p['han_hieu_luc'] < $today) throw new RuntimeException('Đề xuất đã quá hạn hiệu lực. Hãy điều chỉnh và trình duyệt lại.');
      $price = parse_money_input($_POST['giamua_thucte'] ?? ''); $method = (string)($_POST['hinhthuc'] ?? '');
      $ngaymua = trim((string)($_POST['ngaymua'] ?? $today)); $congchung = trim((string)($_POST['ngaycongchung'] ?? ''));
      if ($price === null || $price <= 0) throw new RuntimeException('Giá mua thực tế phải lớn hơn 0.');
      if ($price > (float)$ver['gia_mua_toida'] + 0.004) throw new RuntimeException('Giá mua thực tế ' . money($price) . ' vượt giá mua tối đa đã duyệt (' . money($ver['gia_mua_toida']) . '). Hãy điều chỉnh giá và trình duyệt lại.');
      if ($price + 0.004 < (float)$p['tiencoc_mua']) throw new RuntimeException('Giá mua thực tế thấp hơn số tiền đã cọc cho chủ xe (' . money($p['tiencoc_mua']) . ').');
      if (!in_array($method, ['cash', 'bank'], true)) throw new RuntimeException('Hình thức thanh toán không hợp lệ.');
      foreach ([$ngaymua, $congchung] as $i => $dt) {
        if ($dt === '' && $i === 1) continue;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dt) || !checkdate((int)substr($dt, 5, 2), (int)substr($dt, 8, 2), (int)substr($dt, 0, 4))) throw new RuntimeException($i === 0 ? 'Ngày mua không hợp lệ.' : 'Ngày công chứng không hợp lệ.');
      }
      if ($ngaymua > $today) throw new RuntimeException('Ngày mua không được ở tương lai.');
      $conLai = round($price - (float)$p['tiencoc_mua'], 2);
      // Mua chịu: trả ngay một phần, phần còn lại thành CÔNG NỢ PHẢI TRẢ người bán (mặc định trả đủ như trước).
      $traNgay = ($_POST['thanhtoan_ngay'] ?? '') === '' ? $conLai : parse_money_input($_POST['thanhtoan_ngay']);
      if ($traNgay === null || $traNgay < 0 || $traNgay > $conLai + 0.004) throw new RuntimeException('Số tiền trả ngay phải từ 0 đến số còn lại sau cọc (' . money($conLai) . ').');
      $traNgay = min($traNgay, $conLai);
      $noMua = round($conLai - $traNgay, 2);
      $hanTra = trim((string)($_POST['han_tra'] ?? ''));
      if ($noMua > 0.004 && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $hanTra) || !checkdate((int)substr($hanTra, 5, 2), (int)substr($hanTra, 8, 2), (int)substr($hanTra, 0, 4)) || $hanTra < $today))
        throw new RuntimeException('Còn nợ ' . money($noMua) . ' cho chủ xe: vui lòng nhập hạn thanh toán hợp lệ (từ hôm nay trở đi).');
      $pdo->prepare('UPDATE phieunhap SET giamua_chot = ?, ngaynhap = ?, ngaycongchung = ?, ngayhoantat = NOW(), nguoihoantat = ? WHERE maphieunhap = ?')
          ->execute([$price, $ngaymua, $congchung !== '' ? $congchung : null, $nv, $id]);
      purchase_set_status($pdo, $id, 'HOAN_TAT', $nv, 'Hoàn tất mua giá ' . money($price));
      $pdo->prepare("UPDATE xe SET giamua_vao = ?, ngaynhap = ?, giaban_dukien = COALESCE(NULLIF(giaban_dukien, 0), ?) WHERE maxe = ?")
          ->execute([$price, $ngaymua, $ver['gia_ban_kyvong'], $p['maxe']]);
      $gx = $pdo->prepare('SELECT giaban_dukien FROM xe WHERE maxe = ?'); $gx->execute([$p['maxe']]); $gNew = (float)$gx->fetchColumn();
      $hx = $pdo->prepare("SELECT COUNT(*) FROM lichsu_gia_xe WHERE maxe = ? AND loai_gia = 'NIEM_YET'"); $hx->execute([$p['maxe']]);
      if ($gNew > 0 && (int)$hx->fetchColumn() === 0) car_price_log($pdo, (int)$p['maxe'], 'NIEM_YET', null, $gNew, $nv, 'Giá niêm yết ban đầu lấy từ dự toán thu mua');
      recalc_car_spa_cost($pdo, (int)$p['maxe']);
      if ($traNgay > 0) ledger_add($pdo, 'CHI', 'THANH_TOAN_MUA', $traNgay, 'Thanh toán tiền mua xe (phần trả ngay sau cọc)', $method, $nv, ['maphieunhap' => $id]);
      if ($noMua > 0.004) debt_create($pdo, 'PHAI_TRA', 'NGUOI_BAN', null, $p['tenchuxe'], null, $id, $noMua, $hanTra, $nv, 'Còn nợ tiền mua xe ' . $p['tenchuxe']);
      audit_log($pdo, 'HOAN_TAT_MUA', 'phieunhap', $id, ['maxe' => (int)$p['maxe'], 'giamua' => $price, 'gia_mua_toida' => (float)$ver['gia_mua_toida'], 'tiencoc' => (float)$p['tiencoc_mua'], 'chi_them' => max(0, $traNgay), 'con_no' => max(0, $noMua)]);
      $msg = 'Đã hoàn tất mua xe. Xe đã vào kho (Mới nhập) với giá vốn ' . money($price) . '.' . ($noMua > 0.004 ? ' Còn nợ chủ xe ' . money($noMua) . ' (đã ghi vào Công nợ).' : ''); break;
    }
    case 'reopen_new': {
      if (!in_array($p['trangthai'], ['TU_CHOI', 'HET_HAN', 'DA_HUY'], true)) throw new RuntimeException('Chỉ mở lại đề xuất đã từ chối/hết hạn/hủy.');
      $pdo->prepare("INSERT INTO phieunhap (maxe, manhanvien, tenchuxe, sdt_chuxe, giachao, hinhthucgiayto, ghichu, trangthai, giamua_chot, tiencoc_mua) VALUES (?,?,?,?,?,?,?, 'NHAP', 0, 0)")
          ->execute([$p['maxe'], $nv, $p['tenchuxe'], $p['sdt_chuxe'], $p['giachao'], $p['hinhthucgiayto'], 'Mở lại từ đề xuất #' . $id]);
      $newId = (int)$pdo->lastInsertId();
      car_set_status($pdo, (int)$p['maxe'], 'PROPOSED', $nv, 'Mở lại đề xuất mua #' . $newId);
      audit_log($pdo, 'MO_LAI_DE_XUAT_MUA', 'phieunhap', $newId, ['tu_de_xuat' => $id]);
      $redirectTo = 'purchases/view.php?id=' . $newId; $msg = 'Đã mở lại thành đề xuất mới #' . $newId . '.'; break;
    }
  }
  $pdo->commit();
  flash_set('success', $msg);
} catch (RuntimeException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  flash_set('error', $e->getMessage());
} catch (PDOException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  if ($e->getCode() === '23000') flash_set('error', 'Dữ liệu xung đột với một thao tác khác vừa thực hiện. Vui lòng tải lại trang.');
  else { error_log('purchases/action: ' . $e->getMessage()); flash_set('error', 'Không thực hiện được thao tác. Vui lòng thử lại.'); }
}
redirect($redirectTo);
