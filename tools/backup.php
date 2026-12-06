<?php
// Sao lưu toàn bộ CSDL (database.sql) + ảnh xe (uploads/cars) vào backups/YYYYMMDD_HHMMSS/.
// Dùng: php tools/backup.php [--keep=14] [--tag=auto]
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/../config/db.php';

$keep = 14;
$tag = '';
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--keep=(\d+)$/', $arg, $m)) $keep = max(1, (int)$m[1]);
    elseif (preg_match('/^--tag=([a-zA-Z0-9_-]{1,24})$/', $arg, $m)) $tag = '_' . $m[1];
}

$rootDir = dirname(__DIR__);
$backupsRoot = $rootDir . '/backups';
if (!is_dir($backupsRoot)) mkdir($backupsRoot, 0755, true);

$stamp = date('Ymd_His') . $tag;
$destDir = $backupsRoot . '/' . $stamp;
if (!is_dir($destDir)) mkdir($destDir, 0755, true);

$sqlPath = $destDir . '/database.sql';

// 1. Sao lưu CSDL bằng PHP PDO (luôn chạy ổn định trên mọi máy, không phụ thuộc đường dẫn mysqldump)
$fh = fopen($sqlPath, 'wb');
if (!$fh) {
    fwrite(STDERR, "[LOI] Không tạo được tệp $sqlPath\n");
    exit(1);
}

$dbName = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
$ver = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
fwrite($fh, "-- Thu Do Car Manager SQL Backup\n");
fwrite($fh, "-- Created: " . date('Y-m-d H:i:s') . " (+07:00)\n");
fwrite($fh, "-- Database: `$dbName` ($ver)\n\n");
fwrite($fh, "SET NAMES utf8mb4;\nSET time_zone = '+07:00';\nSET FOREIGN_KEY_CHECKS = 0;\n\n");

$tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
$rowStats = [];
foreach ($tables as $tRow) {
    $table = $tRow[0];
    $qt = '`' . str_replace('`', '``', $table) . '`';
    $createRow = $pdo->query("SHOW CREATE TABLE $qt")->fetch(PDO::FETCH_NUM);
    $createSql = $createRow[1] ?? '';
    fwrite($fh, "-- ----------------------------\n-- Table: $table\n-- ----------------------------\n");
    fwrite($fh, "DROP TABLE IF EXISTS $qt;\n$createSql;\n\n");

    $stmt = $pdo->query("SELECT * FROM $qt");
    $count = 0;
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $cols = array_map(fn($c) => '`' . str_replace('`', '``', $c) . '`', array_keys($row));
        $vals = array_map(function ($v) use ($pdo) {
            if ($v === null) return 'NULL';
            return $pdo->quote((string)$v);
        }, array_values($row));
        fwrite($fh, "INSERT INTO $qt (" . implode(',', $cols) . ") VALUES (" . implode(',', $vals) . ");\n");
        $count++;
    }
    $rowStats[$table] = $count;
    fwrite($fh, "\n");
}

// Xuất triggers (ví dụ trigger bảo vệ sổ thu chi chỉ-thêm)
$triggers = $pdo->query('SHOW TRIGGERS')->fetchAll(PDO::FETCH_ASSOC);
if ($triggers) {
    fwrite($fh, "-- ----------------------------\n-- Triggers\n-- ----------------------------\n");
    foreach ($triggers as $tr) {
        $trName = '`' . str_replace('`', '``', $tr['Trigger']) . '`';
        $trCreate = $pdo->query("SHOW CREATE TRIGGER $trName")->fetch(PDO::FETCH_ASSOC);
        $sqlTr = $trCreate['SQL Original Statement'] ?? '';
        if ($sqlTr !== '') {
            fwrite($fh, "DROP TRIGGER IF EXISTS $trName;\nDELIMITER ;;\n$sqlTr;;\nDELIMITER ;\n\n");
        }
    }
}

fwrite($fh, "SET FOREIGN_KEY_CHECKS = 1;\n");
fclose($fh);
$sqlSha = hash_file('sha256', $sqlPath);

// 2. Sao lưu thư mục ảnh uploads/cars
$uploadsDir = $rootDir . '/uploads/cars';
$imgCount = 0;
$imgMode = 'none';
if (is_dir($uploadsDir)) {
    $imgFiles = [];
    foreach (scandir($uploadsDir) ?: [] as $f) {
        if ($f === '.' || $f === '..' || $f === '.gitkeep') continue;
        $full = $uploadsDir . '/' . $f;
        if (is_file($full)) $imgFiles[] = [$f, $full];
    }
    if ($imgFiles) {
        if (class_exists('ZipArchive')) {
            $zip = new ZipArchive();
            $zipPath = $destDir . '/uploads_cars.zip';
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
                foreach ($imgFiles as [$f, $full]) {
                    $zip->addFile($full, $f);
                    $imgCount++;
                }
                $zip->close();
                $imgMode = 'zip';
            }
        }
        if ($imgMode === 'none') {
            $copyDir = $destDir . '/uploads_cars';
            mkdir($copyDir, 0755, true);
            foreach ($imgFiles as [$f, $full]) {
                if (@copy($full, $copyDir . '/' . $f)) $imgCount++;
            }
            $imgMode = 'dir';
        }
    }
}

// 3. Ghi manifest.json để xác thực khi khôi phục
$manifest = [
    'created_at'   => date('c'),
    'database'     => $dbName,
    'db_version'   => $ver,
    'sql_file'     => 'database.sql',
    'sql_bytes'    => filesize($sqlPath),
    'sql_sha256'   => $sqlSha,
    'tables_count' => count($rowStats),
    'rows'         => $rowStats,
    'images_count' => $imgCount,
    'images_mode'  => $imgMode,
];
file_put_contents($destDir . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

// 4. Dọn bản sao lưu cũ vượt quá giới hạn $keep
$allDirs = [];
foreach (scandir($backupsRoot) ?: [] as $d) {
    if ($d === '.' || $d === '..' || !is_dir($backupsRoot . '/' . $d)) continue;
    if (is_file($backupsRoot . '/' . $d . '/manifest.json')) $allDirs[] = $d;
}
rsort($allDirs);
$removed = 0;
foreach (array_slice($allDirs, $keep) as $old) {
    $oldPath = $backupsRoot . '/' . $old;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($oldPath, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        if ($item->isDir()) @rmdir($item->getPathname());
        else @unlink($item->getPathname());
    }
    if (@rmdir($oldPath)) $removed++;
}

echo "[OK] Sao lưu hoàn tất: backups/$stamp\n";
echo "     CSDL : " . count($rowStats) . " bảng, " . array_sum($rowStats) . " dòng (" . round(filesize($sqlPath) / 1024, 1) . " KB)\n";
echo "     Ảnh  : $imgCount tệp ($imgMode)\n";
if ($removed > 0) echo "     Dọn  : đã xóa $removed bản cũ (giữ tối đa $keep bản gần nhất)\n";
