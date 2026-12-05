<?php
// Hàm dùng chung cho công cụ dòng lệnh (migrate, install). Chỉ chạy bằng CLI.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function t_table_exists(PDO $pdo, string $t): bool {
  $s = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
  $s->execute([$t]); return (int)$s->fetchColumn() > 0;
}
function t_col_exists(PDO $pdo, string $t, string $c): bool {
  $s = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
  $s->execute([$t, $c]); return (int)$s->fetchColumn() > 0;
}
function t_index_exists(PDO $pdo, string $t, string $idx): bool {
  $s = $pdo->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?');
  $s->execute([$t, $idx]); return (int)$s->fetchColumn() > 0;
}
/** Tên các chỉ mục UNIQUE một cột trên $col (không tính PRIMARY). */
function t_unique_indexes_on(PDO $pdo, string $t, string $col): array {
  $s = $pdo->prepare("SELECT s.index_name FROM information_schema.statistics s
    WHERE s.table_schema = DATABASE() AND s.table_name = ? AND s.non_unique = 0 AND s.index_name <> 'PRIMARY'
    GROUP BY s.index_name HAVING COUNT(*) = 1 AND MAX(s.column_name) = ?");
  $s->execute([$t, $col]); return $s->fetchAll(PDO::FETCH_COLUMN);
}
function t_add_col(PDO $pdo, string $t, string $c, string $def): bool {
  if (t_col_exists($pdo, $t, $c)) return false;
  $pdo->exec("ALTER TABLE `$t` ADD COLUMN `$c` $def"); return true;
}
function t_run_sql_file(PDO $pdo, string $file): void {
  $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents($file));
  foreach (array_filter(array_map('trim', explode(";\n", $sql))) as $stmt) { $pdo->exec($stmt); }
}
