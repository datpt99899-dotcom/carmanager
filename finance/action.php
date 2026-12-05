<?php
// Mọi thao tác ghi của module Tài chính. Mỗi hành động có quyền riêng và chạy trong một transaction.
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/purchase.php';   // policy_value()
require_once __DIR__ . '/../config/finance.php';
require_post();

$action = (string)($_POST['action'] ?? '');
$PERM = ['add_expense' => 'cpb.tao', 'confirm_expense' => 'cpb.xacnhan', 'reject_expense' => 'cpb.xacnhan', 'collect' => 'congno.thu', 'pay' => 'congno.tra', 'reverse' => 'tc.dao'];
$BACK = ['debts' => 'finance/debts.php', 'expenses' => 'finance/expenses.php', 'ledger' => 'finance/ledger.php'];
$back = $BACK[(string)($_POST['back'] ?? '')] ?? 'finance/debts.php';
if (!isset($PERM[$action])) { flash_set('error', 'Thao tác không hợp lệ.'); redirect($back); }
require_perm($PERM[$action]);

$nv = get_current_employee_id($pdo);
$note = trim((string)($_POST['note'] ?? ''));
try {
  if ($nv <= 0) throw new RuntimeException('Tài khoản của bạn chưa có hồ sơ nhân viên.');
  $pdo->beginTransaction();
  $msg = 'Đã thực hiện.';
  switch ($action) {
    case 'add_expense': {
      $mp = (int)($_POST['maphieuban'] ?? 0); $loai = (string)($_POST['loai'] ?? ''); $amt = parse_money_input($_POST['sotien'] ?? '');
      if (!isset(expense_types()[$loai])) throw new RuntimeException('Loại chi phí không hợp lệ.');
      if ($amt === null || $amt <= 0 || $amt > 1e11) throw new RuntimeException('Số tiền chi phí phải lớn hơn 0.');
      if (mb_strlen($note) > 255) throw new RuntimeException('Ghi chú tối đa 255 ký tự.');
      $st = $pdo->prepare('SELECT trangthai_giaodich, giaban_chot FROM phieuban WHERE maphieuban = ? FOR UPDATE'); $st->execute([$mp]); $p = $st->fetch();
      if (!$p) throw new RuntimeException('Không tìm thấy phiếu bán.');
      if (!in_array($p['trangthai_giaodich'], ['DEPOSITED', 'SOLD'], true)) throw new RuntimeException('Chỉ ghi chi phí bán hàng cho phiếu đang cọc hoặc đã bán (phiếu đã hủy không có chi phí bán).');
      $tot = $pdo->prepare("SELECT COALESCE(SUM(sotien),0) FROM chiphi_ban WHERE maphieuban = ? AND trangthai IN ('CHO_XAC_NHAN','DA_XAC_NHAN')"); $tot->execute([$mp]);
      if ((float)$tot->fetchColumn() + $amt > (float)$p['giaban_chot'] + 0.004) throw new RuntimeException('Tổng chi phí bán hàng không được vượt giá bán của xe (' . money($p['giaban_chot']) . ').');
      $pdo->prepare('INSERT INTO chiphi_ban (maphieuban, loai, sotien, ghichu, manhanvien) VALUES (?,?,?,?,?)')->execute([$mp, $loai, $amt, $note !== '' ? $note : null, $nv]);
      audit_log($pdo, 'TAO_CHI_PHI_BAN', 'chiphi_ban', (int)$pdo->lastInsertId(), ['maphieuban' => $mp, 'loai' => $loai, 'sotien' => $amt]);
      $msg = 'Đã ghi chi phí bán hàng ' . money($amt) . '. Chi phí chỉ được tính vào lợi nhuận sau khi kế toán xác nhận.'; break;
    }
    case 'confirm_expense': case 'reject_expense': {
      $id = (int)($_POST['id'] ?? 0);
      $st = $pdo->prepare('SELECT * FROM chiphi_ban WHERE machiphi = ? FOR UPDATE'); $st->execute([$id]); $c = $st->fetch(PDO::FETCH_ASSOC);
      if (!$c) throw new RuntimeException('Không tìm thấy khoản chi phí.');
      if ($c['trangthai'] !== 'CHO_XAC_NHAN') throw new RuntimeException('Khoản chi phí này không còn ở trạng thái chờ xác nhận.');
      if (policy_value($pdo, 'MAKER_CHECKER', '1') === '1' && (int)$c['manhanvien'] === $nv) throw new RuntimeException('Người lập khoản chi phí không được tự xác nhận/từ chối khoản của mình (chính sách tách nhiệm vụ).');
      if ($action === 'reject_expense') {
        if (mb_strlen($note) < 5 || mb_strlen($note) > 255) throw new RuntimeException('Vui lòng nhập lý do từ chối (5–255 ký tự).');
        $pdo->prepare("UPDATE chiphi_ban SET trangthai = 'TU_CHOI', nguoixacnhan = ?, ngayxacnhan = NOW(), lydo = ? WHERE machiphi = ?")->execute([$nv, $note, $id]);
        audit_log($pdo, 'TU_CHOI_CHI_PHI_BAN', 'chiphi_ban', $id, ['lydo' => $note]);
        $msg = 'Đã từ chối khoản chi phí.'; break;
      }
      $method = (string)($_POST['hinhthuc'] ?? ''); if (!in_array($method, ['cash', 'bank'], true)) throw new RuntimeException('Hình thức chi tiền không hợp lệ.');
      $pdo->prepare("UPDATE chiphi_ban SET trangthai = 'DA_XAC_NHAN', nguoixacnhan = ?, ngayxacnhan = NOW(), hinhthuc = ? WHERE machiphi = ?")->execute([$nv, $method, $id]);
      ledger_add($pdo, 'CHI', 'CHI_PHI_BAN', (float)$c['sotien'], 'Chi phí bán hàng: ' . (expense_types()[$c['loai']] ?? $c['loai']), $method, $nv, ['maphieuban' => $c['maphieuban'], 'machiphiban' => $id]);
      audit_log($pdo, 'XAC_NHAN_CHI_PHI_BAN', 'chiphi_ban', $id, ['sotien' => (float)$c['sotien'], 'hinhthuc' => $method]);
      $msg = 'Đã xác nhận và ghi chi ' . money($c['sotien']) . '.'; break;
    }
    case 'collect': case 'pay': {
      $id = (int)($_POST['macongno'] ?? 0);
      $c = $pdo->prepare('SELECT loai FROM congno WHERE macongno = ?'); $c->execute([$id]); $loai = $c->fetchColumn();
      if (!$loai) throw new RuntimeException('Không tìm thấy khoản công nợ.');
      if (($action === 'collect') !== ($loai === 'PHAI_THU')) throw new RuntimeException('Thao tác không phù hợp với loại công nợ này.');
      $amt = parse_money_input($_POST['sotien'] ?? '');
      if ($amt === null) throw new RuntimeException('Số tiền không hợp lệ.');
      debt_pay($pdo, $id, $amt, (string)($_POST['hinhthuc'] ?? ''), $nv);
      $msg = ($action === 'collect' ? 'Đã ghi nhận thu ' : 'Đã ghi nhận trả ') . money($amt) . '.'; break;
    }
    case 'reverse': {
      ledger_reverse($pdo, (int)($_POST['magiaodich'] ?? 0), $note, $nv);
      $msg = 'Đã đảo bút toán (dòng gốc được giữ nguyên, thêm một dòng đối ứng).'; break;
    }
  }
  $pdo->commit();
  flash_set('success', $msg);
} catch (RuntimeException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  flash_set('error', $e->getMessage());
} catch (PDOException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  if ($e->getCode() === '23000') flash_set('error', 'Dữ liệu xung đột với một thao tác khác vừa thực hiện (ví dụ dòng này vừa được đảo). Vui lòng tải lại trang.');
  else { error_log('finance/action: ' . $e->getMessage()); flash_set('error', 'Không thực hiện được thao tác. Vui lòng thử lại.'); }
}
redirect($back);
