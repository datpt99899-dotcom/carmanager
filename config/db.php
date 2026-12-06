<?php
// Kết nối CSDL. Thứ tự ưu tiên: biến môi trường > config/local.php > mặc định cũ (127.0.0.1:3307, root).
// Tạo config/local.php (không đưa vào git) để đổi thông tin kết nối:
//   <?php return ['host'=>'127.0.0.1','port'=>3306,'db'=>'car_showroom','user'=>'car_app','pass'=>'...'];
$__cfg = ['host' => '127.0.0.1', 'port' => 3307, 'db' => 'car_showroom', 'user' => 'root', 'pass' => ''];
if (is_file(__DIR__ . '/local.php')) {
  $__cfg = array_merge($__cfg, (array)require __DIR__ . '/local.php');
}
foreach (['host' => 'DB_HOST', 'port' => 'DB_PORT', 'db' => 'DB_NAME', 'user' => 'DB_USER', 'pass' => 'DB_PASS'] as $k => $env) {
  $v = getenv($env);
  if ($v !== false) $__cfg[$k] = $v;
}

date_default_timezone_set('Asia/Ho_Chi_Minh');

function db_connect(array $cfg, bool $createIfMissing = false): PDO {
  $opts = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
  ];
  $dsn = "mysql:host={$cfg['host']};port={$cfg['port']};charset=utf8mb4";
  if ($createIfMissing) {
    $boot = new PDO($dsn, $cfg['user'], $cfg['pass'], $opts);
    $boot->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $cfg['db']) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
  }
  $pdo = new PDO($dsn . ";dbname={$cfg['db']}", $cfg['user'], $cfg['pass'], $opts);
  // Giờ phiên làm việc theo giờ Việt Nam để NOW() và PHP date() khớp nhau.
  $pdo->exec("SET time_zone = '+07:00'");
  return $pdo;
}

if (!defined('DB_SKIP_CONNECT')) {
  try {
    $pdo = db_connect($__cfg, defined('DB_CREATE_IF_MISSING'));
  } catch (Throwable $e) {
    error_log('DB connection failed: ' . $e->getMessage());
    $msg = 'Không kết nối được cơ sở dữ liệu. Kiểm tra MySQL đang chạy và cấu hình trong config/db.php hoặc config/local.php.';
    if (PHP_SAPI === 'cli') {
      fwrite(STDERR, $msg . PHP_EOL);
      exit(1);
    }
    http_response_code(503);
    exit($msg);
  }
}
