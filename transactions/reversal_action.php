<?php
// UC-07: đề xuất / duyệt / từ chối đảo đơn bán đã hoàn tất.
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/reversal.php';
require_post();

$action = (string)($_POST['action'] ?? '');
$nv = get_current_employee_id($pdo);
try {
  if (!in_array($action, ['request', 'approve', 'reject'], true)) throw new RuntimeException('Thao tác không hợp lệ.');
  require_perm($action === 'request' ? 'dao.dexuat' : 'dao.duyet');
  if ($nv <= 0) throw new RuntimeException('Tài khoản của bạn chưa có hồ sơ nhân viên.');
  $pdo->beginTransaction();
  if ($action === 'request') {
    reversal_request($pdo, (int)($_POST['maphieuban'] ?? 0), (string)($_POST['lydo'] ?? ''), $nv);
    flash_set('success', 'Đã gửi đề xuất đảo đơn. Chủ showroom (người khác người đề xuất) sẽ duyệt.');
  } else {
    $res = reversal_decide($pdo, (int)($_POST['madao'] ?? 0), $action === 'approve', (string)($_POST['ghichu_duyet'] ?? ''), $nv);
    flash_set('success', $action === 'approve'
      ? 'Đã duyệt đảo đơn: xe trở về "Mới nhập" (phải xác minh lại giấy tờ trước khi bán lại)' . ($res['sotien_hoan'] > 0 ? ', đã ghi hoàn tiền ' . money($res['sotien_hoan']) . ($res['hoan_ngan_hang'] > 0 ? ' (khách ' . money($res['hoan_khach']) . ', ngân hàng ' . money($res['hoan_ngan_hang']) . ')' : '') . '.' : '.')
      : 'Đã từ chối đề xuất đảo đơn; đơn giữ nguyên "Đã bán".');
  }
  $pdo->commit();
} catch (RuntimeException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  flash_set('error', $e->getMessage());
} catch (PDOException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  if ($e->getCode() === '23000') flash_set('error', 'Đơn này đã có yêu cầu đảo đang chờ duyệt.');
  else { error_log('reversal_action: ' . $e->getMessage()); flash_set('error', 'Không xử lý được. Vui lòng thử lại.'); }
}
redirect('transactions/reversals.php');
