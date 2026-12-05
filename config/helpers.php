<?php
// Helpers dùng chung cho toàn bộ project.
// Mục tiêu: Tự nhận diện đúng BASE_URL dù bạn đặt project ở /car/ hay /car_showroom/car/ ...

if (!defined('BASE_URL')) {
    $projectRoot = realpath(dirname(__DIR__));
    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;

    $base = '';
    if ($docRoot && $projectRoot && strpos($projectRoot, $docRoot) === 0) {
        $rel = substr($projectRoot, strlen($docRoot));
        $rel = str_replace('\\', '/', $rel);
        if ($rel === '') {
            $base = '';
        } else {
            $base = '/' . ltrim($rel, '/');
            $base = rtrim($base, '/');
        }
    } else {
        $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
        $dir = str_replace('\\', '/', dirname($scriptName));
        $base = $dir === '/' ? '' : rtrim($dir, '/');
    }

    define('BASE_URL', $base);
}

function url(string $path = ''): string {
    $path = ltrim($path, '/');
    return (BASE_URL === '' ? '' : BASE_URL) . '/' . $path;
}

function redirect(string $path): void {
    header('Location: ' . url($path));
    exit;
}

function e($s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function flash_set(string $key, string $msg): void {
    secure_session_start();
    $_SESSION['_flash'][$key] = $msg;
}

function flash_get(string $key): ?string {
    secure_session_start();
    if (!isset($_SESSION['_flash'][$key])) return null;
    $msg = $_SESSION['_flash'][$key];
    unset($_SESSION['_flash'][$key]);
    return $msg;
}

/**
 * Hiển thị tiền VND CHÍNH XÁC. Chỉ rút gọn ("25 triệu") khi con số tròn đúng; nếu không thì in đầy đủ.
 * (Bản cũ cắt phần dư: 25.500.000 hiện "25 triệu" => báo cáo giá vốn/lợi nhuận sai tới 999.999 đ mỗi số.)
 */
function money($amount): string {
    $amount = round((float)($amount ?? 0), 2);
    if ($amount == 0) return '0';
    $sign = $amount < 0 ? '-' : '';
    $abs = abs($amount);
    $isInt = abs($abs - round($abs)) < 0.005;
    $value = (int)round($abs);
    if ($isInt && $value >= 1000000 && $value % 1000000 === 0) {
        $ty = intdiv($value, 1000000000);
        $trieu = intdiv($value % 1000000000, 1000000);
        if ($ty > 0) return $sign . $ty . ' tỉ' . ($trieu > 0 ? ' ' . $trieu . ' triệu' : '');
        return $sign . $trieu . ' triệu';
    }
    if ($isInt && $value >= 1000 && $value < 1000000 && $value % 1000 === 0) {
        return $sign . intdiv($value, 1000) . ' nghìn';
    }
    return $sign . number_format($abs, $isInt ? 0 : 2, ',', '.') . ' đ';
}

function current_user(): ?array {
    secure_session_start();
    return $_SESSION['user'] ?? null;
}

function current_role(): string {
    $user = current_user();
    return (string)($user['role'] ?? '');
}

function has_role($roles): bool {
    $role = current_role();
    $roles = is_array($roles) ? $roles : [$roles];
    return in_array($role, $roles, true);
}

function require_roles($roles): void {
    if (!has_role($roles)) {
        flash_set('error', 'Bạn không có quyền truy cập chức năng này.');
        redirect('index.php');
    }
}

function role_label(string $role): string {
    $labels = [
        'giamdoc' => 'Tổng Giám đốc',
        'quanly' => 'Quản lý showroom',
        'sales' => 'Sales',
        'thumua' => 'Thu mua',
        'kithuat' => 'Kỹ thuật',
        'ketoan' => 'Kế toán',
        'admin' => 'Quản trị',
        'staff' => 'Nhân viên',
    ];
    return $labels[$role] ?? $role;
}

function get_current_employee_id(PDO $pdo): int {
    $user = current_user();
    $accountId = (int)($user['id'] ?? 0);
    if ($accountId <= 0) return 0;
    if (!empty($user['employee_id'])) return (int)$user['employee_id'];

    $stmt = $pdo->prepare('SELECT manhanvien FROM nhanvien WHERE mataikhoan=? LIMIT 1');
    $stmt->execute([$accountId]);
    $employeeId = (int)($stmt->fetchColumn() ?: 0);

    if ($employeeId > 0 && session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['user']['employee_id'] = $employeeId;
    }
    return $employeeId;
}

function ensure_default_garage(PDO $pdo, string $name = 'Gara liên kết'): int {
    $name = trim($name) !== '' ? trim($name) : 'Gara liên kết';
    $stmt = $pdo->prepare("SELECT madoitac FROM doitac WHERE loai_doitac='gara' AND tendoitac=? LIMIT 1");
    $stmt->execute([$name]);
    $id = (int)($stmt->fetchColumn() ?: 0);
    if ($id > 0) return $id;

    $stmt = $pdo->prepare("INSERT INTO doitac(tendoitac, loai_doitac, ghichu) VALUES(?, 'gara', 'Tạo tự động từ chức năng Spa xe')");
    $stmt->execute([$name]);
    return (int)$pdo->lastInsertId();
}

function recalc_car_spa_cost(PDO $pdo, int $maxe): void {
    // Chỉ tính chi phí spa ĐÃ HOÀN TẤT (DONE). Phiếu mới/đang làm chưa phát sinh chi phí thật.
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(c.chiphi_thucte),0)
                           FROM phieuspa p
                           JOIN chitietspa c ON c.maphieuspa = p.maphieuspa
                           WHERE p.maxe=? AND p.trangthai = 'DONE'");
    $stmt->execute([$maxe]);
    $totalSpa = (float)($stmt->fetchColumn() ?: 0);

    $stmt = $pdo->prepare("UPDATE xe SET tongchiphi_spa=?, giavon=giamua_vao + ? WHERE maxe=?");
    $stmt->execute([$totalSpa, $totalSpa, $maxe]);
}

