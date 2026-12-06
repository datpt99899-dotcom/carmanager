<?php
// Khôi phục CSDL + ảnh xe từ thư mục backups/<ten_ban_sao_luu>/.
// Dùng:
//   php tools/restore.php                       (liệt kê các bản sao lưu hiện có)
//   php tools/restore.php --latest --yes        (khôi phục bản mới nhất)
//   php tools/restore.php 20261206_153500 --yes (khôi phục bản chỉ định)
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/../config/db.php';

$rootDir = dirname(__DIR__);
$backupsRoot = $rootDir . '/backups';
$target = '';
$confirmed = false;
$skipPre = false;

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--yes' || $arg === '-y') $confirmed = true;
    elseif ($arg === '--no-pre-backup') $skipPre = true;
    elseif ($arg === '--latest') $target = '--latest';
    elseif ($target === '' && $arg[0] !== '-') $target = $arg;
}

$avail = [];
if (is_dir($backupsRoot)) {
    foreach (scandir($backupsRoot) ?: [] as $d) {
        if ($d === '.' || $d === '..') continue;
        if (is_file($backupsRoot . '/' . $d . '/manifest.json')) $avail[] = $d;
    }
}
rsort($avail);

if ($target === '') {
    echo "Danh sách bản sao lưu hiện có trong backups/:\n";
    if (!$avail) { echo "  (Chưa có bản sao lưu nào. Hãy chạy saoluu.bat trước.)\n"; exit(0); }
    foreach ($avail as $i => $d) {
        $mf = json_decode((string)file_get_contents($backupsRoot . '/' . $d . '/manifest.json'), true) ?: [];
        echo sprintf("  %2d. %-22s | %d bảng | %d ảnh | %s\n", $i + 1, $d, (int)($mf['tables_count'] ?? 0), (int)($mf['images_count'] ?? 0), $mf['created_at'] ?? '');
    }
    echo "\nĐể khôi phục: php tools/restore.php <TEN_BAN_SAO_LUU> --yes\n";
    exit(0);
}

if ($target === '--latest') {
    if (!$avail) { fwrite(STDERR, "[LOI] Không có bản sao lưu nào.\n"); exit(1); }
    $target = $avail[0];
}

if (!preg_match('/^[a-zA-Z0-9_-]+$/', $target) || !is_file($backupsRoot . '/' . $target . '/database.sql')) {
    fwrite(STDERR, "[LOI] Không tìm thấy bản sao lưu hợp lệ: $target\n");
    exit(1);
}

if (!$confirmed) {
    fwrite(STDERR, "[CANH BAO] Khôi phục sẽ GHI ĐÈ toàn bộ dữ liệu hiện tại bằng bản '$target'.\nThêm cờ --yes để xác nhận.\n");
    exit(2);
}

$srcDir = $backupsRoot . '/' . $target;
$sqlPath = $srcDir . '/database.sql';
$mfPath = $srcDir . '/manifest.json';
if (is_file($mfPath)) {
    $mf = json_decode((string)file_get_contents($mfPath), true) ?: [];
    if (!empty($mf['sql_sha256'])) {
        $actual = hash_file('sha256', $sqlPath);
        if (!hash_equals((string)$mf['sql_sha256'], (string)$actual)) {
            fwrite(STDERR, "[LOI] Mã kiểm tra SHA-256 của database.sql không khớp! Dừng khôi phục để bảo vệ dữ liệu.\n");
            exit(1);
        }
    }
}

// Tạo bản sao lưu an toàn trước khi ghi đè
if (!$skipPre) {
    echo "[1/3] Tạo bản sao lưu an toàn hiện trạng trước khi khôi phục...\n";
    $phpBin = PHP_BINARY ?: 'php';
    passthru(escapeshellarg($phpBin) . ' ' . escapeshellarg(__DIR__ . '/backup.php') . ' --tag=pre_restore', $rc);
    if ($rc !== 0) {
        fwrite(STDERR, "[LOI] Không tạo được bản sao lưu an toàn trước khi khôi phục. Dừng lại.\n");
        exit(1);
    }
}

echo "[2/3] Đang khôi phục CSDL từ backups/$target/database.sql...\n";
$sql = (string)file_get_contents($sqlPath);
$delimiter = ';';
$buf = '';
$executed = 0;

$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (preg_split("/\r\n|\n|\r/", $sql) as $line) {
    $trim = trim($line);
    if ($trim === '' || strpos($trim, '--') === 0) continue;
    if (preg_match('/^DELIMITER\s+(\S+)$/i', $trim, $m)) {
        $delimiter = $m[1];
        continue;
    }
    $buf .= $line . "\n";
    if (substr(rtrim($buf), -strlen($delimiter)) === $delimiter) {
        $stmtSql = trim(substr(rtrim($buf), 0, -strlen($delimiter)));
        $buf = '';
        if ($stmtSql !== '') {
            $pdo->exec($stmtSql);
            $executed++;
        }
    }
}
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

echo "[3/3] Đang khôi phục ảnh xe...\n";
$uploadsDir = $rootDir . '/uploads/cars';
if (!is_dir($uploadsDir)) mkdir($uploadsDir, 0755, true);
$restoredImgs = 0;
if (is_file($srcDir . '/uploads_cars.zip') && class_exists('ZipArchive')) {
    $zip = new ZipArchive();
    if ($zip->open($srcDir . '/uploads_cars.zip') === true) {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = basename((string)$zip->getNameIndex($i));
            if ($name === '' || strpos($name, '..') !== false) continue;
            $data = $zip->getFromIndex($i);
            if ($data !== false) {
                file_put_contents($uploadsDir . '/' . $name, $data);
                $restoredImgs++;
            }
        }
        $zip->close();
    }
} elseif (is_dir($srcDir . '/uploads_cars')) {
    foreach (scandir($srcDir . '/uploads_cars') ?: [] as $f) {
        if ($f === '.' || $f === '..') continue;
        $from = $srcDir . '/uploads_cars/' . $f;
        if (is_file($from) && @copy($from, $uploadsDir . '/' . $f)) $restoredImgs++;
    }
}

echo "[OK] Khôi phục hoàn tất: $executed lệnh SQL, $restoredImgs ảnh xe từ backups/$target.\n";
