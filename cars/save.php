<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/helpers.php";
require_once __DIR__ . "/../config/showroom_plus.php";
require_perm('xe.sua');
require_post();
if ((int)($_POST['maxe'] ?? 0) <= 0) require_perm('xe.nhaptructiep'); // thêm xe trực tiếp = nhập xe tồn có sẵn, không qua duyệt thu mua

$maxe = (int)($_POST['maxe'] ?? 0);
$back = 'cars/form.php' . ($maxe > 0 ? '?id=' . $maxe : '');

$bienso = trim((string)($_POST['bienso'] ?? ''));
$sokhung = trim((string)($_POST['sokhung'] ?? ''));
$somay = trim((string)($_POST['somay'] ?? ''));
$hangxe = trim((string)($_POST['hangxe'] ?? ''));
$dongxe = trim((string)($_POST['dongxe'] ?? ''));
$phien_ban = trim((string)($_POST['phien_ban'] ?? ''));
$hop_so = trim((string)($_POST['hop_so'] ?? ''));
$nhien_lieu = trim((string)($_POST['nhien_lieu'] ?? ''));
$so_doi_chu_raw = trim((string)($_POST['so_doi_chu'] ?? ''));
$namsanxuat = (int)($_POST['namsanxuat'] ?? 0);
$odo = (int)($_POST['odo'] ?? 0);
$ngaynhap = trim((string)($_POST['ngaynhap'] ?? ''));
$mausac = trim((string)($_POST['mausac'] ?? ''));
$xuatxu = trim((string)($_POST['xuatxu'] ?? ''));
$tinhtrang_phaply = trim((string)($_POST['tinhtrang_phaply'] ?? ''));
$mota = trim((string)($_POST['mota'] ?? ''));
$hinhanh = trim((string)($_POST['hinhanh'] ?? ''));
// KHÔNG nhận trangthai / tongchiphi_spa / giavon từ client: trạng thái đổi qua luồng nghiệp vụ, giá vốn do hệ thống tính.
$giamua_raw = $_POST['giamua_vao'] ?? '0';
$giaban_raw = $_POST['giaban_dukien'] ?? '';

// ---- Kiểm tra dữ liệu ----
$errors = [];
if ($bienso === '' || mb_strlen($bienso) > 20) $errors[] = 'Biển số là bắt buộc (tối đa 20 ký tự).';
if ($sokhung === '' || mb_strlen($sokhung) > 50) $errors[] = 'Số khung (VIN) là bắt buộc (tối đa 50 ký tự).';
if ($hangxe === '' || mb_strlen($hangxe) > 50) $errors[] = 'Hãng xe là bắt buộc (tối đa 50 ký tự).';
if ($dongxe === '' || mb_strlen($dongxe) > 50) $errors[] = 'Dòng xe là bắt buộc (tối đa 50 ký tự).';
if ($namsanxuat < 1980 || $namsanxuat > (int)date('Y') + 1) $errors[] = 'Năm sản xuất không hợp lệ.';
if ($odo < 0 || $odo > 2000000) $errors[] = 'ODO không hợp lệ.';
if (!is_numeric($giamua_raw) || (float)$giamua_raw < 0 || (float)$giamua_raw > 1e12) $errors[] = 'Giá mua vào không hợp lệ.';
if ($giaban_raw !== '' && (!is_numeric($giaban_raw) || (float)$giaban_raw < 0 || (float)$giaban_raw > 1e12)) $errors[] = 'Giá bán dự kiến không hợp lệ.';
if ($ngaynhap !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ngaynhap) || !checkdate((int)substr($ngaynhap, 5, 2), (int)substr($ngaynhap, 8, 2), (int)substr($ngaynhap, 0, 4)))) $errors[] = 'Ngày nhập không hợp lệ.';
foreach (['somay' => 50, 'mausac' => 30, 'xuatxu' => 30, 'tinhtrang_phaply' => 100, 'hinhanh' => 255, 'phien_ban' => 80] as $f => $max) {
  if (mb_strlen($$f) > $max) $errors[] = "Trường $f vượt quá $max ký tự.";
}
if ($hop_so !== '' && !isset(car_transmission_options()[$hop_so])) $errors[] = 'Hộp số không hợp lệ.';
if ($nhien_lieu !== '' && !isset(car_fuel_options()[$nhien_lieu])) $errors[] = 'Nhiên liệu không hợp lệ.';
$so_doi_chu = null;
if ($so_doi_chu_raw !== '') {
  if (!ctype_digit($so_doi_chu_raw) || (int)$so_doi_chu_raw < 1 || (int)$so_doi_chu_raw > 20) $errors[] = 'Số đời chủ phải từ 1 đến 20.';
  else $so_doi_chu = (int)$so_doi_chu_raw;
}
if ($errors) { flash_set('error', implode(' ', $errors)); redirect($back); }
$giamua_vao = (float)$giamua_raw;
$giaban_dukien = $giaban_raw === '' ? null : (float)$giaban_raw;