/** Đồng bộ trạng thái xe theo các phiếu spa: có phiếu mở => SPA; hết phiếu mở và xe đang SPA => READY. */
function sync_car_status_from_spa(PDO $pdo, int $maxe, int $manhanvien = 0): void {
    $stmt = $pdo->prepare('SELECT trangthai FROM xe WHERE maxe=? LIMIT 1');
    $stmt->execute([$maxe]);
    $current = (string)($stmt->fetchColumn() ?: '');
    if (in_array($current, ['SOLD', 'DEPOSITED'], true)) return;

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM phieuspa WHERE maxe=? AND trangthai IN ('OPEN','IN_PROGRESS')");
    $stmt->execute([$maxe]);
    $openSpa = (int)$stmt->fetchColumn();

    if ($openSpa > 0 && $current !== 'SPA') {
        car_set_status($pdo, $maxe, 'SPA', $manhanvien, 'Có phiếu spa đang mở');
    } elseif ($openSpa === 0 && $current === 'SPA') {
        // Hết phiếu spa: chỉ lên "Sẵn sàng bán" khi giấy tờ bắt buộc đã đạt và có giá niêm yết; nếu không thì về "Mới nhập".
        $blockers = car_ready_blockers($pdo, $maxe);
        $gia = $pdo->prepare('SELECT giaban_dukien FROM xe WHERE maxe=?'); $gia->execute([$maxe]);
        if ($blockers || (float)$gia->fetchColumn() <= 0) {
            car_set_status($pdo, $maxe, 'NEW', $manhanvien, 'Hết phiếu spa nhưng chưa đủ điều kiện lên bán' . ($blockers ? ': ' . implode('; ', $blockers) : ': chưa có giá niêm yết'));
        } else {
            car_set_status($pdo, $maxe, 'READY', $manhanvien, 'Hoàn tất/hủy hết phiếu spa');
        }
    }
}


function resolve_image_path(?string $path): string {
    $path = trim((string)$path);
    if ($path === '') return '';
    if (preg_match('~^https?://~i', $path)) return $path;
    if (strpos($path, '/') === 0) return $path;
    if (!is_file(dirname(__DIR__) . '/' . ltrim($path, '/'))) return ''; // tệp ảnh đã mất: dùng ảnh mặc định, không hiện ảnh hỏng
    return url(ltrim($path, '/'));
}

