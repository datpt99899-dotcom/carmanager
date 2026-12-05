<?php
// Duyệt dự toán spa vượt hạn mức: trình duyệt (người lập/kỹ thuật) → duyệt hoặc từ chối (quản lý, khác người lập/người trình).
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/purchase.php';
require_post();

$id = (int)($_POST['maphieuspa'] ?? 0);
$action = (string)($_POST['action'] ?? '');
$note = trim((string)($_POST['ghichu_duyet'] ?? ''));
$nv = get_current_employee_id($pdo);
try {
  if (!in_array($action, ['submit', 'approve', 'reject'], true)) throw new RuntimeException('Thao tác không hợp lệ.');
  require_perm($action === 'submit' ? 'spa.sua' : 'spa.duyet');
  if ($nv <= 0) throw new RuntimeException('Tài khoản của bạn chưa có hồ sơ nhân viên.');
  $pdo->beginTransaction();
  $st = $pdo->prepare('SELECT * FROM phieuspa WHERE maphieuspa = ? FOR UPDATE'); $st->execute([$id]); $spa = $st->fetch();
  if (!$spa) throw new RuntimeException('Không tìm thấy phiếu spa.');
  if (!in_array($spa['trangthai'], ['OPEN', 'IN_PROGRESS'], true)) throw new RuntimeException('Phiếu đã hoàn tất hoặc đã hủy nên không còn trình/duyệt được.');
  $amount = spa_amount($pdo, $id);

  if ($action === 'submit') {
    if ($amount <= spa_limit($pdo) + 0.004) throw new RuntimeException('Dự toán ' . money($amount) . ' nằm trong hạn mức tự duyệt (' . money(spa_limit($pdo)) . '), không cần trình duyệt.');
    if ($spa['duyet_trangthai'] === 'CHO_DUYET') throw new RuntimeException('Phiếu này đang chờ duyệt.');
    $pdo->prepare("UPDATE phieuspa SET duyet_trangthai='CHO_DUYET', tongchiphi_trinh=?, nguoi_trinh=?, nguoi_duyet=NULL, ngay_duyet=NULL, ghichu_duyet=NULL WHERE maphieuspa=?")->execute([$amount, $nv, $id]);
    audit_log($pdo, 'TRINH_DUYET_SPA', 'phieuspa', $id, ['so_tien' => $amount]);
    flash_set('success', 'Đã trình duyệt dự toán ' . money($amount) . '.');
  } else {
    if ($spa['duyet_trangthai'] !== 'CHO_DUYET') throw new RuntimeException('Phiếu này không ở trạng thái chờ duyệt.');
    if ((int)policy_value($pdo, 'MAKER_CHECKER', 1) === 1 && in_array($nv, [(int)$spa['nguoi_lap'], (int)$spa['nguoi_trinh']], true)) throw new RuntimeException('Người duyệt phải khác người lập và người trình duyệt (tách nhiệm vụ).');
    if ($action === 'approve') {
      if (abs($amount - (float)$spa['tongchiphi_trinh']) > 0.004) throw new RuntimeException('Dự toán đã thay đổi sau khi trình (' . money($spa['tongchiphi_trinh']) . ' → ' . money($amount) . '): cần trình duyệt lại.');
      $pdo->prepare("UPDATE phieuspa SET duyet_trangthai='DA_DUYET', tongchiphi_duyet=?, nguoi_duyet=?, ngay_duyet=NOW(), ghichu_duyet=? WHERE maphieuspa=?")->execute([$amount, $nv, $note ?: null, $id]);
      audit_log($pdo, 'DUYET_SPA', 'phieuspa', $id, ['so_tien' => $amount]);
      flash_set('success', 'Đã duyệt dự toán ' . money($amount) . '. Phiếu được phép chuyển sang "Đang thực hiện".');
    } else {
      if (mb_strlen($note) < 5) throw new RuntimeException('Phải nhập lý do từ chối (ít nhất 5 ký tự).');
      $pdo->prepare("UPDATE phieuspa SET duyet_trangthai='TU_CHOI', nguoi_duyet=?, ngay_duyet=NOW(), ghichu_duyet=? WHERE maphieuspa=?")->execute([$nv, mb_substr($note, 0, 255), $id]);
      audit_log($pdo, 'TU_CHOI_SPA', 'phieuspa', $id, ['so_tien' => $amount, 'lydo' => $note]);
      flash_set('success', 'Đã từ chối dự toán.');
    }
  }
  $pdo->commit();
} catch (RuntimeException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  flash_set('error', $e->getMessage());
} catch (PDOException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  error_log('spa/approval: ' . $e->getMessage());
  flash_set('error', 'Không xử lý được. Vui lòng thử lại.');
}
redirect('spa/form.php?id=' . $id);
