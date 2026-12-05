<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_perm('xe.xem');

$canCost = can('xe.giavon');
$statusLabels = car_status_labels(); $statusClasses = car_status_classes();
$fStatus = (string)($_GET['trangthai'] ?? '');
$onlyOld = !empty($_GET['tonlau']);
$nguong = stock_old_threshold($pdo);
$all = stock_rows($pdo, $fStatus);
$rows = $onlyOld ? array_values(array_filter($all, fn($r) => $r['tuoi_ton'] !== null && (int)$r['tuoi_ton'] > $nguong)) : $all;

$totalCost = array_sum(array_map(fn($r) => (float)$r['giavon'], $rows));
$totalList = array_sum(array_map(fn($r) => (float)$r['giaban_dukien'], $rows));
$known = array_filter($rows, fn($r) => $r['tuoi_ton'] !== null);
$avgAge = $known ? array_sum(array_map(fn($r) => (int)$r['tuoi_ton'], $known)) / count($known) : null;
$oldCnt = count(array_filter($rows, fn($r) => $r['tuoi_ton'] !== null && (int)$r['tuoi_ton'] > $nguong));
$buckets = stock_buckets($rows);
$maxN = max(1, max(array_column($buckets, 'n')));

// Xuất CSV (cần quyền riêng bc.xuat) — cùng bộ lọc với màn hình; ghi nhật ký truy cập dữ liệu.
if (($_GET['export'] ?? '') === 'csv') {
  require_perm('bc.xuat');
  audit_log($pdo, 'XUAT_TON_KHO', 'xe', null, ['so_dong' => count($rows), 'trangthai' => $fStatus, 'tonlau' => $onlyOld]);
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="ton-kho-' . date('Ymd') . '.csv"');
  $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
  $safe = fn($v) => (is_string($v) && $v !== '' && strpos("=+-@\t\r", $v[0]) !== false) ? "'" . $v : $v;   // chống CSV injection
  $head = ['Biển số', 'Hãng', 'Dòng', 'Năm', 'Trạng thái', 'Ngày nhập', 'Tuổi tồn (ngày)'];
  if ($canCost) $head = array_merge($head, ['Giá vốn']);
  $head[] = 'Giá niêm yết'; if ($canCost) $head[] = 'Giá sàn';
  fputcsv($out, $head);
  foreach ($rows as $r) {
    $line = [$safe($r['bienso']), $safe($r['hangxe']), $safe($r['dongxe']), $r['namsanxuat'], $statusLabels[$r['trangthai']] ?? $r['trangthai'], $r['ngaynhap'] ?: '', $r['tuoi_ton'] ?? ''];
    if ($canCost) $line[] = (float)$r['giavon'];
    $line[] = (float)$r['giaban_dukien']; if ($canCost) $line[] = (float)$r['giasan'];
    fputcsv($out, $line);
  }
  exit;
}

$title = 'Tồn kho & tuổi tồn';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div><h1 class="page-title">Tồn kho &amp; tuổi tồn</h1>
    <p class="page-subtitle">Danh sách xe đang tồn (Mới nhập, Đang spa, Sẵn sàng bán, Đã cọc), số ngày tồn và cảnh báo tồn lâu (ngưỡng hiện hành: <b><?= (int)$nguong ?> ngày</b>).</p></div>
  <?php if (can('bc.xuat')): ?><a class="btn btn-outline-secondary" href="<?= url('inventory/index.php?' . http_build_query(array_filter(['trangthai' => $fStatus, 'tonlau' => $onlyOld ? 1 : null, 'export' => 'csv']))) ?>"><i class="bi bi-download"></i>Xuất CSV</a><?php endif; ?>
</div>

<form class="filter-bar row g-2 align-items-end" method="get">
  <div class="col-md-3"><label class="form-label">Trạng thái</label><select class="form-select" name="trangthai"><option value="">Tất cả xe tồn</option>
    <?php foreach (STOCK_STATUSES as $s): ?><option value="<?= e($s) ?>" <?= $fStatus === $s ? 'selected' : '' ?>><?= e($statusLabels[$s]) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><div class="form-check mt-4"><input class="form-check-input" type="checkbox" name="tonlau" value="1" id="tl" <?= $onlyOld ? 'checked' : '' ?>><label class="form-check-label" for="tl">Chỉ xe tồn lâu (&gt; <?= (int)$nguong ?> ngày)</label></div></div>
  <div class="col-md-2 d-grid"><button class="btn btn-outline-secondary">Lọc</button></div>
</form>

