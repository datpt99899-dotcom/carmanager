<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/purchase.php';
require_once __DIR__ . '/../config/finance.php';
require_perm('cpb.xem');

$status = (string)($_GET['status'] ?? '');
$prePhieu = (int)($_GET['maphieuban'] ?? 0);
$labels = expense_status_labels();
$classes = expense_status_classes();
$types = expense_types();
$counts = $pdo->query("SELECT trangthai, COUNT(*) c FROM chiphi_ban GROUP BY trangthai")->fetchAll(PDO::FETCH_KEY_PAIR);
$totalAll = array_sum($counts);
$fromSql = "FROM chiphi_ban c JOIN phieuban p ON p.maphieuban = c.maphieuban JOIN xe x ON x.maxe = p.maxe
            JOIN nhanvien nv ON nv.manhanvien = c.manhanvien LEFT JOIN nhanvien xn ON xn.manhanvien = c.nguoixacnhan WHERE 1=1";
$params = [];
if (isset($labels[$status])) { $fromSql .= ' AND c.trangthai = ?'; $params[] = $status; }
$cntSt = $pdo->prepare("SELECT COUNT(*) $fromSql");
$cntSt->execute($params);
$pg = paginate_info((int)$cntSt->fetchColumn(), 25);

$st = $pdo->prepare("SELECT c.*, p.giaban_chot, x.bienso, x.hangxe, x.dongxe, nv.hoten AS nguoilap, xn.hoten AS nguoixn $fromSql ORDER BY c.machiphi DESC LIMIT " . (int)$pg['per'] . " OFFSET " . (int)$pg['offset']);
$st->execute($params);
$rows = $st->fetchAll();

$phieu = $pdo->query("SELECT p.maphieuban, p.trangthai_giaodich, x.bienso, x.hangxe, x.dongxe, k.hoten FROM phieuban p JOIN xe x ON x.maxe = p.maxe JOIN khachhang k ON k.makhachhang = p.makhachhang WHERE p.trangthai_giaodich IN ('DEPOSITED','SOLD') ORDER BY p.maphieuban DESC")->fetchAll();
$meNv = get_current_employee_id($pdo);
$maker = policy_value($pdo, 'MAKER_CHECKER', '1') === '1';
$title = 'Chi phí bán hàng';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div>
    <h1 class="page-title">Chi phí bán hàng <span class="help-tip" title="Các khoản chi hoa hồng, quảng cáo, vận chuyển sẽ được ghi sổ và trừ vào lợi nhuận sau khi Kế toán xác nhận.">?</span></h1>
    <p class="page-subtitle">Quản lý hoa hồng môi giới, chi phí quảng cáo và vận chuyển bàn giao xe.</p>
  </div>
  <?php if (can('cpb.tao')): ?>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalAddExpense"><i class="bi bi-plus-lg"></i>Đề xuất chi phí</button>
  <?php endif; ?>
</div>

<div class="toolbar-strip">
  <nav class="nav tdc-tabs">
    <a class="nav-link <?= $status === '' ? 'active' : '' ?>" href="<?= url('finance/expenses.php') ?>">Tất cả <span class="cnt"><?= (int)$totalAll ?></span></a>
    <?php foreach ($labels as $k => $v): ?>
      <a class="nav-link <?= $status === $k ? 'active' : '' ?>" href="<?= url('finance/expenses.php?status=' . urlencode($k)) ?>"><?= e($v) ?> <span class="cnt"><?= (int)($counts[$k] ?? 0) ?></span></a>
    <?php endforeach; ?>
  </nav>
</div>

