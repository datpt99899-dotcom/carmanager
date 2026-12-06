<?php
// Tạo tài khoản CSDL riêng quyền hạn chế (car_app) thay cho root và ghi vào config/local.php (không đưa lên git).
// Dùng: php tools/setup_db_user.php [--force-pw-reset]
require_once __DIR__ . '/lib.php';

define('DB_SKIP_CONNECT', true);
require_once __DIR__ . '/../config/db.php';

$rootCfg = [
    'host' => getenv('DB_HOST') ?: '127.0.0.1',
    'port' => (int)(getenv('DB_PORT') ?: (is_file(dirname(__DIR__) . '/runtime/dbport.txt') ? trim((string)file_get_contents(dirname(__DIR__) . '/runtime/dbport.txt')) : 3307)),
    'db'   => getenv('DB_NAME') ?: 'car_showroom',
    'user' => getenv('DB_ROOT_USER') ?: 'root',
    'pass' => getenv('DB_ROOT_PASS') !== false ? (string)getenv('DB_ROOT_PASS') : '',
];

try {
    $pdo = db_connect($rootCfg, false);
} catch (Throwable $e) {
    fwrite(STDERR, "[LOI] Không kết nối được MySQL bằng tài khoản quản trị ({$rootCfg['user']}@{$rootCfg['host']}:{$rootCfg['port']}): " . $e->getMessage() . "\n");
    exit(1);
}

$appUser = 'car_app';
$appPass = bin2hex(random_bytes(12)); // 24 ký tự hex ngẫu nhiên
$dbName = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$rootCfg['db']);
if ($dbName === '') {
    fwrite(STDERR, "[LOI] Tên CSDL không hợp lệ.\n");
    exit(1);
}

$hosts = ['127.0.0.1', 'localhost'];
foreach ($hosts as $h) {
    $qPass = $pdo->quote($appPass);
    $qHost = $pdo->quote($h);
    $pdo->exec("CREATE USER IF NOT EXISTS '$appUser'@$qHost IDENTIFIED BY $qPass");
    $pdo->exec("ALTER USER '$appUser'@$qHost IDENTIFIED BY $qPass");
    $pdo->exec("GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES, TRIGGER ON `$dbName`.* TO '$appUser'@$qHost");
}
$pdo->exec('FLUSH PRIVILEGES');

// Thử kết nối lại bằng chính tài khoản mới tạo để xác nhận
$appCfg = [
    'host' => $rootCfg['host'],
    'port' => $rootCfg['port'],
    'db'   => $dbName,
    'user' => $appUser,
    'pass' => $appPass,
];
$testPdo = db_connect($appCfg, false);
$cntXe = (int)$testPdo->query('SELECT COUNT(*) FROM xe')->fetchColumn();

$localFile = dirname(__DIR__) . '/config/local.php';
$phpOut = "<?php\n// Tự động tạo bởi tools/setup_db_user.php — KHÔNG đưa tệp này lên git.\nreturn [\n"
    . "    'host' => " . var_export($appCfg['host'], true) . ",\n"
    . "    'port' => " . (int)$appCfg['port'] . ",\n"
    . "    'db'   => " . var_export($appCfg['db'], true) . ",\n"
    . "    'user' => " . var_export($appCfg['user'], true) . ",\n"
    . "    'pass' => " . var_export($appCfg['pass'], true) . ",\n"
    . "];\n";
file_put_contents($localFile, $phpOut);
@chmod($localFile, 0600);

echo "[OK] Đã tạo tài khoản CSDL riêng '$appUser' (chỉ cấp quyền trên `$dbName`) và lưu vào config/local.php.\n";
echo "[OK] Kiểm tra kết nối bằng '$appUser': thành công ($cntXe xe).\n";

if (in_array('--force-pw-reset', $argv, true)) {
    $n = $testPdo->exec('UPDATE taikhoan SET doimatkhau_batbuoc = 1 WHERE trangthai = 1');
    echo "[OK] Đã bật bắt buộc đổi mật khẩu lần đăng nhập tới cho $n tài khoản đang hoạt động.\n";
}