<div class="kpi-grid">
  <div class="kpi k-blue"><span class="kpi-ic"><i class="bi bi-car-front-fill"></i></span><span class="kpi-body"><span class="kpi-label d-block">Xe tồn kho</span><span class="kpi-value"><?= count($rows) ?></span></span></div>
  <?php if ($canCost): ?><div class="kpi k-green"><span class="kpi-ic"><i class="bi bi-safe2-fill"></i></span><span class="kpi-body"><span class="kpi-label d-block">Giá trị tồn (giá vốn)</span><span class="kpi-value"><?= e(money_compact($totalCost)) ?></span><span class="kpi-trend d-block"><?= e(money($totalCost)) ?></span></span></div><?php endif; ?>
  <div class="kpi k-cyan"><span class="kpi-ic"><i class="bi bi-tags-fill"></i></span><span class="kpi-body"><span class="kpi-label d-block">Tổng giá niêm yết</span><span class="kpi-value"><?= e(money_compact($totalList)) ?></span></span></div>
  <div class="kpi k-amber"><span class="kpi-ic"><i class="bi bi-hourglass-split"></i></span><span class="kpi-body"><span class="kpi-label d-block">Tuổi tồn trung bình</span><span class="kpi-value"><?= $avgAge === null ? '—' : number_format($avgAge, 0, ',', '.') ?><small>ngày</small></span></span></div>
  <div class="kpi k-red"><span class="kpi-ic"><i class="bi bi-exclamation-triangle-fill"></i></span><span class="kpi-body"><span class="kpi-label d-block">Xe tồn lâu</span><span class="kpi-value"><?= (int)$oldCnt ?><small>xe</small></span><span class="kpi-trend d-block">Quá <?= (int)$nguong ?> ngày</span></span></div>
</div>

<div class="dash-grid" style="grid-template-columns:minmax(0,1fr)">
  <section class="panel">
    <h3 class="panel-title"><i class="bi bi-bar-chart-steps text-primary"></i>Phân bố tuổi tồn</h3>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:6px 28px">
    <?php foreach ($buckets as $b): if ($b['n'] === 0 && $b['label'] === 'Chưa rõ ngày nhập') continue; ?>
      <div class="mb-3"><div class="d-flex justify-content-between small"><span><?= e($b['label']) ?></span><b><?= (int)$b['n'] ?> xe<?= $canCost ? ' · ' . e(money_compact($b['v'])) : '' ?></b></div>
        <div style="height:10px;border-radius:99px;background:var(--primary-soft);overflow:hidden"><div style="height:100%;width:<?= (int)round($b['n'] / $maxN * 100) ?>%;background:<?= $b['label'] === 'Trên 90 ngày' ? 'var(--red)' : 'linear-gradient(90deg,#2f7bff,#22d3ee)' ?>"></div></div></div>
    <?php endforeach; ?>
    </div>
  </section>
  <section class="panel">
    <h3 class="panel-title"><i class="bi bi-list-check text-primary"></i>Danh sách xe tồn</h3>
    <?php if ($rows): ?>
    <div class="table-responsive"><table class="table align-middle">
      <thead><tr><th>Xe</th><th>Biển số</th><th>Trạng thái</th><th>Ngày nhập</th><th class="text-end">Tuổi tồn</th><?php if ($canCost): ?><th class="text-end">Giá vốn</th><?php endif; ?><th class="text-end">Giá niêm yết</th><?php if ($canCost): ?><th class="text-end">Lãi tạm tính</th><?php endif; ?></tr></thead><tbody>
      <?php foreach ($rows as $r): $old = $r['tuoi_ton'] !== null && (int)$r['tuoi_ton'] > $nguong; ?>
        <tr><td><a href="<?= url('cars/view.php?id=' . (int)$r['maxe']) ?>"><b><?= e(car_title($r)) ?></b></a></td><td><?= e($r['bienso']) ?></td>
          <td><span class="status-badge <?= e($statusClasses[$r['trangthai']] ?? 'status-new') ?>"><?= e($statusLabels[$r['trangthai']] ?? $r['trangthai']) ?></span></td>
          <td class="small"><?php $nn = $r['ngay_nhap_lai'] ?: $r['ngaynhap']; echo $nn ? e(date('d/m/Y', strtotime($nn))) : '—'; ?><?= $r['ngay_nhap_lai'] ? '<div class="text-muted">nhập lại sau đảo đơn</div>' : '' ?></td>
          <td class="text-end <?= $old ? 'text-danger fw-bold' : '' ?>"><?= $r['tuoi_ton'] === null ? '—' : (int)$r['tuoi_ton'] . ' ngày' ?><?= $old ? ' <i class="bi bi-exclamation-triangle-fill"></i>' : '' ?></td>
          <?php if ($canCost): ?><td class="text-end"><?= e(money($r['giavon'])) ?></td><?php endif; ?>
          <td class="text-end"><?= (float)$r['giaban_dukien'] > 0 ? e(money($r['giaban_dukien'])) : '—' ?></td>
          <?php if ($canCost): $lai = (float)$r['giaban_dukien'] - (float)$r['giavon']; ?><td class="text-end <?= $lai < 0 ? 'text-danger' : 'text-success' ?>"><?= (float)$r['giaban_dukien'] > 0 ? e(money($lai)) : '—' ?></td><?php endif; ?></tr>
      <?php endforeach; ?></tbody>
      <?php if ($canCost): ?><tfoot><tr><th colspan="5" class="text-end">Tổng giá vốn xe tồn</th><th class="text-end"><?= e(money($totalCost)) ?></th><th colspan="2"></th></tr></tfoot><?php endif; ?>
    </table></div>
    <?php else: ?><div class="empty-state"><div class="empty-icon mx-auto"><i class="bi bi-box-seam"></i></div>Không có xe nào khớp bộ lọc.</div><?php endif; ?>
  </section>
</div>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
