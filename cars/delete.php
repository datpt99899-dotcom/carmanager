<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/helpers.php";
require_perm('xe.xoa');
require_post(); // trước đây xóa bằng link GET: một đường dẫn là xóa được xe

$id = (int)($_POST['id'] ?? 0);
try {
  $pdo->beginTransaction();
  $st = $pdo->prepare('SELECT bienso, trangthai FROM xe WHERE maxe = ? FOR UPDATE'); $st->execute([$id]); $car = $st->fetch();
  if (!$car) throw new RuntimeException('Không tìm thấy xe.');
  $refs = [];
  foreach (['phieunhap' => 'phiếu nhập', 'phieuspa' => 'phiếu spa', 'phieuban' => 'phiếu cọc/bán', 'trangthaixe_log' => 'lịch sử trạng thái'] as $t => $label) {
    $c = $pdo->prepare("SELECT COUNT(*) FROM `$t` WHERE maxe = ?"); $c->execute([$id]);
    if ((int)$c->fetchColumn() > 0) $refs[] = $label;
  }
  if ($refs) throw new RuntimeException('Không thể xóa xe đã phát sinh ' . implode(', ', $refs) . '. Hãy giữ lại để bảo toàn lịch sử và báo cáo.');
  $pdo->prepare('DELETE FROM xe WHERE maxe = ?')->execute([$id]);
  audit_log($pdo, 'XOA_XE', 'xe', $id, ['bienso' => $car['bienso']]);
  $pdo->commit();
  flash_set('info', 'Đã xóa xe ' . $car['bienso'] . '.');
} catch (RuntimeException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  flash_set('error', $e->getMessage());
} catch (Throwable $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  error_log('cars/delete: ' . $e->getMessage());
  flash_set('error', 'Không xóa được xe. Vui lòng thử lại.');
}
redirect('cars/index.php');