function fallback_car_images(): array {
    return [
        'vinfast' => url('uploads/cars/vf3.jpg'),
        'kia' => url('uploads/cars/morning.jpg'),
        'suzuki' => url('uploads/cars/carry.jpg'),
        'hyundai' => url('uploads/cars/elantra.jpg'),
        'ford' => url('uploads/cars/everest.jpg'),
        'default_0' => url('uploads/cars/vf3.jpg'),
        'default_1' => url('uploads/cars/morning.jpg'),
        'default_2' => url('uploads/cars/carry.jpg'),
        'default_3' => url('uploads/cars/elantra.jpg'),
        'default_4' => url('uploads/cars/everest.jpg'),
        'default_5' => url('uploads/cars/vf3b.jpg'),
        'default_6' => url('uploads/cars/morningb.jpg'),
        'default_7' => url('uploads/cars/carryb.jpg'),
        'default_8' => url('uploads/cars/elantrab.jpg'),
        'default_9' => url('uploads/cars/everestb.jpg'),
    ];
}

function get_car_image(array $car, int $index = 0): string {
    $direct = resolve_image_path($car['hinhanh'] ?? '');
    if ($direct !== '') return $direct;
    $pool = fallback_car_images();
    $haystack = mb_strtolower(trim(($car['hangxe'] ?? '') . ' ' . ($car['dongxe'] ?? '')));
    foreach (['vinfast','kia','suzuki','hyundai','ford'] as $key) {
        if ($haystack !== '' && strpos($haystack, $key) !== false) return $pool[$key];
    }
    $pick = 'default_' . (((int)($car['maxe'] ?? $index) + $index) % 10);
    return $pool[$pick] ?? $pool['default_0'];
}

function car_title(array $car): string {
    $year = trim((string)($car['namsanxuat'] ?? ''));
    $name = trim(($car['hangxe'] ?? '') . ' ' . ($car['dongxe'] ?? ''));
    return trim(($year !== '' ? $year . ' - ' : '') . $name);
}

function short_text(?string $text, int $limit = 80): string {
    $text = trim((string)$text);
    if ($text === '') return 'Xe đẹp, hồ sơ rõ ràng, sẵn sàng kiểm tra và giao dịch.';
    if (mb_strlen($text) <= $limit) return $text;
    return rtrim(mb_substr($text, 0, $limit - 1)) . '…';
}

// ======================================================================
// NÂNG CẤP: phiên an toàn, CSRF, phân quyền tập trung, nhật ký, sổ giao dịch, chuyển trạng thái xe
// ======================================================================

function is_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function secure_session_start(): void {
    if (session_status() !== PHP_SESSION_NONE) return;
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: same-origin');
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('carshowroom_sid');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

function csrf_token(): string {
    secure_session_start();
    if (empty($_SESSION['_csrf'])) $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['_csrf'];
}

function csrf_field(): string {
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/** Bắt buộc request là POST và có CSRF token đúng. Dùng ở đầu mọi trang ghi dữ liệu. */
function require_post(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        exit('Chỉ chấp nhận phương thức POST.');
    }
    $sent = $_POST['_csrf'] ?? '';
    $have = $_SESSION['_csrf'] ?? '';
    if (!is_string($sent) || $have === '' || !hash_equals($have, $sent)) {
        http_response_code(403);
        exit('Phiên làm việc không hợp lệ (CSRF). Hãy quay lại, tải lại trang và thử lại.');
    }
}

function permissions_map(): array {
    static $map = null;
    return $map ??= require __DIR__ . '/permissions.php';
}

function can(string $perm): bool {
    $roles = permissions_map()[$perm] ?? null;
    if ($roles === null) return false; // quyền không khai báo => từ chối
    return has_role($roles);
}

function require_perm(string $perm): void {
    if (!can($perm)) {
        audit_log_safe('TU_CHOI_QUYEN', null, null, ['quyen' => $perm, 'url' => $_SERVER['REQUEST_URI'] ?? '']);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            flash_set('error', 'Bạn không có quyền thực hiện thao tác này.');
            redirect('index.php');
        }
        flash_set('error', 'Bạn không có quyền truy cập chức năng này.');
        redirect('index.php');
    }
}

