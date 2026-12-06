<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/helpers.php";
require_perm('bc.xem');

$month = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    $month = date('Y-m');
}

$start = $month . '-01';
$end = date('Y-m-d', strtotime($start . ' +1 month'));

$statusLabels = car_status_labels();
$paymentLabels = ['cash' => 'Tiền mặt', 'bank' => 'Chuyển khoản', 'loan' => 'Trả góp'];

$stmt = $pdo->prepare("SELECT COUNT(*) AS so_xe_ban, COALESCE(SUM(giaban_chot), 0) AS tong_doanh_thu FROM phieuban WHERE trangthai_giaodich = 'SOLD' AND ngayban >= ? AND ngayban < ?");
$stmt->execute([$start, $end]);
$sales = $stmt->fetch() ?: ['so_xe_ban' => 0, 'tong_doanh_thu' => 0];

$inv = $pdo->query("SELECT trangthai, COUNT(*) AS so_luong FROM xe GROUP BY trangthai ORDER BY trangthai")->fetchAll();

$labels6 = [];
$revenue6 = [];
$count6 = [];
for ($i = 5; $i >= 0; $i--) {
    $monthStart = date('Y-m-01', strtotime(date('Y-m-01') . " -$i month"));
    $monthEnd = date('Y-m-d', strtotime($monthStart . ' +1 month'));
    $label = date('m/Y', strtotime($monthStart));
    $q = $pdo->prepare("SELECT COUNT(*) AS so_xe_ban, COALESCE(SUM(giaban_chot),0) AS tong_doanh_thu FROM phieuban WHERE trangthai_giaodich='SOLD' AND ngayban >= ? AND ngayban < ?");
    $q->execute([$monthStart, $monthEnd]);
    $row = $q->fetch() ?: ['so_xe_ban' => 0, 'tong_doanh_thu' => 0];
    $labels6[] = $label;
    $revenue6[] = (float)$row['tong_doanh_thu'];
    $count6[] = (int)$row['so_xe_ban'];
}

$soldRowsStmt = $pdo->prepare("SELECT p.maphieuban,p.giaban_chot,p.tiencoc_ban,p.hinhthucthanhtoan,p.ngayban,x.maxe,x.hangxe,x.dongxe,x.bienso,COALESCE(p.giavon_chot, x.giavon) AS giavon,x.giamua_vao,x.tongchiphi_spa,k.makhachhang,k.hoten,k.sodienthoai FROM phieuban p JOIN xe x ON x.maxe = p.maxe JOIN khachhang k ON k.makhachhang = p.makhachhang WHERE p.trangthai_giaodich = 'SOLD' AND p.ngayban >= ? AND p.ngayban < ? ORDER BY p.ngayban DESC, p.maphieuban DESC");
$soldRowsStmt->execute([$start, $end]);
$soldRows = $soldRowsStmt->fetchAll();