// ---- Tải ảnh: kiểm tra nội dung thật (không tin đuôi file) ----
$up = $_FILES['hinhanh_file'] ?? null;
if ($up && (int)($up['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
  if ((int)$up['error'] !== UPLOAD_ERR_OK) { flash_set('error', 'Tải ảnh lên thất bại. Vui lòng thử lại.'); redirect($back); }
  $tmp = (string)$up['tmp_name'];
  if (!is_uploaded_file($tmp) || filesize($tmp) > 8 * 1024 * 1024) { flash_set('error', 'Ảnh không hợp lệ hoặc vượt quá 8MB.'); redirect($back); }
  $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
  $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
  if (!isset($extMap[$mime]) || @getimagesize($tmp) === false) { flash_set('error', 'Ảnh xe chỉ hỗ trợ JPG, PNG, WEBP hoặc GIF hợp lệ.'); redirect($back); }
  $dir = dirname(__DIR__) . '/uploads/cars';
  if (!is_dir($dir)) mkdir($dir, 0755, true);
  $name = 'car_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $extMap[$mime];
  if (!move_uploaded_file($tmp, $dir . '/' . $name)) { flash_set('error', 'Không thể lưu ảnh xe lên máy chủ.'); redirect($back); }
  $hinhanh = 'uploads/cars/' . $name;
}

try {
  $pdo->beginTransaction();
  if ($maxe > 0) {
    $st = $pdo->prepare('SELECT * FROM xe WHERE maxe = ? FOR UPDATE'); $st->execute([$maxe]); $old = $st->fetch();
    if (!$old) throw new RuntimeException('Không tìm thấy xe.');
    if (in_array($old['trangthai'], ['PROPOSED', 'BUYING', 'REJECTED'], true)) {
      $giamua_vao = (float)$old['giamua_vao']; // giá mua chỉ được ghi khi hoàn tất mua (purchases/action.php)
    }
    if ($old['trangthai'] === 'SOLD') {
      // Xe đã bán: khóa dữ liệu định danh và giá vốn để không làm đổi lịch sử lợi nhuận.
      $bienso = $old['bienso']; $sokhung = $old['sokhung']; $giamua_vao = (float)$old['giamua_vao'];
    }
    if ($giaban_dukien !== null && (float)$old['giasan'] > 0 && $giaban_dukien + 0.004 < (float)$old['giasan']) {
      throw new RuntimeException('Giá niêm yết không được thấp hơn giá sàn hiện tại (' . money($old['giasan']) . '). Hãy hạ giá sàn trước ở trang chi tiết xe.');
    }
    $pdo->prepare("UPDATE xe SET bienso=?, sokhung=?, somay=?, hangxe=?, dongxe=?, phien_ban=?, hop_so=?, nhien_lieu=?, so_doi_chu=?, namsanxuat=?, odo=?, mausac=?, xuatxu=?, tinhtrang_phaply=?,
        giamua_vao=?, giaban_dukien=?, mota=?, hinhanh=?, ngaynhap=? WHERE maxe=?")
        ->execute([$bienso, $sokhung, $somay ?: null, $hangxe, $dongxe, $phien_ban ?: null, $hop_so ?: null, $nhien_lieu ?: null, $so_doi_chu, $namsanxuat, $odo, $mausac ?: null, $xuatxu ?: null, $tinhtrang_phaply ?: null,
                   $giamua_vao, $giaban_dukien, $mota ?: null, $hinhanh ?: null, $ngaynhap ?: null, $maxe]);
    recalc_car_spa_cost($pdo, $maxe); // giá vốn = giá mua + chi phí spa đã hoàn tất
    $nvGia = get_current_employee_id($pdo);
    $cuGia = $old['giaban_dukien'] !== null ? (float)$old['giaban_dukien'] : null;
    if (($cuGia === null) !== ($giaban_dukien === null) || ($cuGia !== null && abs($cuGia - $giaban_dukien) > 0.004)) {
      car_price_log($pdo, $maxe, 'NIEM_YET', $cuGia, $giaban_dukien, $nvGia, 'Sửa hồ sơ xe');   // FR-14: mọi lần đổi giá đều có lịch sử
    }
    audit_log($pdo, 'SUA_XE', 'xe', $maxe, ['giamua_vao' => [(float)$old['giamua_vao'], $giamua_vao], 'giaban_dukien' => [$old['giaban_dukien'], $giaban_dukien]]);
  } else {
    $pdo->prepare("INSERT INTO xe (bienso, sokhung, somay, hangxe, dongxe, phien_ban, hop_so, nhien_lieu, so_doi_chu, namsanxuat, odo, mausac, xuatxu, tinhtrang_phaply, trangthai, giamua_vao, tongchiphi_spa, giavon, giaban_dukien, mota, hinhanh, ngaynhap)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?, 'NEW', ?, 0, ?, ?,?,?,?)")
        ->execute([$bienso, $sokhung, $somay ?: null, $hangxe, $dongxe, $phien_ban ?: null, $hop_so ?: null, $nhien_lieu ?: null, $so_doi_chu, $namsanxuat, $odo, $mausac ?: null, $xuatxu ?: null, $tinhtrang_phaply ?: null,
                   $giamua_vao, $giamua_vao, $giaban_dukien, $mota ?: null, $hinhanh ?: null, $ngaynhap ?: null]);
    $newId = (int)$pdo->lastInsertId();
    audit_log($pdo, 'TAO_XE', 'xe', $newId, ['bienso' => $bienso, 'giamua_vao' => $giamua_vao, 'nhap_truc_tiep' => true]);
    if ($giaban_dukien !== null && $giaban_dukien > 0) car_price_log($pdo, $newId, 'NIEM_YET', null, $giaban_dukien, get_current_employee_id($pdo), 'Giá niêm yết ban đầu');
  }
  $pdo->commit();
  flash_set('success', $maxe > 0 ? 'Cập nhật xe thành công.' : 'Thêm xe mới thành công.');
  redirect('cars/index.php');
} catch (PDOException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  if ($e->getCode() === '23000') {
    $m = $e->getMessage();
    flash_set('error', stripos($m, 'sokhung') !== false ? 'Số khung này đã có trong hệ thống.' : (stripos($m, 'bienso') !== false ? 'Biển số này đã có trong hệ thống.' : 'Dữ liệu bị trùng hoặc vi phạm ràng buộc.'));
  } else {
    error_log('cars/save: ' . $e->getMessage());
    flash_set('error', 'Không lưu được xe. Vui lòng thử lại.');
  }
  redirect($back);
} catch (RuntimeException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  flash_set('error', $e->getMessage());
  redirect($back);
}