function all_roles(): array {
    return ['giamdoc', 'quanly', 'sales', 'thumua', 'kithuat', 'ketoan', 'admin', 'staff'];
}

function client_ip(): string {
    return (string)($_SERVER['REMOTE_ADDR'] ?? '');
}

/** Ghi nhật ký hệ thống (chỉ thêm). Không bao giờ ghi mật khẩu/token. */
function audit_log(PDO $pdo, string $action, ?string $object = null, ?int $objectId = null, array $detail = []): void {
    $mask = function ($v) use (&$mask) {
        if (!is_array($v)) return $v;
        foreach ($v as $k => $x) {
            if (preg_match('/matkhau|password|token|_csrf/i', (string)$k)) $v[$k] = '***'; else $v[$k] = $mask($x);
        }
        return $v;
    };
    $uid = $_SESSION['user']['id'] ?? null;
    $stmt = $pdo->prepare('INSERT INTO nhatky_hethong (mataikhoan, hanhdong, doituong, madoituong, chitiet, ip) VALUES (?,?,?,?,?,?)');
    $stmt->execute([$uid, $action, $object, $objectId, $detail ? json_encode($mask($detail), JSON_UNESCAPED_UNICODE) : null, client_ip() ?: null]);
}

/** Dùng khi chưa chắc có $pdo / không muốn lỗi nhật ký làm hỏng luồng chính. */
function audit_log_safe(string $action, ?string $object = null, ?int $objectId = null, array $detail = []): void {
    global $pdo;
    if (!isset($pdo) || !($pdo instanceof PDO)) return;
    try { audit_log($pdo, $action, $object, $objectId, $detail); } catch (Throwable $e) { error_log('audit_log: ' . $e->getMessage()); }
}

/** Kiểm tra mật khẩu (độ dài tối thiểu 10, khác tên đăng nhập). Trả về danh sách lỗi. */
function password_errors(string $pw, string $username = ''): array {
    $errs = [];
    if (mb_strlen($pw) < 10) $errs[] = 'Mật khẩu phải có ít nhất 10 ký tự.';
    if (mb_strlen($pw) > 128) $errs[] = 'Mật khẩu tối đa 128 ký tự.';
    if ($username !== '' && mb_strtolower($pw) === mb_strtolower($username)) $errs[] = 'Mật khẩu không được trùng tên đăng nhập.';
    if (in_array(mb_strtolower($pw), ['123456', '1234567890', 'password', 'admin12345', 'matkhau123'], true)) $errs[] = 'Mật khẩu quá dễ đoán.';
    return $errs;
}

/** Bảng chuyển trạng thái hợp lệ của xe. Mọi thay đổi trạng thái đi qua car_set_status(). */
function car_transitions(): array {
    return [
        // Giai đoạn thu mua (đợt 2): PROPOSED = đang đề xuất/kiểm định, BUYING = đã duyệt, chờ mua, REJECTED = không mua
        'PROPOSED'  => ['BUYING', 'REJECTED'],
        'BUYING'    => ['NEW', 'REJECTED', 'PROPOSED'],
        'REJECTED'  => ['PROPOSED'],
        // Giai đoạn kinh doanh
        'NEW'       => ['SPA', 'READY'],
        'SPA'       => ['READY', 'NEW'],
        'READY'     => ['SPA', 'DEPOSITED', 'NEW'],
        'DEPOSITED' => ['SOLD', 'READY'],
        'SOLD'      => ['NEW'],   // CHỈ qua đảo đơn bán đã duyệt (UC-07, config/reversal.php); trang đổi trạng thái thủ công không cho phép
    ];
}

