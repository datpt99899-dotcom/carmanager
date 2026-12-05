<?php
// Kiểm tra dữ liệu: php tools/kiemtra_du_lieu.php          (chỉ báo cáo)
//                   php tools/kiemtra_du_lieu.php --fix    (tự sửa những chỗ nhận ra được rồi báo cáo lại)
if (PHP_SAPI !== 'cli') { http_response_code(404); exit('Not found'); }
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/legacy.php';
$fix = in_array('--fix', $argv ?? [], true);
$warn = 0; $line = fn(string $s = '') => print($s . "\n");
$h = fn(string $s) => $line("\n=== $s ===");

$h('1. ĐANG KẾT NỐI VÀO ĐÂU');
$ver = $pdo->query('SELECT VERSION()')->fetchColumn();
$line("Máy chủ {$__cfg['host']}:{$__cfg['port']}  |  CSDL: {$__cfg['db']}  |  phiên bản $ver");
foreach (['xe', 'khachhang', 'taikhoan', 'nhanvien', 'phieuban', 'phieunhap', 'phieuspa', 'congno', 'giaodichtaichinh'] as $t) {
    try { $line(sprintf('  %-18s %d dòng', $t, (int)$pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn())); } catch (Throwable $e) { $line("  $t: KHÔNG CÓ BẢNG (chưa chạy migrate?)"); $warn++; }
}
$line('  (Nếu số dòng ở đây KHÁC dữ liệu bạn nhớ đã nhập, ứng dụng đang nối nhầm CSDL/cổng: xem config/db.php, config/local.php, runtime\\dbport.txt.)');

if ($fix) {
    $h('SỬA TỰ ĐỘNG (--fix)');
    $pdo->beginTransaction();
    try {
        $r = legacy_fix($pdo);
        if (!$r) $line('Không có giá trị trạng thái/vai trò nào cần đổi.');
        foreach ($r as $x) $line(sprintf("  %-28s '%s' → '%s'  (%d dòng)", $x['cot'], $x['tu'], $x['thanh'], $x['so_dong']));
        // Tài khoản chưa có hồ sơ nhân viên thì nhiều chức năng (tạo phiếu, duyệt...) báo lỗi → tạo hồ sơ tối thiểu.
        $n = $pdo->exec("INSERT INTO nhanvien (hoten, chucvu, mataikhoan) SELECT t.tendangnhap, t.phanquyen, t.mataikhoan FROM taikhoan t WHERE NOT EXISTS (SELECT 1 FROM nhanvien n WHERE n.mataikhoan = t.mataikhoan)");
        if ($n) $line("  Đã tạo $n hồ sơ nhân viên còn thiếu cho tài khoản.");
        // Giá vốn xe (chưa bán) = giá mua + chi phí spa đã hoàn tất.
        $ids = $pdo->query("SELECT maxe FROM xe WHERE trangthai NOT IN ('SOLD','PROPOSED','BUYING','REJECTED') AND ABS(giavon - (giamua_vao + tongchiphi_spa)) > 0.01")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) recalc_car_spa_cost($pdo, (int)$id);
        if ($ids) $line('  Đã tính lại giá vốn cho ' . count($ids) . ' xe.');
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); $line('LỖI khi sửa, đã hoàn tác: ' . $e->getMessage()); exit(1); }
}

$h('2. GIÁ TRỊ TRẠNG THÁI / VAI TRÒ (phải đúng mã ứng dụng dùng)');
$bad = 0;
foreach (legacy_scan($pdo) as $r) {
    if (!empty($r['loi'])) { $line("  {$r['cot']}: {$r['gia_tri']}"); continue; }
    $mark = $r['hop_le'] ? 'OK  ' : ($r['chuan'] ? 'SỬA ' : 'LẠ  ');
    $line(sprintf("  [%s] %-28s '%s'  × %d dòng%s", $mark, $r['cot'], $r['gia_tri'], $r['so_dong'], $r['hop_le'] ? '' : ($r['chuan'] ? "  → nên là '{$r['chuan']}'" : '  → KHÔNG nhận ra, cần sửa tay')));
    if (!$r['hop_le']) $bad++;
}
if ($bad) { $warn += $bad; $line("  => Có $bad nhóm giá trị chưa chuẩn. Chạy: php tools/kiemtra_du_lieu.php --fix"); } else $line('  => Tất cả đúng mã.');