// Chi phí bán hàng ĐÃ XÁC NHẬN (và chưa bị đảo) của các phiếu bán trong kỳ: lãi/lỗ phải trừ khoản này.
$expStmt = $pdo->prepare("SELECT c.maphieuban, SUM(c.sotien) AS s FROM chiphi_ban c JOIN phieuban p ON p.maphieuban = c.maphieuban
                          WHERE c.trangthai = 'DA_XAC_NHAN' AND p.trangthai_giaodich = 'SOLD' AND p.ngayban >= ? AND p.ngayban < ? GROUP BY c.maphieuban");
$expStmt->execute([$start, $end]);
$expMap = $expStmt->fetchAll(PDO::FETCH_KEY_PAIR);
$debtOpen = $pdo->query("SELECT loai, COALESCE(SUM(sotien_goc - da_thanh_toan),0) FROM congno WHERE trangthai NOT IN ('DA_THANH_TOAN','DA_HUY') GROUP BY loai")->fetchAll(PDO::FETCH_KEY_PAIR);

$totalCost = 0;
$totalProfit = 0;
$totalExpense = 0;
foreach ($soldRows as $row) {
    $giaVon = isset($row['giavon']) && $row['giavon'] !== null
        ? (float)$row['giavon']
        : (float)($row['giamua_vao'] ?? 0) + (float)($row['tongchiphi_spa'] ?? 0);
    $giaBan = (float)($row['giaban_chot'] ?? 0);
    $cpb = (float)($expMap[$row['maphieuban']] ?? 0);
    $totalCost += $giaVon;
    $totalExpense += $cpb;
    $totalProfit += ($giaBan - $giaVon - $cpb);
}

$chartLabels = [];
$chartValues = [];
$inventoryRows = [];
foreach ($inv as $r) {
    $label = $statusLabels[$r['trangthai']] ?? $r['trangthai'];
    $count = (int)$r['so_luong'];
    $chartLabels[] = $label;
    $chartValues[] = $count;
    $inventoryRows[] = ['label' => $label, 'count' => $count, 'code' => $r['trangthai']];
}

$title = "Báo cáo";
require_once __DIR__ . "/../partials/header.php";
?>

<div class="page-head">
  <h1 class="page-title">Báo cáo lãi / lỗ</h1>
  <form class="d-flex align-items-center gap-2" method="get">
    <input class="form-control form-control-sm" type="month" name="month" value="<?= e($month) ?>" style="width:155px" onchange="this.form.submit()">
    <button class="btn btn-sm btn-outline-secondary">Xem</button>
  </form>
</div>

<div class="kpi-grid">
  <a class="kpi k-blue" href="<?= url('transactions/index.php?tab=ban') ?>"><span class="kpi-ic"><i class="bi bi-car-front-fill"></i></span><span class="kpi-body"><span class="kpi-label d-block">Xe đã bán trong tháng</span><span class="kpi-value"><?= (int)($sales['so_xe_ban'] ?? 0) ?><small>xe</small></span><span class="kpi-trend d-block">Doanh thu: <?= e(money_compact($sales['tong_doanh_thu'] ?? 0)) ?></span></span></a>
  <div class="kpi k-cyan"><span class="kpi-ic"><i class="bi bi-wallet2"></i></span><span class="kpi-body"><span class="kpi-label d-block">Tổng giá vốn</span><span class="kpi-value"><?= e(money_compact($totalCost)) ?></span></span></div>
  <a class="kpi k-amber" href="<?= url('finance/expenses.php') ?>"><span class="kpi-ic"><i class="bi bi-receipt"></i></span><span class="kpi-body"><span class="kpi-label d-block">Chi phí bán hàng</span><span class="kpi-value"><?= e(money_compact($totalExpense)) ?></span></span></a>
  <div class="kpi <?= $totalProfit >= 0 ? 'k-green' : 'k-red' ?>"><span class="kpi-ic"><i class="bi bi-graph-up-arrow"></i></span><span class="kpi-body"><span class="kpi-label d-block">Lợi nhuận ròng tháng</span><span class="kpi-value"><?= e(money_compact($totalProfit)) ?></span><span class="kpi-trend d-block">Nợ thu <?= e(money_compact($debtOpen['PHAI_THU'] ?? 0)) ?> · trả <?= e(money_compact($debtOpen['PHAI_TRA'] ?? 0)) ?></span></span></div>
</div>

<div class="report-grid-6m mb-3">
  <div class="chart-panel">
    <div class="panel-head"><h3 class="panel-title"><i class="bi bi-bar-chart-line-fill text-primary"></i>Doanh thu &amp; số xe bán 6 tháng</h3></div>
    <div class="chart-6m-wrap" style="height:215px"><canvas id="sales6MonthChart"></canvas></div>
  </div>
  <div class="chart-panel">
    <div class="panel-head"><h3 class="panel-title"><i class="bi bi-pie-chart-fill text-primary"></i>Cơ cấu kho hiện tại</h3></div>
    <div class="chart-wrap-sm" style="height:215px"><canvas id="inventoryChart"></canvas></div>
  </div>
</div>

<div class="card mt-4">
  <div class="card-header"><b>Chi tiết xe đã bán trong tháng <?= e($month) ?></b></div>
  <div class="card-body">
    <div class="table-responsive">
      <table class="table align-middle">
        <thead>
          <tr>
            <th># Phiếu</th>
            <th>Xe</th>
            <th>Biển số</th>
            <th>Khách hàng</th>
            <th>Số điện thoại</th>
            <th>Giá vốn</th>
            <th>Giá bán</th>
            <th>Chi phí bán</th>
            <th>Lãi / Lỗ</th>
            <th>Thanh toán</th>
            <th>Ngày bán</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($soldRows as $row): ?>
            <?php
              $giaVon = isset($row['giavon']) && $row['giavon'] !== null
                  ? (float)$row['giavon']
                  : (float)($row['giamua_vao'] ?? 0) + (float)($row['tongchiphi_spa'] ?? 0);
              $giaBan = (float)($row['giaban_chot'] ?? 0);
              $cpbRow = (float)($expMap[$row['maphieuban']] ?? 0);
              $laiLo = $giaBan - $giaVon - $cpbRow;
            ?>
            <tr>
              <td><?php echo can('gd.xem') ? '<a href="'.e(url('transactions/invoice_sale.php?id='.(int)$row['maphieuban'])).'" target="_blank">#'.(int)$row['maphieuban'].'</a>' : (int)$row['maphieuban']; ?></td>
              <td><?php $xt = e(trim(($row['hangxe'] ?? '') . ' ' . ($row['dongxe'] ?? ''))); echo can('xe.xem') ? '<a href="'.e(url('cars/view.php?id='.(int)$row['maxe'])).'">'.$xt.'</a>' : $xt; ?></td>
              <td><?= e($row['bienso'] ?? ''); ?></td>
              <td><?php echo can('kh.xem') ? '<a href="'.e(url('customers/view.php?id='.(int)$row['makhachhang'])).'">'.e($row['hoten'] ?? '').'</a>' : e($row['hoten'] ?? ''); ?></td>
              <td><?= e($row['sodienthoai'] ?? ''); ?></td>
              <td><?= money($giaVon); ?></td>
              <td><?= money($giaBan); ?></td>
              <td><?= $cpbRow > 0 ? money($cpbRow) : '—'; ?></td>
              <td>
                <?php if ($laiLo >= 0): ?>
                  <span class="text-success fw-bold"><?= money($laiLo); ?></span>
                <?php else: ?>
                  <span class="text-danger fw-bold">-<?= money(abs($laiLo)); ?></span>
                <?php endif; ?>
              </td>
              <td><?= e($paymentLabels[$row['hinhthucthanhtoan']] ?? $row['hinhthucthanhtoan']); ?></td>
              <td><?= e($row['ngayban'] ?? ''); ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (empty($soldRows)): ?>
            <tr>
              <td colspan="10">
                <div class="empty-state">
                  <div class="empty-icon"><i class="bi bi-bar-chart"></i></div>
                  <div>Không có xe đã bán trong tháng này</div>
                </div>
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
function formatMoneyText(value){
  const amount = Math.round(Number(value) || 0);
  const sign = amount < 0 ? '-' : '';
  const abs = Math.abs(amount);
  if (abs === 0) return '0';
  if (abs >= 1000 && abs % 1000 === 0) {
    const ty = Math.floor(abs / 1000000000);
    const trieu = Math.floor((abs % 1000000000) / 1000000);
    const nghin = Math.floor((abs % 1000000) / 1000);
    const parts = [];
    if (ty > 0) parts.push(ty + ' tỷ');
    if (trieu > 0) parts.push(trieu + ' triệu');
    if (nghin > 0) parts.push(nghin + ' nghìn');
    return sign + parts.join(' ');
  }
  return sign + new Intl.NumberFormat('vi-VN').format(abs) + ' đ';
}
document.addEventListener('DOMContentLoaded', function () {
  const inventory = document.getElementById('inventoryChart');
  if (inventory) {
    new Chart(inventory, {
      type: 'doughnut',
      data: {
        labels: <?= json_encode($chartLabels) ?>,
        datasets: [{
          data: <?= json_encode($chartValues) ?>,
          backgroundColor: ['#94a3b8', '#f59e0b', '#3b82f6', '#f97316', '#22c55e'],
          borderWidth: 0
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '62%',
        plugins: { legend: { position: 'bottom' } }
      }
    });
  }

  const sales6 = document.getElementById('sales6MonthChart');
  if (sales6) {
    new Chart(sales6, {
      data: {
        labels: <?= json_encode($labels6) ?>,
        datasets: [
          {
            type: 'bar',
            label: 'Doanh thu',
            data: <?= json_encode($revenue6) ?>,
            backgroundColor: 'rgba(59,130,246,.85)',
            borderRadius: 12,
            yAxisID: 'y'
          },
          {
            type: 'line',
            label: 'Số xe bán',
            data: <?= json_encode($count6) ?>,
            borderColor: '#16a34a',
            backgroundColor: '#16a34a',
            tension: .35,
            fill: false,
            pointRadius: 4,
            pointHoverRadius: 5,
            yAxisID: 'y1'
          }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: { legend: { position: 'bottom' } },
        scales: {
          y: {
            beginAtZero: true,
            ticks: {
              callback: (v) => formatMoneyText(v)
            }
          },
          y1: {
            beginAtZero: true,
            position: 'right',
            grid: { drawOnChartArea: false },
            ticks: { precision: 0 }
          }
        }
      }
    });
  }
});
</script>

<?php require_once __DIR__ . "/../partials/footer.php"; ?>