/** Nhãn/màu/biểu tượng trạng thái xe: MỘT nơi duy nhất (trước đây lặp ở nhiều trang). */
function car_status_labels(): array {
    return ['PROPOSED' => 'Đề xuất mua', 'BUYING' => 'Chờ mua', 'REJECTED' => 'Không mua', 'NEW' => 'Mới nhập', 'SPA' => 'Đang spa',
            'READY' => 'Sẵn sàng bán', 'DEPOSITED' => 'Đã cọc', 'SOLD' => 'Đã bán'];
}
function car_status_classes(): array {
    return ['PROPOSED' => 'status-spa', 'BUYING' => 'status-deposited', 'REJECTED' => 'status-cancel', 'NEW' => 'status-new', 'SPA' => 'status-spa',
            'READY' => 'status-ready', 'DEPOSITED' => 'status-deposited', 'SOLD' => 'status-sold'];
}
function car_status_icons(): array {
    return ['PROPOSED' => 'bi-clipboard-check', 'BUYING' => 'bi-hourglass-split', 'REJECTED' => 'bi-x-octagon', 'NEW' => 'bi-box-seam', 'SPA' => 'bi-brush',
            'READY' => 'bi-check2-circle', 'DEPOSITED' => 'bi-bookmark-check', 'SOLD' => 'bi-patch-check'];
}

/**
 * Đổi trạng thái xe: khóa dòng, kiểm tra bảng chuyển, ghi trangthaixe_log + nhật ký.
 * Chạy trong transaction của nơi gọi. Trả về trạng thái cũ. Ném RuntimeException nếu không hợp lệ.
 */
function car_set_status(PDO $pdo, int $maxe, string $new, int $manhanvien, string $note = ''): string {
    $stmt = $pdo->prepare('SELECT trangthai FROM xe WHERE maxe=? FOR UPDATE');
    $stmt->execute([$maxe]);
    $old = $stmt->fetchColumn();
    if ($old === false) throw new RuntimeException('Không tìm thấy xe.');
    if ($old === $new) return $old;
    if (!in_array($new, car_transitions()[$old] ?? [], true)) {
        throw new RuntimeException("Không thể chuyển xe từ trạng thái $old sang $new.");
    }
    $pdo->prepare('UPDATE xe SET trangthai=? WHERE maxe=?')->execute([$new, $maxe]);
    if ($manhanvien > 0) {
        $pdo->prepare('INSERT INTO trangthaixe_log (maxe, trangthai_cu, trangthai_moi, manhanvien, ghichu) VALUES (?,?,?,?,?)')
            ->execute([$maxe, $old, $new, $manhanvien, $note !== '' ? $note : null]);
    }
    audit_log($pdo, 'DOI_TRANG_THAI_XE', 'xe', $maxe, ['tu' => $old, 'den' => $new, 'ghichu' => $note]);
    return $old;
}

/**
 * Thêm một dòng vào sổ giao dịch tài chính (sổ CHỈ THÊM: DB chặn sửa/xóa; sai sót sửa bằng bút toán đảo).
 * $refs: maphieunhap, maphieuban, maphieuspa, macongno, machiphiban, dao_cua (mã dòng sổ bị đảo).
 */
function ledger_add(PDO $pdo, string $loaiphieu, string $loaiNghiepvu, float $amount, string $noidung, string $method, int $manhanvien, array $refs = []): int {
    if ($amount <= 0) throw new RuntimeException('Số tiền giao dịch phải lớn hơn 0.');
    $pdo->prepare('INSERT INTO giaodichtaichinh (loaiphieu, loai_nghiepvu, sotien, noidung, hinhthucthanhtoan, manhanvien, maphieunhap, maphieuban, maphieuspa, macongno, machiphiban, dao_cua)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$loaiphieu, $loaiNghiepvu, $amount, $noidung, $method, $manhanvien, $refs['maphieunhap'] ?? null, $refs['maphieuban'] ?? null, $refs['maphieuspa'] ?? null,
                   $refs['macongno'] ?? null, $refs['machiphiban'] ?? null, $refs['dao_cua'] ?? null]);
    return (int)$pdo->lastInsertId();
}

/** Đọc số tiền nhập từ form: chấp nhận "1.500.000" hoặc "1500000"; trả null nếu không hợp lệ. */
function parse_money_input($raw): ?float {
    $s = trim((string)$raw);
    if ($s === '') return null;
    if (preg_match('/^\d{1,3}(\.\d{3})+$/', $s)) $s = str_replace('.', '', $s);
    $s = str_replace(',', '.', $s);
    return is_numeric($s) ? (float)$s : null;
}