$h('3. TÀI KHOẢN');
$roles = array_flip(['giamdoc', 'quanly', 'sales', 'thumua', 'kithuat', 'ketoan', 'admin', 'staff']);
foreach ($pdo->query("SELECT t.tendangnhap, t.phanquyen, t.trangthai, (SELECT COUNT(*) FROM nhanvien n WHERE n.mataikhoan = t.mataikhoan) AS co_nv FROM taikhoan t ORDER BY t.mataikhoan")->fetchAll() as $t) {
    $ok = isset($roles[$t['phanquyen']]) && (int)$t['co_nv'] > 0;
    $line(sprintf("  %-14s vai trò '%s'  %s  %s", $t['tendangnhap'], $t['phanquyen'], (int)$t['trangthai'] ? 'đang hoạt động' : 'ĐÃ KHÓA', $ok ? 'OK' : '<<< ' . (!isset($roles[$t['phanquyen']]) ? 'vai trò không hợp lệ' : 'chưa có hồ sơ nhân viên')));
    if (!$ok) $warn++;
}

$h('4. XE: TRẠNG THÁI VÀ DỮ LIỆU LIÊN QUAN');
$q = fn(string $sql) => (int)$pdo->query($sql)->fetchColumn();
$line('  Số xe theo trạng thái: ' . json_encode($pdo->query("SELECT trangthai, COUNT(*) n FROM xe GROUP BY trangthai")->fetchAll(PDO::FETCH_KEY_PAIR), JSON_UNESCAPED_UNICODE));
$line('  Xe hiện khi lọc "Sẵn sàng bán": ' . $q("SELECT COUNT(*) FROM xe WHERE trangthai='READY'") . '  |  Xe hiện trong ô chọn của phiếu Spa: ' . $q("SELECT COUNT(*) FROM xe WHERE trangthai NOT IN ('PROPOSED','BUYING','REJECTED')"));
$checks = [
    ["Xe 'Sẵn sàng bán'/'Đã cọc' chưa có giá bán dự kiến", "SELECT COUNT(*) FROM xe WHERE trangthai IN ('READY','DEPOSITED') AND (giaban_dukien IS NULL OR giaban_dukien <= 0)"],
    ["Xe 'Đã bán' nhưng không có phiếu bán SOLD", "SELECT COUNT(*) FROM xe x WHERE x.trangthai='SOLD' AND NOT EXISTS (SELECT 1 FROM phieuban p WHERE p.maxe=x.maxe AND p.trangthai_giaodich='SOLD')"],
    ["Xe 'Đã cọc' nhưng không có phiếu cọc đang hiệu lực", "SELECT COUNT(*) FROM xe x WHERE x.trangthai='DEPOSITED' AND NOT EXISTS (SELECT 1 FROM phieuban p WHERE p.maxe=x.maxe AND p.trangthai_giaodich='DEPOSITED')"],
    ["Xe còn 'Sẵn sàng bán/Mới nhập' nhưng có phiếu cọc/bán đang hiệu lực", "SELECT COUNT(*) FROM xe x WHERE x.trangthai IN ('READY','NEW') AND EXISTS (SELECT 1 FROM phieuban p WHERE p.maxe=x.maxe AND p.trangthai_giaodich IN ('DEPOSITED','SOLD'))"],
    ["Xe 'Đang spa' nhưng không có phiếu spa đang mở", "SELECT COUNT(*) FROM xe x WHERE x.trangthai='SPA' AND NOT EXISTS (SELECT 1 FROM phieuspa s WHERE s.maxe=x.maxe AND s.trangthai IN ('OPEN','IN_PROGRESS'))"],
    ["Giá vốn khác (giá mua + chi phí spa) ở xe chưa bán", "SELECT COUNT(*) FROM xe WHERE trangthai NOT IN ('SOLD','PROPOSED','BUYING','REJECTED') AND ABS(giavon - (giamua_vao + tongchiphi_spa)) > 0.01"],
    ["Xe tồn kho thiếu ngày nhập (không tính được tuổi tồn)", "SELECT COUNT(*) FROM xe WHERE trangthai IN ('NEW','SPA','READY','DEPOSITED') AND ngaynhap IS NULL"],
];
foreach ($checks as [$name, $sql]) { try { $n = $q($sql); } catch (Throwable $e) { $line("  ?  $name: không kiểm tra được"); continue; } $line(sprintf('  %s %s: %d', $n ? '<<<' : 'OK ', $name, $n)); if ($n) $warn++; }

$line("\n" . ($warn ? "KẾT LUẬN: còn $warn điểm cần xem (đánh dấu <<<, SỬA, LẠ ở trên)." : 'KẾT LUẬN: dữ liệu ổn, không phát hiện bất thường.'));
exit($warn ? 2 : 0);
