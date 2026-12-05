<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/helpers.php';

$title = 'Tổng quan';
$user = current_user();
$statusLabels = car_status_labels();

// ---------- Số liệu (chỉ truy vấn phần người dùng được phép xem) ----------
$monthStart = date('Y-m-01');
$prevStart  = date('Y-m-01', strtotime('-1 month'));
$nextStart  = date('Y-m-01', strtotime('+1 month'));
$canRev = can('bc.xem');
$canSales = can('gd.xem');

$stock = array_fill_keys(array_keys($statusLabels), 0);
if (can('xe.xem')) {
    foreach ($pdo->query("SELECT trangthai, COUNT(*) c FROM xe GROUP BY trangthai")->fetchAll() as $r) $stock[$r['trangthai']] = (int)$r['c'];
}
$inStock = ($stock['NEW'] ?? 0) + ($stock['SPA'] ?? 0) + ($stock['READY'] ?? 0) + ($stock['DEPOSITED'] ?? 0);
$stockValue = can('xe.giavon') ? (float)$pdo->query("SELECT COALESCE(SUM(giavon),0) FROM xe WHERE trangthai IN ('NEW','SPA','READY','DEPOSITED')")->fetchColumn() : 0;

$cur = ['c' => 0, 's' => 0]; $prev = ['c' => 0, 's' => 0];
$series = []; // 6 tháng gần nhất
for ($i = 5; $i >= 0; $i--) { $series[date('Y-m', strtotime(date('Y-m-01') . " -$i month"))] = ['c' => 0, 's' => 0.0]; }
if ($canRev || $canSales) {
    $from = date('Y-m-01', strtotime('-5 month'));
    $st = $pdo->prepare("SELECT DATE_FORMAT(ngayban,'%Y-%m') ym, COUNT(*) c, COALESCE(SUM(giaban_chot),0) s FROM phieuban WHERE trangthai_giaodich='SOLD' AND ngayban >= ? AND ngayban < ? GROUP BY ym");
    $st->execute([$from, $nextStart]);
    foreach ($st->fetchAll() as $r) if (isset($series[$r['ym']])) $series[$r['ym']] = ['c' => (int)$r['c'], 's' => (float)$r['s']];
    $cur = $series[date('Y-m')];
    $prev = $series[date('Y-m', strtotime($prevStart))];
}
$delta = function (float $now, float $before): ?array {
    if ($before <= 0) return null;
    $p = ($now - $before) / $before * 100;
    return [round($p), $p >= 0];
};

$dep = ['c' => 0, 's' => 0];
if ($canSales) {
    $r = $pdo->query("SELECT COUNT(*) c, COALESCE(SUM(tiencoc_ban),0) s FROM phieuban WHERE trangthai_giaodich='DEPOSITED'")->fetch();
    $dep = ['c' => (int)$r['c'], 's' => (float)$r['s']];
}
$debt = ['PHAI_THU' => 0, 'PHAI_TRA' => 0];
if (can('congno.xem')) {
    foreach ($pdo->query("SELECT loai, COALESCE(SUM(sotien_goc - da_thanh_toan),0) s FROM congno WHERE trangthai NOT IN ('DA_THANH_TOAN','DA_HUY') GROUP BY loai")->fetchAll() as $r) $debt[$r['loai']] = (float)$r['s'];
}
$att = attention_counts($pdo);

