<?php
// Dùng: php tools/install.php   — tạo tài khoản quản trị đầu tiên với mật khẩu NGẪU NHIÊN (in ra đúng một lần).
// Chỉ tạo khi chưa có tài khoản admin nào đang hoạt động. Chạy sau tools/migrate.php.
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/../config/db.php';

$c = (int)$pdo->query("SELECT COUNT(*) FROM taikhoan WHERE phanquyen = 'admin' AND trangthai = 1")->fetchColumn();
if ($c > 0) { echo "Đã có tài khoản admin đang hoạt động, không tạo thêm.\n"; exit(0); }
$ten = 'admin';
$mk = bin2hex(random_bytes(6));
$pdo->beginTransaction();
$ex = $pdo->prepare('SELECT mataikhoan FROM taikhoan WHERE tendangnhap = ?'); $ex->execute([$ten]);
$id = (int)$ex->fetchColumn();
if ($id) {
  $pdo->prepare("UPDATE taikhoan SET matkhau=?, phanquyen='admin', trangthai=1, so_lan_sai=0, khoa_den=NULL, doimatkhau_batbuoc=1 WHERE mataikhoan=?")->execute([password_hash($mk, PASSWORD_BCRYPT), $id]);
} else {
  $pdo->prepare("INSERT INTO taikhoan (tendangnhap, matkhau, phanquyen, trangthai, doimatkhau_batbuoc) VALUES (?,?, 'admin', 1, 1)")->execute([$ten, password_hash($mk, PASSWORD_BCRYPT)]);
  $id = (int)$pdo->lastInsertId();
}
$h = $pdo->prepare('SELECT 1 FROM nhanvien WHERE mataikhoan = ?'); $h->execute([$id]);
if (!$h->fetchColumn()) $pdo->prepare("INSERT INTO nhanvien (hoten, chucvu, mataikhoan) VALUES ('Quản trị viên', 'Admin', ?)")->execute([$id]);
$pdo->prepare("INSERT INTO nhatky_hethong (hanhdong, doituong, madoituong, chitiet) VALUES ('KHOI_TAO_ADMIN','taikhoan',?, 'tools/install.php')")->execute([$id]);
$pdo->commit();
echo "Đã tạo tài khoản quản trị.\n  Tên đăng nhập: $ten\n  Mật khẩu tạm  : $mk   (chỉ hiện một lần; hệ thống sẽ bắt đổi ngay khi đăng nhập)\n";
