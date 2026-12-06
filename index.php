<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/config/dashboard.php';

$title = 'Tổng quan';
$user = current_user();
$d = dashboard_load_data($pdo);
$statusLabels = $d['statusLabels'];
$canRev = $d['canRev'];
$canSales = $d['canSales'];
$kpis = $d['kpis'];
$recent = $d['recent'];
$chartLabels = $d['chartLabels'];
$chartRevenue = $d['chartRevenue'];
$donutLabels = $d['donutLabels'];
$donutData = $d['donutData'];
$donutColors = $d['donutColors'];
$todos = $d['todos'];
$debt = $d['debt'] ?? ['PHAI_THU' => 0.0, 'PHAI_TRA' => 0.0];
$cashMonth = $d['cashMonth'] ?? ['thu' => 0.0, 'chi' => 0.0];
$roleNow = current_role();
$txLabels = $d['txLabels'];
$txClasses = $d['txClasses'];
$hasSalesChartData = array_sum($chartRevenue) > 0;
$jf = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

require_once __DIR__ . '/partials/header.php';
?>
<div class="page-head">
  <div class="d-flex align-items-baseline gap-2 flex-wrap">
    <h1 class="page-title">Tổng quan</h1>
    <span class="hello">· <?= date('d/m/Y') ?> · Xin chào, <b class="text-body"><?= e(current_display_name()) ?></b> (<?= e(role_label(current_role())) ?>)</span>
  </div>
  <div class="quick-actions">
    <?php if (in_array($roleNow, ['giamdoc', 'quanly'], true)): ?>
      <a class="btn btn-primary" href="<?= url('purchases/index.php?status=CHO_DUYET') ?>"><i class="bi bi-clipboard-check"></i>Duyệt thu mua</a>
      <a class="btn btn-outline-primary" href="<?= url('transactions/index.php#deposit-form') ?>"><i class="bi bi-bookmark-plus"></i>Nhận cọc</a>
      <a class="btn btn-outline-secondary" href="<?= url('reports/index.php') ?>"><i class="bi bi-bar-chart-line"></i>Lãi / lỗ</a>
    <?php elseif ($roleNow === 'sales'): ?>
      <a class="btn btn-primary" href="<?= url('transactions/index.php#deposit-form') ?>"><i class="bi bi-bookmark-plus"></i>Nhận đặt cọc</a>
      <a class="btn btn-outline-primary" href="<?= url('customers/form.php') ?>"><i class="bi bi-person-plus"></i>Thêm khách</a>
      <a class="btn btn-outline-secondary" href="<?= url('cars/index.php?status=READY') ?>"><i class="bi bi-car-front"></i>Xe sẵn bán</a>
    <?php elseif ($roleNow === 'thumua'): ?>
      <a class="btn btn-primary" href="<?= url('purchases/form.php') ?>"><i class="bi bi-plus-lg"></i>Tạo đề xuất mua</a>
      <a class="btn btn-outline-primary" href="<?= url('purchases/index.php') ?>"><i class="bi bi-clipboard-check"></i>Hồ sơ thu mua</a>
      <a class="btn btn-outline-secondary" href="<?= url('cars/index.php') ?>"><i class="bi bi-car-front"></i>Kho xe</a>
    <?php elseif ($roleNow === 'kithuat'): ?>
      <a class="btn btn-primary" href="<?= url('purchases/index.php?status=NHAP') ?>"><i class="bi bi-wrench-adjustable"></i>Khám xe thu mua</a>
      <a class="btn btn-outline-primary" href="<?= url('spa/form.php') ?>"><i class="bi bi-brush"></i>Tạo phiếu Spa</a>
      <a class="btn btn-outline-secondary" href="<?= url('cars/index.php?status=STOCK_PREP') ?>"><i class="bi bi-folder-check"></i>Xe mới / Spa</a>
    <?php elseif ($roleNow === 'ketoan'): ?>
      <a class="btn btn-primary" href="<?= url('finance/debts.php') ?>"><i class="bi bi-cash-coin"></i>Thu / trả công nợ</a>
      <a class="btn btn-outline-primary" href="<?= url('finance/expenses.php?status=CHO_XAC_NHAN') ?>"><i class="bi bi-receipt"></i>Duyệt chi phí bán</a>
      <a class="btn btn-outline-secondary" href="<?= url('finance/ledger.php') ?>"><i class="bi bi-journal-bookmark"></i>Sổ thu chi</a>
    <?php elseif ($roleNow === 'admin'): ?>
      <a class="btn btn-primary" href="<?= url('admin/users.php') ?>"><i class="bi bi-person-gear"></i>Nhân sự &amp; quyền</a>
      <a class="btn btn-outline-primary" href="<?= url('admin/catalog.php') ?>"><i class="bi bi-tags"></i>Danh mục xe</a>
      <a class="btn btn-outline-secondary" href="<?= url('admin/audit.php') ?>"><i class="bi bi-journal-text"></i>Nhật ký</a>
    <?php else: ?>
      <?php if (can('gd.coc')): ?><a class="btn btn-primary" href="<?= url('transactions/index.php#deposit-form') ?>"><i class="bi bi-bookmark-plus"></i>Nhận cọc</a><?php endif; ?>
      <?php if (can('xe.xem')): ?><a class="btn btn-outline-secondary" href="<?= url('cars/index.php') ?>"><i class="bi bi-car-front"></i>Kho xe</a><?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<?php if ($kpis): ?>