$recent = [];
if ($canSales) {
    $recent = $pdo->query("SELECT p.maphieuban, p.giaban_chot, p.tiencoc_ban, p.trangthai_giaodich, p.ngaytao, p.ngayban, x.hangxe, x.dongxe, x.bienso, k.hoten
                           FROM phieuban p JOIN xe x ON x.maxe = p.maxe JOIN khachhang k ON k.makhachhang = p.makhachhang
                           ORDER BY p.maphieuban DESC LIMIT 6")->fetchAll();
}

// ---------- Tin bán xe theo khoảng giá (giữ nguyên truy vấn cũ) ----------
$groups = [
    'duoi1ty' => ['title' => 'XE DƯỚI 1 TỶ', 'where' => 'COALESCE(giaban_dukien,0) < 1000000000'],
    '1den2ty' => ['title' => 'XE TỪ 1 ĐẾN 2 TỶ', 'where' => 'COALESCE(giaban_dukien,0) >= 1000000000 AND COALESCE(giaban_dukien,0) <= 2000000000'],
    'tren2ty' => ['title' => 'XE TRÊN 2 TỶ', 'where' => 'COALESCE(giaban_dukien,0) > 2000000000'],
];
$groupCars = [];
foreach ($groups as $key => $group) {
    $sql = "SELECT maxe, hangxe, dongxe, namsanxuat, giaban_dukien, mota, hinhanh, bienso, trangthai FROM xe WHERE trangthai IN ('READY','DEPOSITED') AND {$group['where']} ORDER BY COALESCE(giaban_dukien,0) ASC, maxe DESC LIMIT 4";
    $groupCars[$key] = $pdo->query($sql)->fetchAll();
}

// ---------- KPI theo quyền ----------
$kpis = [];
if (can('xe.xem')) $kpis[] = ['k-blue', 'bi-car-front-fill', 'Xe trong kho', (string)$inStock, '', ($stock['READY'] ?? 0) . ' xe sẵn sàng bán', null, url('cars/index.php')];
if ($canRev) { $d = $delta($cur['s'], $prev['s']);
    $kpis[] = ['k-orange', 'bi-lightning-charge-fill', 'Doanh số tháng này', money_compact($cur['s']), '', $d ? (($d[1] ? '▲ ' : '▼ ') . abs($d[0]) . '% so với tháng trước') : 'Tháng trước: ' . money_compact($prev['s']), $d ? ($d[1] ? 'up' : 'down') : null, url('reports/index.php')]; }
if ($canSales) { $d = $delta($cur['c'], $prev['c']);
    $kpis[] = ['k-cyan', 'bi-patch-check-fill', 'Xe bán trong tháng', (string)$cur['c'], 'xe', $d ? (($d[1] ? '▲ ' : '▼ ') . abs($d[0]) . '% so với tháng trước') : 'Tháng trước: ' . $prev['c'] . ' xe', $d ? ($d[1] ? 'up' : 'down') : null, url('transactions/index.php')];
    $kpis[] = ['k-amber', 'bi-bookmark-check-fill', 'Tiền cọc đang giữ', money_compact($dep['s']), '', $dep['c'] . ' xe đang được cọc', null, url('transactions/index.php')]; }
if (can('congno.xem')) $kpis[] = ['k-violet', 'bi-cash-stack', 'Phải thu / Phải trả', money_compact($debt['PHAI_THU']), '', 'Phải trả: ' . money_compact($debt['PHAI_TRA']) . ($att['no_qua_han'] ? ' · ' . $att['no_qua_han'] . ' quá hạn' : ''), $att['no_qua_han'] ? 'down' : null, url('finance/debts.php')];
if (can('xe.giavon')) $kpis[] = ['k-green', 'bi-safe2-fill', 'Giá trị tồn kho (giá vốn)', money_compact($stockValue), '', 'Theo giá vốn các xe đang tồn', null, url('cars/index.php')];
if (can('xe.xem')) $kpis[] = [$att['ton_lau'] ? 'k-amber' : 'k-green', 'bi-hourglass-split', 'Xe tồn lâu', (string)$att['ton_lau'], 'xe', 'Quá ' . stock_old_threshold($pdo) . ' ngày trong kho', $att['ton_lau'] ? 'down' : null, url('inventory/index.php?tonlau=1')];
if (can('mua.xem')) $kpis[] = ['k-red', 'bi-clipboard-check-fill', 'Thu mua chờ duyệt', (string)$att['mua_cho_duyet'], 'đề xuất', $att['mua_cho_duyet'] ? 'Cần người có thẩm quyền duyệt' : 'Không có đề xuất chờ', null, url('purchases/index.php')];

// ---------- Biểu đồ ----------
$chartLabels = array_map(fn($ym) => 'T' . (int)substr($ym, 5, 2), array_keys($series));
$chartRevenue = array_map(fn($v) => $canRev ? $v['s'] : $v['c'], array_values($series));
$donutKeys = ['READY' => '#22c55e', 'DEPOSITED' => '#f59e0b', 'SOLD' => '#2f7bff', 'SPA' => '#8b5cf6', 'NEW' => '#22d3ee'];
$donutLabels = []; $donutData = []; $donutColors = [];
foreach ($donutKeys as $k => $col) { if (($stock[$k] ?? 0) > 0) { $donutLabels[] = $statusLabels[$k]; $donutData[] = $stock[$k]; $donutColors[] = $col; } }
$jf = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

// ---------- Việc cần xử lý ----------
$todos = [];
if ($att['mua_cho_duyet']) $todos[] = ['k-red', 'bi-clipboard-check', 'Đề xuất thu mua chờ duyệt', 'Xem và quyết định mua', $att['mua_cho_duyet'], url('purchases/index.php')];
if ($att['no_qua_han'])    $todos[] = ['k-amber', 'bi-exclamation-triangle', 'Công nợ quá hạn', 'Cần nhắc hoặc thu/chi', $att['no_qua_han'], url('finance/debts.php')];
if ($att['dao_cho_duyet']) $todos[] = ['k-red', 'bi-arrow-counterclockwise', 'Đề xuất đảo đơn chờ duyệt', 'Hoàn tiền, đưa xe về kho', $att['dao_cho_duyet'], url('transactions/reversals.php')];
if ($att['spa_cho_duyet']) $todos[] = ['k-violet', 'bi-shield-check', 'Dự toán spa chờ duyệt', 'Vượt hạn mức tự duyệt', $att['spa_cho_duyet'], url('spa/index.php')];
if ($att['ton_lau'])       $todos[] = ['k-amber', 'bi-hourglass-split', 'Xe tồn lâu', 'Cân nhắc điều chỉnh giá hoặc đẩy bán', $att['ton_lau'], url('inventory/index.php?tonlau=1')];
if ($att['cpb_cho_xn'])    $todos[] = ['k-violet', 'bi-receipt', 'Chi phí bán hàng chờ xác nhận', 'Người xác nhận phải khác người lập', $att['cpb_cho_xn'], url('finance/expenses.php')];
if ($att['spa_dang_lam'])  $todos[] = ['k-cyan', 'bi-brush', 'Phiếu spa đang thực hiện', 'Theo dõi tiến độ xe', $att['spa_dang_lam'], url('spa/index.php')];

$txLabels = ['DEPOSITED' => 'Đã cọc', 'PAID' => 'Đã thanh toán', 'SOLD' => 'Đã bán', 'CANCEL' => 'Đã hủy', 'DAO' => 'Đã đảo'];
$txClasses = ['DEPOSITED' => 'status-deposited', 'PAID' => 'status-ready', 'SOLD' => 'status-sold', 'CANCEL' => 'status-cancel', 'DAO' => 'status-cancel'];

require_once __DIR__ . '/partials/header.php';
?>
<div class="page-head">
  <div>
    <h1 class="page-title">Tổng quan</h1>
    <div class="hello"><i class="bi bi-calendar3"></i> <?= date('d/m/Y') ?> · Xin chào, <b class="text-body"><?= e($user['username'] ?? '') ?></b> — <?= e(role_label(current_role())) ?></div>
  </div>
  <div class="quick-actions">
    <?php if (can('mua.tao')): ?><a class="btn btn-primary" href="<?= url('purchases/form.php') ?>"><i class="bi bi-plus-lg"></i>Đề xuất mua xe</a><?php endif; ?>
    <?php if (can('xe.xem')): ?><a class="btn btn-outline-secondary" href="<?= url('cars/index.php') ?>"><i class="bi bi-car-front"></i>Kho xe</a><?php endif; ?>
    <?php if (can('kh.xem')): ?><a class="btn btn-outline-secondary" href="<?= url('customers/index.php') ?>"><i class="bi bi-people"></i>Khách hàng</a><?php endif; ?>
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

<?php if ($canRev || $canSales || can('xe.xem')): ?>
<div class="dash-grid">
  <?php if ($canRev || $canSales): ?>
  <section class="panel">
    <div class="panel-head">
      <div><h3 class="panel-title"><i class="bi bi-bar-chart-line-fill text-primary"></i><?= $canRev ? 'Doanh số 6 tháng gần nhất' : 'Số xe bán 6 tháng gần nhất' ?></h3><div class="chart-sub mb-0"><?= $canRev ? 'Tổng giá bán chốt của các xe đã bán' : 'Số xe đã bán mỗi tháng' ?></div></div>
      <?php if ($canRev): ?><a href="<?= url('reports/index.php') ?>">Báo cáo chi tiết <i class="bi bi-arrow-right"></i></a><?php endif; ?>
    </div>
    <div class="chart-wrap"><canvas id="dashSales"></canvas></div>
  </section>
  <?php endif; ?>
  <?php if (can('xe.xem')): ?>
  <section class="panel">
    <div class="panel-head"><h3 class="panel-title"><i class="bi bi-pie-chart-fill text-primary"></i>Cơ cấu kho xe</h3><a href="<?= url('cars/index.php') ?>">Xem kho <i class="bi bi-arrow-right"></i></a></div>
    <?php if ($donutData): ?>
      <div class="chart-wrap-sm"><canvas id="dashStock"></canvas></div>
      <div class="legend-row">
        <?php foreach ($donutLabels as $i => $lb): ?><span><i style="background:<?= e($donutColors[$i]) ?>"></i><?= e($lb) ?> · <?= (int)$donutData[$i] ?></span><?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="empty-state"><div class="empty-icon mx-auto"><i class="bi bi-car-front"></i></div>Chưa có xe trong kho.</div>
    <?php endif; ?>
  </section>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($canSales || $todos || can('xe.xem') || can('mua.xem') || can('congno.xem') || can('cpb.xem') || can('spa.xem')): ?>
<div class="dash-grid">
  <?php if ($canSales): ?>
  <section class="panel">
    <div class="panel-head"><h3 class="panel-title"><i class="bi bi-receipt-cutoff text-primary"></i>Giao dịch gần đây</h3><a href="<?= url('transactions/index.php') ?>">Xem tất cả <i class="bi bi-arrow-right"></i></a></div>
    <?php if ($recent): ?>
    <ul class="recent-list">
      <?php foreach ($recent as $r): ?>
        <li class="recent-item">
          <div>
            <div class="who"><a href="<?= url('transactions/index.php?maphieuban=' . (int)$r['maphieuban']) ?>"><?= e(trim($r['hangxe'] . ' ' . $r['dongxe'])) ?></a> <small>· <?= e($r['bienso']) ?></small></div>
            <small><i class="bi bi-person"></i> <?= e($r['hoten']) ?> · <?= e(date('d/m/Y', strtotime($r['ngayban'] ?: $r['ngaytao']))) ?></small>
          </div>
          <div class="text-end">
            <div class="recent-amount"><?= e(money_compact($r['giaban_chot'])) ?></div>
            <span class="status-badge <?= e($txClasses[$r['trangthai_giaodich']] ?? 'status-new') ?>"><?= e($txLabels[$r['trangthai_giaodich']] ?? $r['trangthai_giaodich']) ?></span>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php else: ?>
      <div class="empty-state"><div class="empty-icon mx-auto"><i class="bi bi-receipt"></i></div>Chưa có giao dịch nào.</div>
    <?php endif; ?>
  </section>
  <?php endif; ?>
  <section class="panel">
    <div class="panel-head"><h3 class="panel-title"><i class="bi bi-bell-fill text-primary"></i>Cần xử lý</h3></div>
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
      <div class="empty-state"><div class="empty-icon mx-auto"><i class="bi bi-check2-circle"></i></div>Không có việc nào đang chờ xử lý.</div>
    <?php endif; ?>
  </section>
</div>
<?php endif; ?>

<section class="mt-2">
  <div class="panel-head"><h3 class="panel-title mb-0"><i class="bi bi-tags-fill text-primary"></i>Tin bán xe theo khoảng giá</h3></div>
  <?php foreach ($groups as $key => $group): ?>
    <div class="group-title"><?= e($group['title']) ?></div>
    <div class="vtile-grid">
      <?php foreach ($groupCars[$key] as $idx => $car): ?>
        <article class="vtile">
          <img src="<?= e(get_car_image($car, $idx)) ?>" alt="<?= e(car_title($car)) ?>" loading="lazy">
          <div class="vtile-body">
            <div class="d-flex justify-content-between align-items-start gap-2">
              <div class="vtile-title"><?= e(car_title($car)) ?></div>
              <?php if ($car['trangthai'] === 'DEPOSITED'): ?><span class="status-badge status-deposited">Đã cọc</span><?php endif; ?>
            </div>
            <div class="vtile-price"><?= (float)($car['giaban_dukien'] ?? 0) > 0 ? e(money($car['giaban_dukien'])) : 'Liên hệ' ?></div>
            <div class="vtile-desc"><?= e(short_text($car['mota'] ?? '')) ?></div>
            <a class="vtile-link" href="<?= url('cars/view.php?id=' . (int)$car['maxe']) ?>">Xem chi tiết <i class="bi bi-chevron-right"></i></a>
          </div>
        </article>
      <?php endforeach; ?>
      <?php if (empty($groupCars[$key])): ?>
        <div class="empty-state" style="grid-column:1/-1;"><div class="empty-icon mx-auto"><i class="bi bi-car-front"></i></div>Chưa có xe trong nhóm giá này.</div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</section>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var fmt = function (v) { return new Intl.NumberFormat('vi-VN').format(v); };
  var short = function (v) { var a = Math.abs(v); if (a >= 1e9) return (v / 1e9).toFixed(1).replace(/\.0$/, '') + ' tỷ'; if (a >= 1e6) return Math.round(v / 1e6) + ' tr'; return fmt(v); };
  var isRev = <?= $canRev ? 'true' : 'false' ?>;
  var sales = document.getElementById('dashSales');
  if (sales && window.Chart) {
    var ctx = sales.getContext('2d');
    var g = ctx.createLinearGradient(0, 0, 0, 300); g.addColorStop(0, '#4a90ff'); g.addColorStop(1, 'rgba(28,92,255,.25)');
    new Chart(sales, {
      type: 'bar',
      data: { labels: <?= json_encode($chartLabels, $jf) ?>, datasets: [{ label: isRev ? 'Doanh số' : 'Số xe bán', data: <?= json_encode($chartRevenue, $jf) ?>, backgroundColor: g, borderRadius: 8, borderSkipped: false, maxBarThickness: 38 }] },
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
      data: { labels: <?= json_encode($donutLabels, $jf) ?>, datasets: [{ data: data, backgroundColor: <?= json_encode($donutColors, $jf) ?>, borderWidth: 0, hoverOffset: 6 }] },
      options: { responsive: true, maintainAspectRatio: false, cutout: '68%', plugins: { legend: { display: false } } },
      plugins: [{ id: 'center', afterDraw: function (ch) { var c = ch.ctx, a = ch.chartArea, x = (a.left + a.right) / 2, y = (a.top + a.bottom) / 2; c.save(); c.textAlign = 'center'; c.textBaseline = 'middle'; c.fillStyle = getComputedStyle(document.body).color; c.font = '800 28px Inter, sans-serif'; c.fillText(total, x, y - 6); c.font = '600 12px Inter, sans-serif'; c.fillStyle = '#8fa4cc'; c.fillText('xe', x, y + 18); c.restore(); } }]
    });
  }
});
</script>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
