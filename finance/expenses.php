<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/purchase.php';
require_once __DIR__ . '/../config/finance.php';
require_perm('cpb.xem');

$status = (string)($_GET['status'] ?? '');
$labels = expense_status_labels(); $classes = expense_status_classes(); $types = expense_types();
$sql = "SELECT c.*, p.giaban_chot, x.bienso, x.hangxe, x.dongxe, nv.hoten AS nguoilap, xn.hoten AS nguoixn
        FROM chiphi_ban c JOIN phieuban p ON p.maphieuban = c.maphieuban JOIN xe x ON x.maxe = p.maxe
        JOIN nhanvien nv ON nv.manhanvien = c.manhanvien LEFT JOIN nhanvien xn ON xn.manhanvien = c.nguoixacnhan WHERE 1=1";
$params = []; if (isset($labels[$status])) { $sql .= ' AND c.trangthai = ?'; $params[] = $status; }
$st = $pdo->prepare($sql . ' ORDER BY c.machiphi DESC LIMIT 300'); $st->execute($params); $rows = $st->fetchAll();
$phieu = $pdo->query("SELECT p.maphieuban, p.trangthai_giaodich, x.bienso, x.hangxe, x.dongxe, k.hoten FROM phieuban p JOIN xe x ON x.maxe = p.maxe JOIN khachhang k ON k.makhachhang = p.makhachhang WHERE p.trangthai_giaodich IN ('DEPOSITED','SOLD') ORDER BY p.maphieuban DESC")->fetchAll();
$meNv = get_current_employee_id($pdo); $maker = policy_value($pdo, 'MAKER_CHECKER', '1') === '1';
$title = 'Chi phí bán hàng';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head"><div><h1 class="page-title">Chi phí bán hàng</h1>
  <p class="page-subtitle">Hoa hồng, quảng cáo, giao xe… Khoản chi chỉ được ghi sổ và trừ vào lợi nhuận sau khi <b>kế toán xác nhận</b><?= $maker ? ' (người xác nhận phải khác người lập)' : '' ?>.</p></div></div>
<?php if (can('cpb.tao')): ?>
<div class="card form-card mb-4"><h5 class="mb-3">Ghi chi phí bán hàng</h5>
  <form method="post" action="<?= url('finance/action.php') ?>" class="row g-3"><?= csrf_field() ?><input type="hidden" name="back" value="expenses"><input type="hidden" name="action" value="add_expense">
    <div class="col-lg-4"><label class="form-label">Phiếu bán</label><select class="form-select" name="maphieuban" required><option value="">Chọn phiếu…</option>
      <?php foreach ($phieu as $p): ?><option value="<?= (int)$p['maphieuban'] ?>">#<?= (int)$p['maphieuban'] ?> – <?= e($p['hangxe'] . ' ' . $p['dongxe'] . ' (' . $p['bienso'] . ') – ' . $p['hoten'] . ($p['trangthai_giaodich'] === 'DEPOSITED' ? ' [đã cọc]' : ' [đã bán]')) ?></option><?php endforeach; ?></select></div>
    <div class="col-lg-3"><label class="form-label">Loại chi phí</label><select class="form-select" name="loai" required><?php foreach ($types as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div class="col-lg-2"><label class="form-label">Số tiền (đ)</label><input class="form-control" type="number" min="1" step="1" name="sotien" required></div>
    <div class="col-lg-3"><label class="form-label">Ghi chú</label><input class="form-control" name="note" maxlength="255" placeholder="VD: Hoa hồng môi giới"></div>
    <div class="col-12"><button class="btn btn-primary">Ghi chi phí (chờ xác nhận)</button></div></form></div>
<?php endif; ?>
<form class="row g-3 filter-bar" method="get"><div class="col-lg-3"><label class="form-label">Trạng thái</label><select class="form-select" name="status"><option value="">Tất cả</option><?php foreach ($labels as $k => $v): ?><option value="<?= e($k) ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div><div class="col-lg-2 d-grid align-self-end"><button class="btn btn-outline-secondary">Lọc</button></div></form>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>#</th><th>Phiếu / xe</th><th>Loại</th><th class="text-end">Số tiền</th><th>Người lập</th><th>Trạng thái</th><th>Thao tác</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
  <td>#<?= (int)$r['machiphi'] ?></td><td class="small"><?php echo can('gd.xem') ? '<a href="' . e(url('transactions/index.php?maphieuban=' . (int)$r['maphieuban'])) . '">Phiếu #' . (int)$r['maphieuban'] . '</a>' : 'Phiếu #' . (int)$r['maphieuban']; ?><div class="text-muted"><?= e($r['hangxe'] . ' ' . $r['dongxe'] . ' ' . $r['bienso']) ?></div></td>
  <td><?= e($types[$r['loai']] ?? $r['loai']) ?><?php if ($r['ghichu']): ?><div class="small text-muted"><?= e($r['ghichu']) ?></div><?php endif; ?></td>
  <td class="text-end"><b><?= e(money($r['sotien'])) ?></b></td><td class="small"><?= e($r['nguoilap']) ?><div class="text-muted"><?= e(date('d/m/Y', strtotime($r['ngaytao']))) ?></div></td>
  <td><span class="status-badge <?= e($classes[$r['trangthai']]) ?>"><?= e($labels[$r['trangthai']]) ?></span><?php if ($r['nguoixn']): ?><div class="small text-muted"><?= e($r['nguoixn']) ?></div><?php endif; ?><?php if ($r['lydo']): ?><div class="small text-muted"><?= e($r['lydo']) ?></div><?php endif; ?></td>
  <td>
  <?php if ($r['trangthai'] === 'CHO_XAC_NHAN' && can('cpb.xacnhan')): $own = $maker && (int)$r['manhanvien'] === $meNv; ?>
    <?php if ($own): ?><span class="small text-muted">Bạn là người lập – cần người khác xác nhận</span><?php else: ?>
    <form method="post" action="<?= url('finance/action.php') ?>" class="d-flex gap-1 mb-1"><?= csrf_field() ?><input type="hidden" name="back" value="expenses"><input type="hidden" name="action" value="confirm_expense"><input type="hidden" name="id" value="<?= (int)$r['machiphi'] ?>">
      <select class="form-select form-select-sm" style="width:105px" name="hinhthuc"><option value="bank">CK</option><option value="cash">Tiền mặt</option></select><button class="btn btn-sm btn-success">Xác nhận</button></form>
    <form method="post" action="<?= url('finance/action.php') ?>" class="d-flex gap-1"><?= csrf_field() ?><input type="hidden" name="back" value="expenses"><input type="hidden" name="action" value="reject_expense"><input type="hidden" name="id" value="<?= (int)$r['machiphi'] ?>">
      <input class="form-control form-control-sm" name="note" required minlength="5" maxlength="255" placeholder="Lý do từ chối"><button class="btn btn-sm btn-outline-danger">Từ chối</button></form><?php endif; ?>
  <?php elseif ($r['trangthai'] === 'DA_XAC_NHAN'): ?><span class="small text-muted">Đảo bút toán ở <a href="<?= url('finance/ledger.php') ?>">Sổ giao dịch</a></span><?php endif; ?>
  </td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="7" class="text-center text-muted py-4">Chưa có chi phí bán hàng.</td></tr><?php endif; ?>
</tbody></table></div>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
