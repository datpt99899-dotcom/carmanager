<?php
// Dùng cho chay.bat: kiểm tra có đăng nhập được máy chủ MySQL/MariaDB bằng cấu hình hiện hành hay không.
//   php tools/dbcheck.php --port   → in ra cổng CSDL mà ứng dụng muốn dùng (biến môi trường > config/local.php > 3307)
//   php tools/dbcheck.php          → thoát 0 = đăng nhập được; 2 = máy chủ có nhưng từ chối tài khoản (Access denied); 1 = không kết nối được
if (PHP_SAPI !== 'cli') { http_response_code(404); exit('Not found'); }
define('DB_SKIP_CONNECT', true);
require __DIR__ . '/../config/db.php';
if (in_array('--port', $argv ?? [], true)) { echo (int)$__cfg['port'], "\n"; exit(0); }
try {
    new PDO("mysql:host={$__cfg['host']};port={$__cfg['port']};charset=utf8mb4", $__cfg['user'], $__cfg['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 4]);
    exit(0);
} catch (Throwable $e) {
    $m = $e->getMessage();
    fwrite(STDERR, $m . "\n");
    exit((strpos($m, '1045') !== false || stripos($m, 'access denied') !== false) ? 2 : 1);
}
