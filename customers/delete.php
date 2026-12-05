<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/helpers.php";
require_perm('kh.xoa');
require_post(); // trước đây xóa bằng link GET

$id = (int)($_POST['id'] ?? 0);
try {
  $pdo->beginTransaction();
  $st = $pdo->prepare('SELECT hoten FROM khachhang WHERE makhachhang = ? FOR UPDATE'); $st->execute([$id]); $k = $st->fetch();
  if (!$k) throw new RuntimeException('Không tìm thấy khách hàng.');
  $c = $pdo->prepare('SELECT COUNT(*) FROM phieuban WHERE makhachhang = ?'); $c->execute([$id]);
  if ((int)$c->fetchColumn() > 0) throw new RuntimeException('Không thể xóa khách hàng đã có phiếu cọc/bán. Dữ liệu giao dịch cần được giữ lại.');
  $pdo->prepare('DELETE FROM khachhang WHERE makhachhang = ?')->execute([$id]);
  audit_log($pdo, 'XOA_KHACH_HANG', 'khachhang', $id, ['hoten' => $k['hoten']]);
  $pdo->commit();
  flash_set('info', 'Đã xóa khách hàng ' . $k['hoten'] . '.');
} catch (RuntimeException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  flash_set('error', $e->getMessage());
} catch (Throwable $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  error_log('customers/delete: ' . $e->getMessage());
  flash_set('error', 'Không xóa được khách hàng. Vui lòng thử lại.');
}
redirect('customers/index.php');
