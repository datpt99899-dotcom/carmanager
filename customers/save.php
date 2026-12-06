<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/helpers.php";
require_perm('kh.sua');
require_post();

$id = (int)($_POST['makhachhang'] ?? 0);
$back = 'customers/form.php' . ($id > 0 ? '?id=' . $id : '');
$hoten = trim((string)($_POST['hoten'] ?? ''));
$sodienthoai = preg_replace('/[\s.\-]/', '', trim((string)($_POST['sodienthoai'] ?? '')));
$socccd = preg_replace('/\s/', '', trim((string)($_POST['socccd'] ?? '')));
$email = trim((string)($_POST['email'] ?? ''));
$diachi = trim((string)($_POST['diachi'] ?? ''));
$nguonkhach = trim((string)($_POST['nguonkhach'] ?? ''));
$nhucau = trim((string)($_POST['nhucau'] ?? ''));
$ghichu = trim((string)($_POST['ghichu'] ?? ''));
$nvPhuTrach = (int)($_POST['nhanvien_phutrach'] ?? 0);
$hangQuanTam = trim((string)($_POST['hang_quantam'] ?? ''));
$nsTu = parse_money_input($_POST['ngansach_tu'] ?? '');
$nsDen = parse_money_input($_POST['ngansach_den'] ?? '');

$errors = [];
if ($hoten === '' || mb_strlen($hoten) > 100) $errors[] = 'Họ tên là bắt buộc (tối đa 100 ký tự).';
if (!preg_match('/^\+?\d{9,12}$/', $sodienthoai)) $errors[] = 'Số điện thoại phải gồm 9–12 chữ số.';
if ($socccd !== '' && !preg_match('/^\d{9}$|^\d{12}$/', $socccd)) $errors[] = 'Số CCCD/CMND phải gồm 9 hoặc 12 chữ số.';
if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100)) $errors[] = 'Email không hợp lệ.';
foreach (['diachi' => [$diachi, 255], 'nguonkhach' => [$nguonkhach, 50], 'nhucau' => [$nhucau, 255], 'hang_quantam' => [$hangQuanTam, 60]] as $f => [$v, $max]) {
  if (mb_strlen($v) > $max) $errors[] = "Trường $f vượt quá $max ký tự.";
}
if ($nsTu !== null && $nsTu < 0) $errors[] = 'Ngân sách từ không hợp lệ.';
if ($nsDen !== null && $nsDen < 0) $errors[] = 'Ngân sách đến không hợp lệ.';
if ($nsTu !== null && $nsDen !== null && $nsDen > 0 && $nsTu > $nsDen) $errors[] = 'Ngân sách từ không được lớn hơn ngân sách đến.';
if ($errors) { flash_set('error', implode(' ', $errors)); redirect($back); }

try {
  if ($id > 0) {
    $pdo->prepare("UPDATE khachhang SET hoten=?, socccd=?, sodienthoai=?, email=?, diachi=?, nguonkhach=?, nhucau=?, ghichu=?, nhanvien_phutrach=?, hang_quantam=?, ngansach_tu=?, ngansach_den=? WHERE makhachhang=?")
        ->execute([$hoten, $socccd ?: null, $sodienthoai, $email ?: null, $diachi ?: null, $nguonkhach ?: null, $nhucau ?: null, $ghichu ?: null, $nvPhuTrach > 0 ? $nvPhuTrach : null, $hangQuanTam ?: null, $nsTu, $nsDen, $id]);
    audit_log($pdo, 'SUA_KHACH_HANG', 'khachhang', $id, ['hoten' => $hoten]);
  } else {
    $pdo->prepare("INSERT INTO khachhang(hoten, socccd, sodienthoai, email, diachi, nguonkhach, nhucau, ghichu, nhanvien_phutrach, hang_quantam, ngansach_tu, ngansach_den) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([$hoten, $socccd ?: null, $sodienthoai, $email ?: null, $diachi ?: null, $nguonkhach ?: null, $nhucau ?: null, $ghichu ?: null, $nvPhuTrach > 0 ? $nvPhuTrach : null, $hangQuanTam ?: null, $nsTu, $nsDen]);
    audit_log($pdo, 'TAO_KHACH_HANG', 'khachhang', (int)$pdo->lastInsertId(), ['hoten' => $hoten]);
  }
} catch (PDOException $e) {
  if ($e->getCode() === '23000') { flash_set('error', 'Số CCCD/CMND này đã thuộc về một khách hàng khác.'); }
  else { error_log('customers/save: ' . $e->getMessage()); flash_set('error', 'Không lưu được khách hàng. Vui lòng thử lại.'); }
  redirect($back);
}
flash_set('success', $id > 0 ? 'Cập nhật khách hàng thành công.' : 'Thêm khách hàng thành công.');
redirect('customers/index.php');
