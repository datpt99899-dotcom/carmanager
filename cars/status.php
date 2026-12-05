<?php
// Đổi trạng thái xe thủ công trong phạm vi cho phép: NEW → READY (đưa lên bán) và READY → NEW (rút khỏi bán).
// Các trạng thái SPA / DEPOSITED / SOLD chỉ do phiếu spa / đặt cọc / bán xe tạo ra.
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/helpers.php";
require_perm('xe.trangthai');
require_post();

$id = (int)($_POST['maxe'] ?? 0);
$to = (string)($_POST['to'] ?? '');
$nv = get_current_employee_id($pdo);
try {
  if ($nv <= 0) throw new RuntimeException('Tài khoản chưa có hồ sơ nhân viên.');
  if (!in_array($to, ['READY', 'NEW'], true)) throw new RuntimeException('Chuyển trạng thái không hợp lệ.');
  $pdo->beginTransaction();
  $st = $pdo->prepare('SELECT trangthai, giaban_dukien FROM xe WHERE maxe = ? FOR UPDATE'); $st->execute([$id]); $car = $st->fetch();
  if (!$car) throw new RuntimeException('Không tìm thấy xe.');
  if ($to === 'READY') {
    if ($car['trangthai'] !== 'NEW') throw new RuntimeException('Chỉ xe ở trạng thái "Mới nhập" mới đưa lên bán trực tiếp được.');
    if ((float)$car['giaban_dukien'] <= 0) throw new RuntimeException('Cần nhập giá bán dự kiến trước khi đưa xe lên bán.');
    car_require_ready_docs($pdo, $id);   // FR-26 / TC-04: thiếu giấy tờ bắt buộc thì không lên bán được
    $o = $pdo->prepare("SELECT COUNT(*) FROM phieuspa WHERE maxe = ? AND trangthai IN ('OPEN','IN_PROGRESS')"); $o->execute([$id]);
    if ((int)$o->fetchColumn() > 0) throw new RuntimeException('Xe còn phiếu spa chưa hoàn tất.');
  } elseif ($car['trangthai'] !== 'READY') {
    throw new RuntimeException('Chỉ xe đang "Sẵn sàng bán" mới rút khỏi bán được.');
  }
  car_set_status($pdo, $id, $to, $nv, $to === 'READY' ? 'Đưa lên bán' : 'Rút khỏi bán');
  $pdo->commit();
  flash_set('success', $to === 'READY' ? 'Đã đưa xe lên bán.' : 'Đã rút xe khỏi danh sách bán.');
} catch (RuntimeException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  flash_set('error', $e->getMessage());
}
redirect('cars/view.php?id=' . $id);