<div class="kpi-grid">
  <?php foreach ($kpis as $k): ?>
    <a class="kpi <?= e($k[0]) ?>" href="<?= e($k[7]) ?>">
      <span class="kpi-ic"><i class="bi <?= e($k[1]) ?>"></i></span>
      <span class="kpi-body">
        <span class="kpi-label d-block"><?= e($k[2]) ?></span>
        <span class="kpi-value"><?= e($k[3]) ?><?php if ($k[4] !== ''): ?><small><?= e($k[4]) ?></small><?php endif; ?></span>
        <span class="kpi-trend d-block <?= e((string)$k[6]) ?>"><?= e($k[5]) ?></span>
      </span>
    </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Hàng chính ngay trong tầm mắt: Việc cần xử lý · Giao dịch gần đây · Cơ cấu kho xe -->
<div class="row g-3 mb-3">
  <div class="col-xl-4 col-lg-6">
    <section class="panel h-100">
      <div class="panel-head"><h3 class="panel-title"><i class="bi bi-bell-fill text-primary"></i>Việc cần xử lý (<?= count($todos) ?>)</h3></div>
      <?php if ($todos): ?>
      <ul class="todo-list">
        <?php foreach ($todos as $t): ?>
          <li><a class="todo-item <?= e($t[0]) ?>" href="<?= e($t[5]) ?>">
            <span class="todo-ic"><i class="bi <?= e($t[1]) ?>"></i></span>
            <span class="todo-text"><?= e($t[2]) ?><small><?= e($t[3]) ?></small></span>
            <span class="todo-count"><?= (int)$t[4] ?></span>
          </a></li>
        <?php endforeach; ?>
      </ul>
      <?php else: ?>
        <div class="empty-state py-4"><i class="bi bi-check2-circle text-success fs-4 d-block mb-1"></i>Mọi công việc đều đã xử lý xong.</div>
      <?php endif; ?>
    </section>
  </div>

  <?php if ($canSales): ?>
  <div class="col-xl-5 col-lg-6">
    <section class="panel h-100">
      <div class="panel-head"><h3 class="panel-title"><i class="bi bi-receipt-cutoff text-primary"></i>Giao dịch gần đây</h3><a href="<?= url('transactions/index.php') ?>">Tất cả <i class="bi bi-arrow-right"></i></a></div>
      <?php if ($recent): ?>
      <ul class="recent-list">
        <?php foreach (array_slice($recent, 0, 5) as $r): ?>
          <li class="recent-item py-2">
            <div>
              <div class="who"><a href="<?= url('transactions/index.php?maphieuban=' . (int)$r['maphieuban']) ?>"><?= e(trim($r['hangxe'] . ' ' . $r['dongxe'])) ?></a> <small>· <?= e($r['bienso']) ?></small></div>
              <small><?= e($r['hoten']) ?> · <?= e(date('d/m/Y', strtotime($r['ngayban'] ?: $r['ngaytao']))) ?></small>
            </div>
            <div class="text-end">
              <div class="recent-amount"><?= e(money_compact($r['giaban_chot'])) ?></div>
              <span class="status-badge <?= e($txClasses[$r['trangthai_giaodich']] ?? 'status-new') ?>"><?= e($txLabels[$r['trangthai_giaodich']] ?? $r['trangthai_giaodich']) ?></span>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php else: ?>
        <div class="empty-state py-4">Chưa phát sinh giao dịch.</div>
      <?php endif; ?>
    </section>
  </div>
  <?php endif; ?>

  <?php if (can('xe.xem')): ?>
  <div class="<?= $canSales ? 'col-xl-3 col-lg-12' : 'col-xl-8 col-lg-6' ?>">
    <section class="panel h-100">
      <div class="panel-head"><h3 class="panel-title"><i class="bi bi-pie-chart-fill text-primary"></i>Cơ cấu kho</h3><a href="<?= url('cars/index.php') ?>">Mở kho <i class="bi bi-arrow-right"></i></a></div>
      <?php if ($donutData): ?>
        <div class="chart-wrap-sm" style="height:155px"><canvas id="dashStock"></canvas></div>
        <div class="legend-row mt-2" style="font-size:.75rem;gap:6px 12px">
          <?php foreach ($donutLabels as $i => $lb): ?><span><i style="background:<?= e($donutColors[$i]) ?>"></i><?= e($lb) ?>: <b><?= (int)$donutData[$i] ?></b></span><?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="empty-state py-4">Chưa có xe trong kho.</div>
      <?php endif; ?>
    </section>
  </div>
  <?php elseif (can('tc.xem')): ?>
  <div class="col-xl-3 col-lg-12">
    <section class="panel h-100">
      <div class="panel-head"><h3 class="panel-title"><i class="bi bi-wallet2 text-primary"></i>Dòng tiền tháng <?= date('m/Y') ?></h3><a href="<?= url('finance/ledger.php') ?>">Sổ thu chi <i class="bi bi-arrow-right"></i></a></div>
      <div class="detail-meta" style="grid-template-columns:1fr">
        <div class="meta-box"><small>Tổng thu trong tháng</small><b class="text-success"><?= e(money_compact($cashMonth['thu'])) ?></b></div>
        <div class="meta-box"><small>Tổng chi trong tháng</small><b class="text-danger"><?= e(money_compact($cashMonth['chi'])) ?></b></div>
        <div class="meta-box"><small>Chênh lệch thu − chi</small><b><?= e(money_compact($cashMonth['thu'] - $cashMonth['chi'])) ?></b></div>
        <div class="meta-box"><small>Phải thu ngân hàng</small><b class="text-primary"><?= e(money_compact($debt['PHAI_THU'])) ?></b></div>
        <div class="meta-box"><small>Phải trả đối tác / chủ xe</small><b><?= e(money_compact($debt['PHAI_TRA'])) ?></b></div>
      </div>
    </section>
  </div>
  <?php endif; ?>
