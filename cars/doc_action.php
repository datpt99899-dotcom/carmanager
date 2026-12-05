<?php
// Giấy tờ xe: lưu / xác minh / đánh dấu không hợp lệ / xóa. Số giấy tờ được CHE BỚT trước khi lưu (chỉ giữ 4 ký tự cuối).
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/purchase.php';
require_post();

$maxe = (int)($_POST['maxe'] ?? 0);
$action = (string)($_POST['action'] ?? '');
$loai = (string)($_POST['loai'] ?? '');
$nv = get_current_employee_id($pdo);
$back = 'cars/documents.php?id=' . $maxe;
$validDate = fn(string $d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int)substr($d, 5, 2), (int)substr($d, 8, 2), (int)substr($d, 0, 4));

try {
  if (!in_array($action, ['save', 'verify', 'invalid', 'delete'], true)) throw new RuntimeException('Thao tác không hợp lệ.');
  require_perm($action === 'verify' || $action === 'invalid' ? 'giayto.xacminh' : 'giayto.sua');
  if ($nv <= 0) throw new RuntimeException('Tài khoản của bạn chưa có hồ sơ nhân viên.');
  if (!isset(giayto_loai()[$loai])) throw new RuntimeException('Loại giấy tờ không hợp lệ.');
  $pdo->beginTransaction();
  $x = $pdo->prepare('SELECT trangthai, bienso FROM xe WHERE maxe = ? FOR UPDATE'); $x->execute([$maxe]); $car = $x->fetch();
  if (!$car) throw new RuntimeException('Không tìm thấy xe.');
  if ($car['trangthai'] === 'SOLD') throw new RuntimeException('Xe đã bán: hồ sơ giấy tờ bị khóa.');
  $d = $pdo->prepare('SELECT * FROM giayto_xe WHERE maxe = ? AND loai = ? FOR UPDATE'); $d->execute([$maxe, $loai]); $doc = $d->fetch();

  if ($action === 'save') {
    $so = trim((string)($_POST['so_tham_chieu'] ?? ''));
    $cap = trim((string)($_POST['ngaycap'] ?? '')); $het = trim((string)($_POST['ngayhethan'] ?? '')); $gc = trim((string)($_POST['ghichu'] ?? ''));
    if ($cap !== '' && !$validDate($cap)) throw new RuntimeException('Ngày cấp không hợp lệ.');
    if ($het !== '' && !$validDate($het)) throw new RuntimeException('Ngày hết hạn không hợp lệ.');
    if ($cap !== '' && $het !== '' && $het < $cap) throw new RuntimeException('Ngày hết hạn không được trước ngày cấp.');
    if (mb_strlen($so) > 60 || mb_strlen($gc) > 255) throw new RuntimeException('Số giấy tờ hoặc ghi chú quá dài.');
    $masked = $so !== '' ? giayto_mask($so) : ($doc['so_tham_chieu'] ?? '');
    if ($doc) {
      $changed = ($masked !== (string)$doc['so_tham_chieu']) || ($cap ?: null) !== $doc['ngaycap'] || ($het ?: null) !== $doc['ngayhethan'];
      // Sửa nội dung giấy tờ thì phải xác minh lại; chỉ đổi ghi chú thì giữ nguyên kết quả xác minh.
      $pdo->prepare("UPDATE giayto_xe SET so_tham_chieu=?, ngaycap=?, ngayhethan=?, ghichu=?, nguoitao=?" . ($changed ? ", trangthai_xacminh='CHUA_KIEM_TRA', nguoixacminh=NULL, ngayxacminh=NULL" : '') . " WHERE magiayto=?")
          ->execute([$masked ?: null, $cap ?: null, $het ?: null, $gc ?: null, $nv, $doc['magiayto']]);
    } else {
      $pdo->prepare('INSERT INTO giayto_xe (maxe, loai, so_tham_chieu, ngaycap, ngayhethan, ghichu, nguoitao) VALUES (?,?,?,?,?,?,?)')
          ->execute([$maxe, $loai, $masked ?: null, $cap ?: null, $het ?: null, $gc ?: null, $nv]);
    }
    audit_log($pdo, 'LUU_GIAY_TO_XE', 'xe', $maxe, ['loai' => $loai, 'so_tham_chieu' => $masked, 'ngayhethan' => $het ?: null]);
    flash_set('success', 'Đã lưu ' . mb_strtolower(giayto_loai()[$loai]) . ($doc ? '.' : ' (chưa xác minh).'));
  } else {
    if (!$doc) throw new RuntimeException('Chưa có giấy tờ này để thao tác.');
    if ($action === 'delete') {
      $pdo->prepare('DELETE FROM giayto_xe WHERE magiayto = ?')->execute([$doc['magiayto']]);
      audit_log($pdo, 'XOA_GIAY_TO_XE', 'xe', $maxe, ['loai' => $loai]);
      flash_set('success', 'Đã xóa giấy tờ khỏi hồ sơ xe.');
    } else {
      if ((int)policy_value($pdo, 'MAKER_CHECKER', 1) === 1 && (int)$doc['nguoitao'] === $nv) throw new RuntimeException('Người xác minh phải khác người nhập giấy tờ (tách nhiệm vụ).');
      $to = $action === 'verify' ? 'DA_KIEM_TRA' : 'KHONG_HOP_LE';
      $pdo->prepare('UPDATE giayto_xe SET trangthai_xacminh=?, nguoixacminh=?, ngayxacminh=NOW() WHERE magiayto=?')->execute([$to, $nv, $doc['magiayto']]);
      audit_log($pdo, 'XAC_MINH_GIAY_TO_XE', 'xe', $maxe, ['loai' => $loai, 'ket_qua' => $to]);
      flash_set('success', $to === 'DA_KIEM_TRA' ? 'Đã xác minh giấy tờ.' : 'Đã đánh dấu giấy tờ không hợp lệ.');
    }
  }
  $pdo->commit();
} catch (RuntimeException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  flash_set('error', $e->getMessage());
} catch (PDOException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  error_log('cars/doc_action: ' . $e->getMessage());
  flash_set('error', 'Không lưu được giấy tờ. Vui lòng thử lại.');
}
redirect($back);
