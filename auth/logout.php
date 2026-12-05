<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
secure_session_start();
if (isset($_SESSION['user'])) { audit_log_safe('DANG_XUAT', 'taikhoan', (int)$_SESSION['user']['id']); }
$_SESSION = [];
if (ini_get('session.use_cookies')) {
  $p = session_get_cookie_params();
  setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Lax']);
}
session_destroy();
session_start(); // phiên mới để hiển thị thông báo
flash_set('info', 'Bạn đã đăng xuất.');
redirect('auth/login.php');