</div>

<?php if ($canRev || $canSales): ?>
<section class="panel">
  <div class="panel-head">
    <h3 class="panel-title"><i class="bi bi-bar-chart-line-fill text-primary"></i><?= $canRev ? 'Doanh số chốt bán 6 tháng gần nhất' : 'Số lượng xe bán 6 tháng gần nhất' ?></h3>
    <?php if ($canRev): ?><a href="<?= url('reports/index.php') ?>">Báo cáo lãi/lỗ <i class="bi bi-arrow-right"></i></a><?php endif; ?>
  </div>
  <?php if ($hasSalesChartData): ?>
    <div class="chart-wrap" style="height:180px"><canvas id="dashSales"></canvas></div>
  <?php else: ?>
    <div class="text-muted small py-2"><i class="bi bi-info-circle me-1"></i>Chưa có xe hoàn tất chốt bán (`Đã bán`) trong 6 tháng gần nhất để vẽ biểu đồ xu hướng.</div>
  <?php endif; ?>
</section>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var fmt = function (v) { return new Intl.NumberFormat('vi-VN').format(v); };
  var short = function (v) { var a = Math.abs(v); if (a >= 1e9) return (v / 1e9).toFixed(1).replace(/\.0$/, '') + ' tỷ'; if (a >= 1e6) return Math.round(v / 1e6) + ' tr'; return fmt(v); };
  var isRev = <?= $canRev ? 'true' : 'false' ?>;
  var sales = document.getElementById('dashSales');
  if (sales && window.Chart) {
    var ctx = sales.getContext('2d');
    var g = ctx.createLinearGradient(0, 0, 0, 200); g.addColorStop(0, '#3b82f6'); g.addColorStop(1, 'rgba(37,99,235,.22)');
    new Chart(sales, {
      type: 'bar',
      data: { labels: <?= json_encode($chartLabels, $jf) ?>, datasets: [{ label: isRev ? 'Doanh số' : 'Số xe bán', data: <?= json_encode($chartRevenue, $jf) ?>, backgroundColor: g, borderRadius: 6, borderSkipped: false, maxBarThickness: 32 }] },
      options: { responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false }, tooltip: { callbacks: { label: function (c) { return isRev ? fmt(c.parsed.y) + ' đ' : c.parsed.y + ' xe'; } } } },
        scales: { y: { beginAtZero: true, ticks: { callback: function (v) { return isRev ? short(v) : v; }, precision: 0 } }, x: { grid: { display: false } } } }
    });
  }
  var stock = document.getElementById('dashStock');
  if (stock && window.Chart) {
    var data = <?= json_encode($donutData, $jf) ?>, total = data.reduce(function (a, b) { return a + b; }, 0);
    new Chart(stock, {
      type: 'doughnut',
      data: { labels: <?= json_encode($donutLabels, $jf) ?>, datasets: [{ data: data, backgroundColor: <?= json_encode($donutColors, $jf) ?>, borderWidth: 0, hoverOffset: 5 }] },
      options: { responsive: true, maintainAspectRatio: false, cutout: '68%', plugins: { legend: { display: false } } },
      plugins: [{ id: 'center', afterDraw: function (ch) { var c = ch.ctx, a = ch.chartArea, x = (a.left + a.right) / 2, y = (a.top + a.bottom) / 2; c.save(); c.textAlign = 'center'; c.textBaseline = 'middle'; c.fillStyle = getComputedStyle(document.body).color; c.font = '800 22px Inter, sans-serif'; c.fillText(total, x, y - 5); c.font = '600 11px Inter, sans-serif'; c.fillStyle = '#64748b'; c.fillText('xe', x, y + 14); c.restore(); } }]
    });
  }
});
</script>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
