<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/showroom_plus.php';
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
$expiringDocs = can('giayto.xem') ? docs_expiring_rows($pdo, 30) : [];
$docLabels = giayto_loai();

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

<div class="toolbar-strip">
  <nav class="nav tdc-tabs">
    <a class="nav-link <?= ($fStatus === '' && !$onlyOld) ? 'active' : '' ?>" href="<?= url('inventory/index.php') ?>">Tất cả xe tồn</a>
    <?php foreach (STOCK_STATUSES as $s): ?>
      <a class="nav-link <?= ($fStatus === $s && !$onlyOld) ? 'active' : '' ?>" href="<?= url('inventory/index.php?trangthai=' . urlencode($s)) ?>"><?= e($statusLabels[$s]) ?></a>
    <?php endforeach; ?>
    <a class="nav-link <?= $onlyOld ? 'active' : '' ?>" href="<?= url('inventory/index.php?tonlau=1') ?>"><i class="bi bi-exclamation-triangle"></i>Tồn lâu (&gt; <?= (int)$nguong ?> ngày)</a>
  </nav>
</div>

<?php
$expiringByCar = [];
foreach ($expiringDocs as $ed) $expiringByCar[(int)$ed['maxe']][] = $ed;
?>
<div class="kpi-grid">
  <div class="kpi k-blue"><span class="kpi-ic"><i class="bi bi-car-front-fill"></i></span><span class="kpi-body"><span class="kpi-label d-block">Xe tồn kho</span><span class="kpi-value"><?= count($rows) ?><small>xe</small></span><span class="kpi-trend d-block">Tuổi tồn TB: <?= $avgAge === null ? '—' : number_format($avgAge, 0, ',', '.') . ' ngày' ?></span></span></div>
  <?php if ($canCost): ?><div class="kpi k-green"><span class="kpi-ic"><i class="bi bi-safe2-fill"></i></span><span class="kpi-body"><span class="kpi-label d-block">Vốn xe tồn</span><span class="kpi-value"><?= e(money_compact($totalCost)) ?></span></span></div><?php endif; ?>
  <div class="kpi k-cyan"><span class="kpi-ic"><i class="bi bi-tags-fill"></i></span><span class="kpi-body"><span class="kpi-label d-block">Tổng giá niêm yết</span><span class="kpi-value"><?= e(money_compact($totalList)) ?></span></span></div>
  <div class="kpi <?= $oldCnt ? 'k-red' : 'k-green' ?>"><span class="kpi-ic"><i class="bi bi-exclamation-triangle-fill"></i></span><span class="kpi-body"><span class="kpi-label d-block">Xe tồn lâu</span><span class="kpi-value"><?= (int)$oldCnt ?><small>xe</small></span><span class="kpi-trend d-block">Quá <?= (int)$nguong ?> ngày</span></span></div>
</div>

