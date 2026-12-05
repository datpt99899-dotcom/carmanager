<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/purchase.php';
require_perm('mua.tao');
require_post();

$id = (int)($_POST['maphieunhap'] ?? 0);
$back = 'purchases/form.php' . ($id ? '?id=' . $id : '');
$f = [];
foreach (['bienso' => 20, 'sokhung' => 50, 'somay' => 50, 'hangxe' => 50, 'dongxe' => 50, 'mausac' => 30, 'xuatxu' => 30, 'tenchuxe' => 100, 'sdt_chuxe' => 15, 'hinhthucgiayto' => 30] as $k => $max) {
  $f[$k] = trim((string)($_POST[$k] ?? ''));
  if (mb_strlen($f[$k]) > $max) { flash_set('error', "Trường $k vượt quá $max ký tự."); redirect($back); }
}
$f['ghichu'] = trim((string)($_POST['ghichu'] ?? ''));
$nam = (int)($_POST['namsanxuat'] ?? 0); $odo = (int)($_POST['odo'] ?? 0);
$giachaoRaw = trim((string)($_POST['giachao'] ?? ''));
$errors = [];
foreach (['bienso' => 'Biển số', 'sokhung' => 'Số khung', 'hangxe' => 'Hãng xe', 'dongxe' => 'Dòng xe', 'tenchuxe' => 'Tên chủ xe', 'hinhthucgiayto' => 'Hình thức giấy tờ'] as $k => $lb) if ($f[$k] === '') $errors[] = "$lb là bắt buộc.";
if (!in_array($f['hinhthucgiayto'], ['cong_chung', 'uy_quyen', 'viet_tay', 'khac'], true)) $errors[] = 'Hình thức giấy tờ không hợp lệ.';
if ($nam < 1980 || $nam > (int)date('Y') + 1) $errors[] = 'Năm sản xuất không hợp lệ.';
if ($odo < 0 || $odo > 2000000) $errors[] = 'ODO không hợp lệ.';
if (!preg_match('/^\+?\d{9,12}$/', preg_replace('/[\s.\-]/', '', $f['sdt_chuxe']))) $errors[] = 'Số điện thoại chủ xe phải gồm 9–12 chữ số.';
if ($giachaoRaw !== '' && (!is_numeric($giachaoRaw) || (float)$giachaoRaw < 0 || (float)$giachaoRaw > 1e12)) $errors[] = 'Giá chào không hợp lệ.';
if ($errors) { flash_set('error', implode(' ', $errors)); redirect($back); }
$f['sdt_chuxe'] = preg_replace('/[\s.\-]/', '', $f['sdt_chuxe']);
$giachao = $giachaoRaw === '' ? null : (float)$giachaoRaw;
$nv = get_current_employee_id($pdo);