<section class="panel">
  <div class="table-responsive">
    <table class="table align-middle">
      <thead><tr><th>Mã</th><th>Phiếu bán &amp; Xe</th><th>Hạng mục chi phí</th><th class="text-end">Số tiền</th><th>Người lập</th><th>Trạng thái</th><th class="text-end">Xử lý</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
        <tr>
          <td><span class="doc-code"><?= e(doc_code('CP', $r['machiphi'])) ?></span></td>
          <td class="small">
            <?= can('gd.xem') ? '<a class="doc-code" href="' . e(url('transactions/index.php?maphieuban=' . (int)$r['maphieuban'])) . '">' . e(doc_code('PB', $r['maphieuban'])) . '</a>' : '<span class="doc-code">' . e(doc_code('PB', $r['maphieuban'])) . '</span>' ?>
            <div class="text-muted mt-1"><?= e($r['hangxe'] . ' ' . $r['dongxe'] . ' · ' . $r['bienso']) ?></div>
          </td>
          <td><?= e($types[$r['loai']] ?? $r['loai']) ?><?php if ($r['ghichu']): ?><div class="small text-muted"><?= e($r['ghichu']) ?></div><?php endif; ?></td>
          <td class="text-end text-nowrap"><b><?= e(money($r['sotien'])) ?></b></td>
          <td class="small"><?= e($r['nguoilap']) ?><div class="text-muted"><?= e(date('d/m/Y', strtotime($r['ngaytao']))) ?></div></td>
          <td>
            <span class="status-badge <?= e($classes[$r['trangthai']]) ?>"><?= e($labels[$r['trangthai']]) ?></span>
            <?php if ($r['nguoixn']): ?><div class="small text-muted mt-1">Duyệt: <?= e($r['nguoixn']) ?></div><?php endif; ?>
            <?php if ($r['lydo']): ?><div class="small text-muted"><?= e($r['lydo']) ?></div><?php endif; ?>
          </td>
          <td class="text-end">
            <?php if ($r['trangthai'] === 'CHO_XAC_NHAN' && can('cpb.xacnhan')): $own = $maker && (int)$r['manhanvien'] === $meNv; ?>
              <?php if ($own): ?>
                <span class="small text-muted">Chờ kế toán / quản lý khác xác nhận</span>
              <?php else: ?>
                <form method="post" action="<?= url('finance/action.php') ?>" class="d-inline-flex gap-1 mb-1">
                  <?= csrf_field() ?><input type="hidden" name="back" value="expenses"><input type="hidden" name="action" value="confirm_expense"><input type="hidden" name="id" value="<?= (int)$r['machiphi'] ?>">
                  <select class="form-select form-select-sm" style="width:108px" name="hinhthuc"><option value="bank">CK</option><option value="cash">Tiền mặt</option></select>
                  <button class="btn btn-sm btn-success">Xác nhận</button>
                </form>
                <form method="post" action="<?= url('finance/action.php') ?>" class="d-inline-flex gap-1">
                  <?= csrf_field() ?><input type="hidden" name="back" value="expenses"><input type="hidden" name="action" value="reject_expense"><input type="hidden" name="id" value="<?= (int)$r['machiphi'] ?>">
                  <input class="form-control form-control-sm" style="width:140px" name="note" required minlength="5" maxlength="255" placeholder="Lý do từ chối">
                  <button class="btn btn-sm btn-outline-danger">Từ chối</button>
                </form>
              <?php endif; ?>
            <?php elseif ($r['trangthai'] === 'DA_XAC_NHAN'): ?>
              <a class="small text-muted" href="<?= url('finance/ledger.php') ?>">Xem sổ thu chi →</a>
            <?php else: ?>
              <span class="text-muted small">—</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-muted py-4">Chưa có khoản chi phí bán hàng nào.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= render_pagination($pg) ?>
</section>

<?php if (can('cpb.tao')): ?>
<div class="modal fade" id="modalAddExpense" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= url('finance/action.php') ?>" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="back" value="expenses">
      <input type="hidden" name="action" value="add_expense">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-receipt text-primary me-2"></i>Đề xuất chi phí bán hàng</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label">Phiếu bán liên quan *</label>
            <select class="form-select" name="maphieuban" required>
              <option value="">-- Chọn phiếu bán --</option>
              <?php foreach ($phieu as $p): ?><option value="<?= (int)$p['maphieuban'] ?>" <?= $prePhieu === (int)$p['maphieuban'] ? 'selected' : '' ?>><?= e(doc_code('PB', $p['maphieuban']) . ' · ' . $p['hangxe'] . ' ' . $p['dongxe'] . ' (' . $p['bienso'] . ') · KH: ' . $p['hoten']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6"><label class="form-label">Loại chi phí *</label><select class="form-select" name="loai" required><?php foreach ($types as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-6"><label class="form-label">Số tiền (đ) *</label><input class="form-control" name="sotien" data-money required placeholder="VD: 5.000.000"></div>
          <div class="col-12"><label class="form-label">Ghi chú chi tiết</label><input class="form-control" name="note" maxlength="255" placeholder="VD: Hoa hồng CTV giới thiệu khách"></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Đóng</button>
        <button class="btn btn-primary">Gửi chờ xác nhận</button>
      </div>
    </form>
  </div>
</div>
<?php if ($prePhieu > 0): ?>
<script>document.addEventListener('DOMContentLoaded',function(){var m=document.getElementById('modalAddExpense');if(m&&window.bootstrap)new bootstrap.Modal(m).show();});</script>
<?php endif; ?>
<?php endif; ?>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