<section class="panel p-0 overflow-hidden">
  <?php if ($rows): ?>
  <div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Xe tồn kho</th><th>Biển số</th><th>Trạng thái</th><th>Ngày nhập</th><th class="text-end">Tuổi tồn</th><?php if ($canCost): ?><th class="text-end">Giá vốn</th><?php endif; ?><th class="text-end">Giá niêm yết</th><?php if ($canCost): ?><th class="text-end">Lãi tạm tính</th><?php endif; ?><th class="text-end">Thao tác</th></tr></thead><tbody>
    <?php foreach ($rows as $r): $old = $r['tuoi_ton'] !== null && (int)$r['tuoi_ton'] > $nguong; $expC = $expiringByCar[(int)$r['maxe']] ?? []; ?>
      <tr>
        <td>
          <a class="fw-bold text-body" href="<?= url('cars/view.php?id=' . (int)$r['maxe']) ?>"><?= e(car_title($r)) ?></a>
          <?php if ($expC): $left = (int)$expC[0]['con_ngay']; ?>
            <a class="status-badge <?= $left < 0 ? 'status-cancel' : 'status-deposited' ?> ms-1" href="<?= url('cars/documents.php?id=' . (int)$r['maxe']) ?>"><i class="bi bi-shield-exclamation"></i><?= $left < 0 ? ('Giấy tờ quá hạn ' . abs($left) . 'd') : ('Giấy tờ còn ' . $left . ' ngày') ?></a>
          <?php endif; ?>
        </td>
        <td class="text-nowrap"><?= e($r['bienso']) ?></td>
        <td><span class="status-badge <?= e($statusClasses[$r['trangthai']] ?? 'status-new') ?>"><?= e($statusLabels[$r['trangthai']] ?? $r['trangthai']) ?></span></td>
        <td class="small text-nowrap"><?php $nn = $r['ngay_nhap_lai'] ?: $r['ngaynhap']; echo $nn ? e(date('d/m/Y', strtotime($nn))) : '—'; ?><?= $r['ngay_nhap_lai'] ? '<div class="text-muted">nhập lại</div>' : '' ?></td>
        <td class="text-end text-nowrap <?= $old ? 'text-danger fw-bold' : '' ?>"><?= $r['tuoi_ton'] === null ? '—' : (int)$r['tuoi_ton'] . ' ngày' ?><?= $old ? ' <i class="bi bi-exclamation-triangle-fill"></i>' : '' ?></td>
        <?php if ($canCost): ?><td class="text-end text-nowrap text-muted"><?= e(money($r['giavon'])) ?></td><?php endif; ?>
        <td class="text-end text-nowrap fw-bold text-primary"><?= (float)$r['giaban_dukien'] > 0 ? e(money($r['giaban_dukien'])) : '—' ?></td>
        <?php if ($canCost): $lai = (float)$r['giaban_dukien'] - (float)$r['giavon']; ?><td class="text-end text-nowrap <?= $lai < 0 ? 'text-danger' : 'text-success' ?>"><?= (float)$r['giaban_dukien'] > 0 ? e(money($lai)) : '—' ?></td><?php endif; ?>
        <td class="text-end text-nowrap">
          <?php if (can('gd.coc') && $r['trangthai'] === 'READY'): ?>
            <a class="btn btn-sm btn-outline-primary" href="<?= url('transactions/index.php?maxe=' . (int)$r['maxe'] . '#deposit-form') ?>" title="Nhận đặt cọc">Cọc</a>
          <?php elseif ($r['trangthai'] === 'NEW' && can('giayto.xem')): ?>
            <a class="btn btn-sm btn-outline-secondary" href="<?= url('cars/documents.php?id=' . (int)$r['maxe']) ?>" title="Hồ sơ giấy tờ">Giấy tờ</a>
          <?php endif; ?>
          <?php if (can('gia.sua')): ?>
            <a class="btn btn-sm <?= $old ? 'btn-warning' : 'btn-outline-secondary' ?>" href="<?= url('cars/view.php?id=' . (int)$r['maxe'] . '#open-price') ?>" title="Điều chỉnh giá bán"><i class="bi bi-tags"></i></a>
          <?php else: ?>
            <a class="btn btn-sm btn-outline-secondary" href="<?= url('cars/view.php?id=' . (int)$r['maxe']) ?>" title="Chi tiết xe"><i class="bi bi-eye"></i></a>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?></tbody>
    <?php if ($canCost): ?><tfoot><tr><th colspan="5" class="text-end">Tổng vốn xe tồn</th><th class="text-end text-nowrap"><?= e(money($totalCost)) ?></th><th colspan="3"></th></tr></tfoot><?php endif; ?>
  </table></div>
  <?php else: ?><div class="empty-state"><div class="empty-icon mx-auto"><i class="bi bi-box-seam"></i></div>Không có xe nào khớp bộ lọc.</div><?php endif; ?>
</section>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