try {
  if ($nv <= 0) throw new RuntimeException('Tài khoản của bạn chưa có hồ sơ nhân viên.');
  $pdo->beginTransaction();
  if ($id > 0) {
    $st = $pdo->prepare('SELECT * FROM phieunhap WHERE maphieunhap = ? FOR UPDATE'); $st->execute([$id]); $p = $st->fetch();
    if (!$p) throw new RuntimeException('Không tìm thấy đề xuất.');
    if ($p['trangthai'] !== 'NHAP') throw new RuntimeException('Chỉ sửa được đề xuất ở trạng thái Nháp.');
    $pdo->prepare('UPDATE xe SET bienso=?, sokhung=?, somay=?, hangxe=?, dongxe=?, namsanxuat=?, odo=?, mausac=?, xuatxu=? WHERE maxe=?')
        ->execute([$f['bienso'], $f['sokhung'], $f['somay'] ?: null, $f['hangxe'], $f['dongxe'], $nam, $odo, $f['mausac'] ?: null, $f['xuatxu'] ?: null, $p['maxe']]);
    $pdo->prepare('UPDATE phieunhap SET tenchuxe=?, sdt_chuxe=?, giachao=?, hinhthucgiayto=?, ghichu=? WHERE maphieunhap=?')
        ->execute([$f['tenchuxe'], $f['sdt_chuxe'], $giachao, $f['hinhthucgiayto'], $f['ghichu'] ?: null, $id]);
    audit_log($pdo, 'SUA_DE_XUAT_MUA', 'phieunhap', $id, ['bienso' => $f['bienso']]);
    $newId = $id;
  } else {
    // Kiểm tra xe đã có trong hệ thống chưa (theo số khung hoặc biển số)
    $st = $pdo->prepare('SELECT maxe, trangthai, bienso FROM xe WHERE sokhung = ? OR bienso = ? FOR UPDATE'); $st->execute([$f['sokhung'], $f['bienso']]); $ex = $st->fetchAll();
    if (count($ex) > 1) throw new RuntimeException('Biển số và số khung trùng với hai xe khác nhau trong hệ thống. Vui lòng kiểm tra lại.');
    if ($ex) {
      $x = $ex[0]; $labels = car_status_labels();
      if ($x['trangthai'] !== 'REJECTED') throw new RuntimeException('Xe này đã có trong hệ thống (mã xe #' . $x['maxe'] . ', biển số ' . $x['bienso'] . ', trạng thái ' . ($labels[$x['trangthai']] ?? $x['trangthai']) . ').');
      if (!can('xe.molai')) throw new RuntimeException('Xe này từng bị "Không mua" (mã xe #' . $x['maxe'] . '). Cần Quản lý/Giám đốc mở lại đề xuất.');
      $maxe = (int)$x['maxe'];
      $pdo->prepare('UPDATE xe SET bienso=?, sokhung=?, somay=?, hangxe=?, dongxe=?, namsanxuat=?, odo=?, mausac=?, xuatxu=? WHERE maxe=?')
          ->execute([$f['bienso'], $f['sokhung'], $f['somay'] ?: null, $f['hangxe'], $f['dongxe'], $nam, $odo, $f['mausac'] ?: null, $f['xuatxu'] ?: null, $maxe]);
      car_set_status($pdo, $maxe, 'PROPOSED', $nv, 'Mở lại đề xuất mua');
    } else {
      $pdo->prepare("INSERT INTO xe (bienso, sokhung, somay, hangxe, dongxe, namsanxuat, odo, mausac, xuatxu, trangthai, giamua_vao, tongchiphi_spa, giavon)
                     VALUES (?,?,?,?,?,?,?,?,?, 'PROPOSED', 0, 0, 0)")
          ->execute([$f['bienso'], $f['sokhung'], $f['somay'] ?: null, $f['hangxe'], $f['dongxe'], $nam, $odo, $f['mausac'] ?: null, $f['xuatxu'] ?: null]);
      $maxe = (int)$pdo->lastInsertId();
      $pdo->prepare("INSERT INTO trangthaixe_log (maxe, trangthai_cu, trangthai_moi, manhanvien, ghichu) VALUES (?, '', 'PROPOSED', ?, 'Tạo xe từ đề xuất mua')")->execute([$maxe, $nv]);
    }
    $pdo->prepare("INSERT INTO phieunhap (maxe, manhanvien, tenchuxe, sdt_chuxe, giachao, hinhthucgiayto, ghichu, trangthai, giamua_chot, tiencoc_mua) VALUES (?,?,?,?,?,?,?, 'NHAP', 0, 0)")
        ->execute([$maxe, $nv, $f['tenchuxe'], $f['sdt_chuxe'], $giachao, $f['hinhthucgiayto'], $f['ghichu'] ?: null]);
    $newId = (int)$pdo->lastInsertId();
    audit_log($pdo, 'TAO_DE_XUAT_MUA', 'phieunhap', $newId, ['maxe' => $maxe, 'bienso' => $f['bienso'], 'giachao' => $giachao]);
  }
  $pdo->commit();
  flash_set('success', $id ? 'Đã cập nhật đề xuất mua.' : 'Đã tạo đề xuất mua. Hãy ghi kiểm định và lập dự toán.');
  redirect('purchases/view.php?id=' . $newId);
} catch (PDOException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  if ($e->getCode() === '23000') flash_set('error', stripos($e->getMessage(), 'sokhung') !== false ? 'Số khung này đã có trong hệ thống.' : (stripos($e->getMessage(), 'bienso') !== false ? 'Biển số này đã có trong hệ thống.' : 'Xe này đang có một đề xuất mua khác chưa kết thúc.'));
  else { error_log('purchases/save: ' . $e->getMessage()); flash_set('error', 'Không lưu được đề xuất. Vui lòng thử lại.'); }
} catch (RuntimeException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  flash_set('error', $e->getMessage());
}
redirect($back);
