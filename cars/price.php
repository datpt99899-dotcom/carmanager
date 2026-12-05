<?php
// Đổi giá niêm yết / giá sàn: bắt buộc có lý do, lưu lịch sử (giá cũ/mới, người đổi, thời điểm) — FR-14.
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_perm('gia.sua');
require_post();

$maxe = (int)($_POST['maxe'] ?? 0);
$loai = (string)($_POST['loai_gia'] ?? '');
$moi = parse_money_input($_POST['gia_moi'] ?? '');
$lydo = trim((string)($_POST['lydo'] ?? ''));
$nv = get_current_employee_id($pdo);
try {
  if ($nv <= 0) throw new RuntimeException('Tài khoản của bạn chưa có hồ sơ nhân viên.');
  $pdo->beginTransaction();
  $changed = car_price_set($pdo, $maxe, $loai, $moi, $nv, $lydo);
  $pdo->commit();
  flash_set($changed ? 'success' : 'info', $changed ? 'Đã cập nhật ' . mb_strtolower(price_type_labels()[$loai]) . ' và ghi vào lịch sử giá.' : 'Giá không thay đổi.');
} catch (RuntimeException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  flash_set('error', $e->getMessage());
} catch (PDOException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  error_log('cars/price: ' . $e->getMessage());
  flash_set('error', 'Không lưu được giá. Vui lòng thử lại.');
}
redirect('cars/view.php?id=' . $maxe);
