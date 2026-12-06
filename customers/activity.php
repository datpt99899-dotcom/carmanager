<?php
// Quản lý lịch hẹn xem xe / lái thử & nhật ký tư vấn cho khách hàng.
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/showroom_plus.php';
require_perm('kh.sua');
require_post();

$khId = (int)($_POST['makhachhang'] ?? 0);
$action = (string)($_POST['action'] ?? 'create');
$back = (($_POST['back'] ?? '') === 'list') ? 'customers/index.php' : ($khId > 0 ? 'customers/view.php?id=' . $khId : 'customers/index.php');
$nv = get_current_employee_id($pdo);

try {
    if ($khId <= 0) throw new RuntimeException('Thiếu mã khách hàng.');
    if ($nv <= 0) throw new RuntimeException('Tài khoản của bạn chưa có hồ sơ nhân viên.');

    if ($action === 'create') {
        $loai = (string)($_POST['loai'] ?? 'XEM_XE');
        if (!isset(crm_activity_types()[$loai])) throw new RuntimeException('Loại lịch hẹn không hợp lệ.');
        $tgRaw = trim((string)($_POST['thoigian_hen'] ?? ''));
        $tg = str_replace('T', ' ', $tgRaw);
        if (strlen($tg) === 16) $tg .= ':00';
        $dt = DateTime::createFromFormat('Y-m-d H:i:s', $tg);
        if (!$dt || $dt->format('Y-m-d H:i:s') !== $tg) throw new RuntimeException('Thời gian hẹn không hợp lệ.');
        $maxe = (int)($_POST['maxe'] ?? 0);
        $ghichu = trim((string)($_POST['ghichu'] ?? ''));
        if (mb_strlen($ghichu) > 500) throw new RuntimeException('Ghi chú tối đa 500 ký tự.');

        $pdo->prepare("INSERT INTO lichhen_khach (makhachhang, maxe, manhanvien, loai, thoigian_hen, trangthai, ghichu) VALUES (?,?,?,?,?, 'CHO_HEN', ?)")
            ->execute([$khId, $maxe > 0 ? $maxe : null, $nv, $loai, $tg, $ghichu !== '' ? $ghichu : null]);
        audit_log($pdo, 'TAO_LICH_HEN', 'lichhen_khach', (int)$pdo->lastInsertId(), ['makhachhang' => $khId, 'loai' => $loai, 'thoigian' => $tg]);
        flash_set('success', 'Đã lưu lịch hẹn / tư vấn.');
    } elseif ($action === 'status') {
        $id = (int)($_POST['id'] ?? 0);
        $to = (string)($_POST['trangthai'] ?? '');
        if (!in_array($to, ['DA_GAP', 'HUY'], true)) throw new RuntimeException('Trạng thái không hợp lệ.');
        $pdo->prepare('UPDATE lichhen_khach SET trangthai = ? WHERE id = ? AND makhachhang = ?')->execute([$to, $id, $khId]);
        audit_log($pdo, 'CAP_NHAT_LICH_HEN', 'lichhen_khach', $id, ['trangthai' => $to]);
        flash_set('success', $to === 'DA_GAP' ? 'Đã đánh dấu đã gặp khách.' : 'Đã hủy lịch hẹn.');
    } else {
        throw new RuntimeException('Thao tác không hợp lệ.');
    }
} catch (RuntimeException $e) {
    flash_set('error', $e->getMessage());
} catch (Throwable $e) {
    error_log('customers/activity: ' . $e->getMessage());
    flash_set('error', 'Không lưu được lịch hẹn. Vui lòng thử lại.');
}
redirect($back);
