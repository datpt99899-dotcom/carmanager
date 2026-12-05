<?php
// Hủy phiếu cọc (trước đây hệ thống KHÔNG có cách nào hủy: khách đổi ý thì xe kẹt ở "Đã cọc" mãi).
//  - REFUND : hoàn lại tiền cọc cho khách → ghi CHI "Hoàn cọc"
//  - FORFEIT: showroom giữ cọc (khách bỏ) → không có dòng tiền mới; ghi rõ trên phiếu và nhật ký
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/helpers.php";
require_perm('gd.huy');
require_post();

$back = 'transactions/index.php';
$manhanvien = get_current_employee_id($pdo);
$maphieuban = (int)($_POST['maphieuban'] ?? 0);
$xuly = (string)($_POST['xuly_coc'] ?? '');
$lydo = trim((string)($_POST['lydohuy'] ?? ''));

try {
  if ($manhanvien <= 0) throw new RuntimeException('Tài khoản của bạn chưa có hồ sơ nhân viên.');
  if (!in_array($xuly, ['REFUND', 'FORFEIT'], true)) throw new RuntimeException('Vui lòng chọn cách xử lý tiền cọc (hoàn cọc hoặc tịch thu).');
  if (mb_strlen($lydo) < 5 || mb_strlen($lydo) > 255) throw new RuntimeException('Phải nhập lý do hủy (5–255 ký tự).');

  $pdo->beginTransaction();
  $st = $pdo->prepare('SELECT * FROM phieuban WHERE maphieuban = ? FOR UPDATE'); $st->execute([$maphieuban]); $p = $st->fetch();
  if (!$p || $p['trangthai_giaodich'] !== 'DEPOSITED') throw new RuntimeException('Chỉ hủy được phiếu đang ở trạng thái "Đã cọc".');

  $pdo->prepare("UPDATE phieuban SET trangthai_giaodich='CANCEL', ngayhuy=NOW(), lydohuy=?, xuly_coc=?, nguoihuy=? WHERE maphieuban=?")
      ->execute([$lydo, $xuly, $manhanvien, $maphieuban]);
  car_set_status($pdo, (int)$p['maxe'], 'READY', $manhanvien, 'Hủy cọc: ' . $lydo);
  if ($xuly === 'REFUND') {
    ledger_add($pdo, 'CHI', 'HOAN_COC', (float)$p['tiencoc_ban'], 'Hoàn tiền cọc cho khách', $p['hinhthuc_coc'], $manhanvien, ['maphieuban' => $maphieuban]);
  }
  audit_log($pdo, 'HUY_COC', 'phieuban', $maphieuban, ['maxe' => (int)$p['maxe'], 'tiencoc' => (float)$p['tiencoc_ban'], 'xuly' => $xuly, 'lydo' => $lydo]);
  $pdo->commit();
  flash_set('success', $xuly === 'REFUND' ? 'Đã hủy cọc và ghi nhận hoàn ' . money($p['tiencoc_ban']) . ' cho khách. Xe đã trở lại "Sẵn sàng bán".' : 'Đã hủy cọc, showroom giữ lại ' . money($p['tiencoc_ban']) . '. Xe đã trở lại "Sẵn sàng bán".');
} catch (RuntimeException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  flash_set('error', $e->getMessage());
} catch (PDOException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  error_log('cancel_deposit: ' . $e->getMessage());
  flash_set('error', 'Không hủy được phiếu. Vui lòng thử lại.');
}
redirect($back);
