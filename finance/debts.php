<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/finance.php';
require_perm('congno.xem');

$all = isset($_GET['all']);
$rows = $pdo->query("SELECT c.*, (c.sotien_goc - c.da_thanh_toan) AS con_lai, x.bienso, x.hangxe, x.dongxe
                     FROM congno c
                     LEFT JOIN phieuban p ON p.maphieuban = c.maphieuban
                     LEFT JOIN phieunhap n ON n.maphieunhap = c.maphieunhap
                     LEFT JOIN phieuspa sp ON sp.maphieuspa = c.maphieuspa
                     LEFT JOIN xe x ON x.maxe = COALESCE(p.maxe, n.maxe, sp.maxe)
                     ORDER BY (c.trangthai IN ('DA_THANH_TOAN','DA_HUY')), c.han_thanhtoan, c.macongno")->fetchAll();
$today = date('Y-m-d');
$sum = ['PHAI_THU' => 0.0, 'PHAI_TRA' => 0.0];
$over = ['PHAI_THU' => 0, 'PHAI_TRA' => 0];
foreach ($rows as $r) {
    if (!in_array($r['trangthai'], ['DA_THANH_TOAN', 'DA_HUY'], true)) {
        $sum[$r['loai']] += (float)$r['con_lai'];
        if ($r['han_thanhtoan'] < $today) $over[$r['loai']]++;
    }
}
$labels = debt_status_labels();
$classes = debt_status_classes();
$title = 'Công nợ';
require_once __DIR__ . '/../partials/header.php';

function debt_voucher_html(array $r): string {
    if ((int)($r['maphieuban'] ?? 0) > 0) {
        $code = doc_code('PB', $r['maphieuban']);
        return can('gd.xem') ? '<a class="doc-code" href="' . e(url('transactions/index.php?maphieuban=' . (int)$r['maphieuban'])) . '">' . e($code) . '</a>' : '<span class="doc-code">' . e($code) . '</span>';
    }
    if ((int)($r['maphieuspa'] ?? 0) > 0) {
        $code = doc_code('SPA', $r['maphieuspa']);
        return can('spa.xem') ? '<a class="doc-code" href="' . e(url('spa/form.php?id=' . (int)$r['maphieuspa'])) . '">' . e($code) . '</a>' : '<span class="doc-code">' . e($code) . '</span>';
    }
    if ((int)($r['maphieunhap'] ?? 0) > 0) {
        $code = doc_code('PN', $r['maphieunhap']);
        return can('mua.xem') ? '<a class="doc-code" href="' . e(url('purchases/view.php?id=' . (int)$r['maphieunhap'])) . '">' . e($code) . '</a>' : '<span class="doc-code">' . e($code) . '</span>';
    }
    return '<span class="text-muted small">' . e($r['ghichu'] ?: 'Công nợ phát sinh') . '</span>';
}

function debt_table(array $rows, string $loai, bool $all, string $today, bool $canAct): void {
    global $labels, $classes;
    $thu = $loai === 'PHAI_THU';
    echo '<div class="table-responsive"><table class="table align-middle"><thead><tr><th>' . ($thu ? 'Ngân hàng giải ngân' : 'Chủ xe / Gara') . '</th><th>Chứng từ &amp; Xe</th><th class="text-end">Số tiền gốc</th><th class="text-end">Đã ' . ($thu ? 'thu' : 'trả') . '</th><th class="text-end">Còn lại</th><th>Hạn thanh toán</th><th>Trạng thái</th><th class="text-end">' . ($canAct ? 'Thao tác' : '') . '</th></tr></thead><tbody>';
    $n = 0;
    foreach ($rows as $r) {
        if ($r['loai'] !== $loai || (!$all && in_array($r['trangthai'], ['DA_THANH_TOAN', 'DA_HUY'], true))) continue;
        $n++;
        $qua = !in_array($r['trangthai'], ['DA_THANH_TOAN', 'DA_HUY'], true) && $r['han_thanhtoan'] < $today;
        $carInfo = trim(($r['hangxe'] ?? '') . ' ' . ($r['dongxe'] ?? '') . (!empty($r['bienso']) ? ' · ' . $r['bienso'] : ''));
        echo '<tr><td><b>' . e($r['ten_doituong']) . '</b></td>';
        echo '<td>' . debt_voucher_html($r) . ($carInfo !== '' ? '<div class="small text-muted mt-1">' . e($carInfo) . '</div>' : '') . '</td>';
        echo '<td class="text-end">' . e(money($r['sotien_goc'])) . '</td><td class="text-end text-muted">' . e(money($r['da_thanh_toan'])) . '</td><td class="text-end"><b class="text-primary">' . e(money($r['con_lai'])) . '</b></td>';
        echo '<td class="text-nowrap ' . ($qua ? 'text-danger fw-bold' : '') . '">' . e(date('d/m/Y', strtotime($r['han_thanhtoan']))) . ($qua ? '<div class="small"><i class="bi bi-exclamation-triangle-fill"></i> Quá hạn</div>' : '') . '</td>';
        echo '<td><span class="status-badge ' . e($classes[$r['trangthai']]) . '">' . e($labels[$r['trangthai']]) . '</span></td><td class="text-end text-nowrap">';
        if ($canAct && !in_array($r['trangthai'], ['DA_THANH_TOAN', 'DA_HUY'], true)) {
            echo '<button type="button" class="btn btn-sm ' . ($thu ? 'btn-primary' : 'btn-outline-primary') . '" '
               . 'data-debt-id="' . (int)$r['macongno'] . '" '
               . 'data-debt-act="' . ($thu ? 'collect' : 'pay') . '" '
               . 'data-debt-title="' . e(($thu ? 'Ghi nhận thu từ ' : 'Ghi nhận trả nợ cho ') . $r['ten_doituong']) . '" '
               . 'data-debt-amount="' . (float)$r['con_lai'] . '">'
               . '<i class="bi ' . ($thu ? 'bi-box-arrow-in-down' : 'bi-send') . '"></i>' . ($thu ? 'Thu tiền' : 'Trả nợ') . '</button>';
        } else {
            echo '<span class="text-muted small">—</span>';
        }
        echo '</td></tr>';
    }
    if (!$n) echo '<tr><td colspan="8" class="text-center text-muted py-4">Không có khoản công nợ nào' . ($all ? '' : ' đang mở') . '.</td></tr>';
    echo '</tbody></table></div>';
}
?>
<div class="page-head">
  <div>
    <h1 class="page-title">Quản lý công nợ <span class="help-tip" title="Phải thu: khoản vay ngân hàng chờ giải ngân. Phải trả: tiền mua xe còn nợ chủ cũ hoặc chi phí Spa nợ Gara.">?</span></h1>
    <p class="page-subtitle">Theo dõi và ghi nhận thu giải ngân ngân hàng, thanh toán công nợ chủ xe &amp; gara.</p>
  </div>
  <a class="btn btn-outline-secondary" href="?<?= $all ? '' : 'all=1' ?>"><?= $all ? 'Chỉ hiện khoản còn nợ' : 'Xem cả khoản đã tất toán' ?></a>
</div>

<div class="kpi-grid">
  <div class="kpi k-blue"><span class="kpi-ic"><i class="bi bi-arrow-down-left-circle-fill"></i></span><span class="kpi-body"><span class="kpi-label d-block">Phải thu còn lại</span><span class="kpi-value"><?= e(money_compact($sum['PHAI_THU'])) ?></span></span></div>
  <div class="kpi k-violet"><span class="kpi-ic"><i class="bi bi-arrow-up-right-circle-fill"></i></span><span class="kpi-body"><span class="kpi-label d-block">Phải trả còn lại</span><span class="kpi-value"><?= e(money_compact($sum['PHAI_TRA'])) ?></span></span></div>
  <div class="kpi <?= $over['PHAI_THU'] ? 'k-red' : 'k-green' ?>"><span class="kpi-ic"><i class="bi bi-alarm-fill"></i></span><span class="kpi-body"><span class="kpi-label d-block">Phải thu quá hạn</span><span class="kpi-value"><?= (int)$over['PHAI_THU'] ?><small>khoản</small></span></span></div>
  <div class="kpi <?= $over['PHAI_TRA'] ? 'k-red' : 'k-green' ?>"><span class="kpi-ic"><i class="bi bi-exclamation-octagon-fill"></i></span><span class="kpi-body"><span class="kpi-label d-block">Phải trả quá hạn</span><span class="kpi-value"><?= (int)$over['PHAI_TRA'] ?><small>khoản</small></span></span></div>
</div>

<section class="panel mb-4">
  <h3 class="panel-title mb-3"><i class="bi bi-bank text-primary"></i>Phải thu – Ngân hàng giải ngân</h3>
  <?php debt_table($rows, 'PHAI_THU', $all, $today, can('congno.thu')); ?>
</section>

<section class="panel">
  <h3 class="panel-title mb-3"><i class="bi bi-building text-primary"></i>Phải trả – Chủ xe &amp; Gara đối tác</h3>
  <?php debt_table($rows, 'PHAI_TRA', $all, $today, can('congno.tra')); ?>
</section>

<!-- Modal Thu tiền / Trả nợ gọn gàng -->
<div class="modal fade" id="modalPayDebt" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= url('finance/action.php') ?>" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="back" value="debts">
      <input type="hidden" name="action" id="debtActionInput" value="collect">
      <input type="hidden" name="macongno" id="debtIdInput" value="0">
      <div class="modal-header">
        <h5 class="modal-title" id="debtModalTitle">Ghi nhận thanh toán công nợ</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label">Số tiền thanh toán đợt này (đ) *</label>
            <input class="form-control" name="sotien" id="debtAmountInput" data-money required>
          </div>
          <div class="col-12">
            <label class="form-label">Hình thức giao dịch</label>
            <select class="form-select" name="hinhthuc">
              <option value="bank">Chuyển khoản ngân hàng</option>
              <option value="cash">Tiền mặt</option>
            </select>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Đóng</button>
        <button class="btn btn-primary"><i class="bi bi-check2-circle me-1"></i>Xác nhận ghi sổ</button>
      </div>
    </form>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('[data-debt-id]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.getElementById('debtIdInput').value = btn.dataset.debtId;
      document.getElementById('debtActionInput').value = btn.dataset.debtAct;
      document.getElementById('debtModalTitle').textContent = btn.dataset.debtTitle;
      var amt = document.getElementById('debtAmountInput');
      amt.value = btn.dataset.debtAmount || '';
      if (window.tdcFormatMoneyInput) window.tdcFormatMoneyInput(amt);
      new bootstrap.Modal(document.getElementById('modalPayDebt')).show();
    });
  });
});
</script>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
