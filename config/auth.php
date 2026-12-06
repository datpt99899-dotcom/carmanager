<?php
// Bắt buộc đăng nhập cho mọi trang include file này.
// Nâng cấp: nạp lại tài khoản từ CSDL ở MỖI request (khóa tài khoản/đổi vai trò có hiệu lực ngay), hết phiên sau 30 phút
// không hoạt động, và buộc đổi mật khẩu khi tài khoản bị đặt cờ doimatkhau_batbuoc.
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';

secure_session_start();

if (!isset($_SESSION['user'])) {
    redirect('auth/login.php');
}

const SESSION_IDLE_SECONDS = 1800;
if (time() - (int)($_SESSION['last_activity'] ?? 0) > SESSION_IDLE_SECONDS) {
    $_SESSION = [];
    flash_set('info', 'Phiên làm việc đã hết hạn do không hoạt động. Vui lòng đăng nhập lại.');
    redirect('auth/login.php');
}
$_SESSION['last_activity'] = time();

$__st = $pdo->prepare('SELECT t.mataikhoan, t.tendangnhap, t.phanquyen, t.trangthai, t.doimatkhau_batbuoc, n.manhanvien, n.hoten
                       FROM taikhoan t LEFT JOIN nhanvien n ON n.mataikhoan = t.mataikhoan WHERE t.mataikhoan = ? LIMIT 1');
$__st->execute([(int)$_SESSION['user']['id']]);
$__acc = $__st->fetch(PDO::FETCH_ASSOC);
if (!$__acc || (int)$__acc['trangthai'] === 0) {
    $_SESSION = [];
    flash_set('error', 'Tài khoản không còn hoạt động.');
    redirect('auth/login.php');
}
$_SESSION['user'] = [
    'id' => (int)$__acc['mataikhoan'],
    'username' => $__acc['tendangnhap'],
    'full_name' => trim((string)($__acc['hoten'] ?? '')) !== '' ? trim((string)$__acc['hoten']) : $__acc['tendangnhap'],
    'role' => $__acc['phanquyen'],
    'employee_id' => (int)($__acc['manhanvien'] ?? 0),
];
if ((int)$__acc['doimatkhau_batbuoc'] === 1 && !in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), ['change_password.php', 'logout.php'], true)) {
    redirect('auth/change_password.php');
}
unset($__st, $__acc);
