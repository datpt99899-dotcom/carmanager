<?php
// Điểm tiếp nhận POST cho quy trình thu mua; logic nghiệp vụ nằm trong config/purchase.php.
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/purchase.php';
require_post();

$id = (int)($_POST['id'] ?? 0);
$action = (string)($_POST['action'] ?? '');
$nv = get_current_employee_id($pdo);
$role = $_SESSION['user']['role'] ?? '';
$perms = purchase_action_permissions();
if (!isset($perms[$action])) {
  flash_set('error', 'Thao tác không hợp lệ.');
  redirect('purchases/index.php');
}
require_perm($perms[$action]);

$redirectTo = 'purchases/view.php?id=' . $id;
try {
  if ($nv <= 0) throw new RuntimeException('Tài khoản của bạn chưa có hồ sơ nhân viên.');
  $pdo->beginTransaction();
  $res = purchase_dispatch_action($pdo, $id, $action, $_POST, $nv, $role);
  $redirectTo = $res['redirect'];
  $pdo->commit();
  flash_set('success', $res['message']);
} catch (RuntimeException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  flash_set('error', $e->getMessage());
} catch (PDOException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  if ($e->getCode() === '23000') flash_set('error', 'Dữ liệu xung đột với một thao tác khác vừa thực hiện. Vui lòng tải lại trang.');
  else { error_log('purchases/action: ' . $e->getMessage()); flash_set('error', 'Không thực hiện được thao tác. Vui lòng thử lại.'); }
}
redirect($redirectTo);
