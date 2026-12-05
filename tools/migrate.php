<?php
// Dùng: php tools/migrate.php            (nâng cấp CSDL lên phiên bản mới nhất; tạo CSDL nếu chưa có)
//       php tools/migrate.php status     (xem đã chạy những gì)
// Chạy lại nhiều lần an toàn. Với XAMPP/Windows: C:\xampp\php\php.exe tools\migrate.php
require_once __DIR__ . '/lib.php';
define('DB_CREATE_IF_MISSING', true);
require_once __DIR__ . '/../config/db.php';

$ver = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
$isMaria = stripos($ver, 'mariadb') !== false;
$num = preg_replace('/[^0-9.].*/', '', $ver);
if (($isMaria && version_compare($num, '10.2.3', '<')) || (!$isMaria && version_compare($num, '5.7.8', '<'))) {
  fwrite(STDERR, "CSDL $ver quá cũ. Cần MySQL >= 5.7.8 hoặc MariaDB >= 10.2.3 (đề xuất MySQL 8).\n");
  exit(1);
}
$pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (name VARCHAR(100) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
$done = $pdo->query('SELECT name FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);

if (($argv[1] ?? '') === 'status') {
  echo "CSDL: $ver\nĐã chạy: " . (implode(', ', $done) ?: '(chưa có)') . "\n";
  exit(0);
}
$files = glob(__DIR__ . '/../database/migrations/*.php'); sort($files);
$ran = 0;
foreach ($files as $f) {
  $name = basename($f, '.php');
  if (in_array($name, $done, true)) continue;
  echo "→ $name\n";
  $m = require $f;
  try {
    foreach (($m['up'])($pdo) as $line) echo "   $line\n";
  } catch (Throwable $e) {
    fwrite(STDERR, "   LỖI: " . $e->getMessage() . "\n   Dừng lại; sửa lỗi rồi chạy lại (các bước đã xong được ghi nhận).\n");
    exit(1);
  }
  $pdo->prepare('INSERT INTO schema_migrations (name) VALUES (?)')->execute([$name]);
  $ran++;
}
echo $ran ? "Hoàn tất $ran migration.\n" : "CSDL đã ở phiên bản mới nhất.\n";