/** Số liệu "cần xử lý" dùng chung cho chuông thông báo và trang Tổng quan (chỉ đếm phần người dùng được phép xem). */
function attention_counts(PDO $pdo): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $out = ['mua_cho_duyet' => 0, 'no_qua_han' => 0, 'cpb_cho_xn' => 0, 'spa_dang_lam' => 0, 'spa_cho_duyet' => 0, 'dao_cho_duyet' => 0, 'ton_lau' => 0];
    try {
        if (can('mua.xem')) $out['mua_cho_duyet'] = (int)$pdo->query("SELECT COUNT(*) FROM phieunhap WHERE trangthai = 'CHO_DUYET'")->fetchColumn();
        if (can('congno.xem')) $out['no_qua_han'] = (int)$pdo->query("SELECT COUNT(*) FROM congno WHERE trangthai NOT IN ('DA_THANH_TOAN','DA_HUY') AND han_thanhtoan < CURDATE()")->fetchColumn();
        if (can('cpb.xem')) $out['cpb_cho_xn'] = (int)$pdo->query("SELECT COUNT(*) FROM chiphi_ban WHERE trangthai = 'CHO_XAC_NHAN'")->fetchColumn();
        if (can('spa.xem')) $out['spa_dang_lam'] = (int)$pdo->query("SELECT COUNT(*) FROM phieuspa WHERE trangthai IN ('OPEN','IN_PROGRESS')")->fetchColumn();
        if (can('spa.duyet')) $out['spa_cho_duyet'] = (int)$pdo->query("SELECT COUNT(*) FROM phieuspa WHERE duyet_trangthai = 'CHO_DUYET' AND trangthai IN ('OPEN','IN_PROGRESS')")->fetchColumn();
        if (can('dao.duyet')) $out['dao_cho_duyet'] = (int)$pdo->query("SELECT COUNT(*) FROM dao_don_ban WHERE trangthai = 'CHO_DUYET'")->fetchColumn();
        if (can('xe.xem')) {
            $nguong = max(1, (int)policy_value($pdo, 'NGUONG_TON_LAU', 60));
            $st = $pdo->prepare("SELECT COUNT(*) FROM xe x WHERE x.trangthai IN ('NEW','SPA','READY','DEPOSITED') AND " . stock_age_sql() . " > ?");
            $st->execute([$nguong]); $out['ton_lau'] = (int)$st->fetchColumn();
        }
    } catch (Throwable $e) { /* thiếu bảng/cột thì bỏ qua, không làm hỏng giao diện */ }
    return $cache = $out;
}

/** Rút gọn tiền cho ô KPI: 1,25 tỷ / 350 tr / 12 nghìn. (money() vẫn là hàm hiển thị chính xác.) */
function money_compact($amount): string {
    $n = (float)($amount ?? 0);
    $sign = $n < 0 ? '-' : '';
    $a = abs($n);
    if ($a >= 1e9) return $sign . rtrim(rtrim(number_format($a / 1e9, 2, ',', '.'), '0'), ',') . ' tỷ';
    if ($a >= 1e6) return $sign . rtrim(rtrim(number_format($a / 1e6, 1, ',', '.'), '0'), ',') . ' tr';
    if ($a >= 1e3) return $sign . number_format($a / 1e3, 0, ',', '.') . ' nghìn';
    return $sign . number_format($a, 0, ',', '.');
}

require_once __DIR__ . '/dot4.php';
require_once __DIR__ . '/labels.php';

/** Thông tin showroom (tên, địa chỉ, điện thoại, email): config/showroom.php, ghi đè bằng config/showroom.local.php nếu có. */
function showroom_info(): array {
    static $c = null;
    if ($c === null) {
        $c = require __DIR__ . '/showroom.php';
        $local = __DIR__ . '/showroom.local.php';
        if (is_file($local)) { $o = require $local; if (is_array($o)) $c = array_merge($c, $o); }
    }
    return $c;
}
