<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/helpers.php";
require_perm('xe.xem');

$kw = trim((string)($_GET['kw'] ?? ''));
$range = trim((string)($_GET['gia'] ?? ''));
$max = trim((string)($_GET['max'] ?? '')); // giữ tương thích link cũ (nếu có)
$status = trim((string)($_GET['status'] ?? ''));

$where = "WHERE 1=1";
$params = [];
if ($kw !== '') {
  $where .= " AND (hangxe LIKE ? OR dongxe LIKE ? OR bienso LIKE ?)";
  $params[] = "%{$kw}%"; $params[] = "%{$kw}%"; $params[] = "%{$kw}%";
}
if ($range === 'duoi500') { $where .= " AND giaban_dukien > 0 AND giaban_dukien < 500000000"; }
elseif ($range === '500_1ty') { $where .= " AND giaban_dukien >= 500000000 AND giaban_dukien <= 1000000000"; }
elseif ($range === '1_2ty') { $where .= " AND giaban_dukien > 1000000000 AND giaban_dukien <= 2000000000"; }
elseif ($range === 'tren2ty') { $where .= " AND giaban_dukien > 2000000000"; }
elseif ($max !== '' && is_numeric($max)) { $where .= " AND giaban_dukien <= ?"; $params[] = (float)$max; }

if ($status === 'STOCK_PREP') {
  $where .= " AND trangthai IN ('NEW','SPA')";
} elseif ($status === 'PRE') {
  $where .= " AND trangthai IN ('PROPOSED','BUYING')";
} elseif ($status !== '') {
  $where .= " AND trangthai = ?";
  $params[] = $status;
}
$cntSt = $pdo->prepare("SELECT COUNT(*) FROM xe $where");
$cntSt->execute($params);
$pg = paginate_info((int)$cntSt->fetchColumn(), 24);

$stmt = $pdo->prepare("SELECT * FROM xe $where ORDER BY maxe DESC LIMIT " . (int)$pg['per'] . " OFFSET " . (int)$pg['offset']);
$stmt->execute($params);
$cars = $stmt->fetchAll();

$summary = $pdo->query("SELECT COUNT(*) AS total,
                               COALESCE(SUM(trangthai='READY'),0) AS ready_count,
                               COALESCE(SUM(trangthai='DEPOSITED'),0) AS deposited_count,
                               COALESCE(SUM(trangthai='SOLD'),0) AS sold_count,
                               COALESCE(SUM(trangthai IN ('PROPOSED','BUYING')),0) AS pre_count,
                               COALESCE(SUM(trangthai IN ('NEW','SPA')),0) AS stock_count
                        FROM xe")->fetch();
$statusLabels = car_status_labels();
$statusClasses = car_status_classes();
$statusIcons = car_status_icons();
$canCost = can('xe.giavon');

$tabUrl = function (string $st) use ($kw, $range): string {
  $q = array_filter(['status' => $st !== '' ? $st : null, 'kw' => $kw !== '' ? $kw : null, 'gia' => $range !== '' ? $range : null]);
  return url('cars/index.php' . ($q ? '?' . http_build_query($q) : ''));
};

$title = 'Kho xe';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <h1 class="page-title">Kho xe</h1>
  <div class="d-flex align-items-center gap-2 flex-wrap">
    <div class="view-switch" role="group" aria-label="Chế độ xem">
      <button type="button" id="btnViewTable" class="active" title="Xem dạng bảng gọn"><i class="bi bi-list-ul me-1"></i>Bảng</button>
      <button type="button" id="btnViewGrid" title="Xem dạng thẻ ảnh"><i class="bi bi-grid-3x3-gap-fill me-1"></i>Thẻ ảnh</button>
    </div>
    <?php if (can('mua.tao')): ?><a class="btn btn-primary" href="<?= url('purchases/form.php') ?>"><i class="bi bi-clipboard-check"></i>Đề xuất mua</a><?php endif; ?>
    <?php if (can('xe.nhaptructiep')): ?><a class="btn btn-outline-secondary" href="<?= url('cars/form.php') ?>"><i class="bi bi-plus-lg"></i>Nhập xe tồn</a><?php endif; ?>
  </div>
</div>

<!-- Thanh công cụ gọn trên 1 hàng: Tab trạng thái có số lượng + Lọc nhanh -->
<div class="toolbar-strip">
  <nav class="nav tdc-tabs">
    <a class="nav-link <?= $status === '' ? 'active' : '' ?>" href="<?= e($tabUrl('')) ?>">Tất cả <span class="cnt"><?= (int)$summary['total'] ?></span></a>
    <a class="nav-link <?= $status === 'READY' ? 'active' : '' ?>" href="<?= e($tabUrl('READY')) ?>">Sẵn sàng bán <span class="cnt"><?= (int)$summary['ready_count'] ?></span></a>
    <a class="nav-link <?= $status === 'DEPOSITED' ? 'active' : '' ?>" href="<?= e($tabUrl('DEPOSITED')) ?>">Đang cọc <span class="cnt"><?= (int)$summary['deposited_count'] ?></span></a>
    <a class="nav-link <?= in_array($status, ['STOCK_PREP','NEW','SPA'], true) ? 'active' : '' ?>" href="<?= e($tabUrl('STOCK_PREP')) ?>">Mới nhập / Spa <span class="cnt"><?= (int)$summary['stock_count'] ?></span></a>
    <?php if ((int)$summary['pre_count'] > 0): ?>
      <a class="nav-link <?= in_array($status, ['PRE','PROPOSED','BUYING'], true) ? 'active' : '' ?>" href="<?= e($tabUrl('PRE')) ?>">Chờ thu mua <span class="cnt"><?= (int)$summary['pre_count'] ?></span></a>
    <?php endif; ?>
    <a class="nav-link <?= $status === 'SOLD' ? 'active' : '' ?>" href="<?= e($tabUrl('SOLD')) ?>">Đã bán <span class="cnt"><?= (int)$summary['sold_count'] ?></span></a>
  </nav>

  <form method="get" class="d-flex align-items-center gap-2 flex-wrap">
    <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
    <select class="form-select form-select-sm" name="gia" style="width:155px" onchange="this.form.submit()">
      <option value="">Mọi mức giá</option>
      <option value="duoi500" <?= $range === 'duoi500' ? 'selected' : '' ?>>Dưới 500 triệu</option>
      <option value="500_1ty" <?= $range === '500_1ty' ? 'selected' : '' ?>>500 tr – 1 tỷ</option>
      <option value="1_2ty" <?= $range === '1_2ty' ? 'selected' : '' ?>>1 tỷ – 2 tỷ</option>
      <option value="tren2ty" <?= $range === 'tren2ty' ? 'selected' : '' ?>>Trên 2 tỷ</option>
    </select>
    <div class="input-group input-group-sm" style="width:210px">
      <input class="form-control form-control-sm" name="kw" value="<?= e($kw) ?>" placeholder="Hãng, dòng, biển số...">
      <button class="btn btn-sm btn-outline-secondary" type="submit"><i class="bi bi-search"></i></button>
    </div>
    <?php if ($kw !== '' || $range !== '' || $max !== ''): ?>
      <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('cars/index.php' . ($status !== '' ? '?status=' . urlencode($status) : ''))) ?>" title="Xóa lọc"><i class="bi bi-x-lg"></i></a>
    <?php endif; ?>
  </form>
</div>

<?php if (!empty($cars)): ?>
  <!-- Chế độ 1: Bảng gọn (hiển thị nhiều xe trên 1 màn hình) -->
  <section class="panel p-0 overflow-hidden" id="carTableView">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead>
          <tr>
            <th style="width:68px">Ảnh</th>
            <th>Đầu xe</th>
            <th>Biển số</th>
            <th>Năm · ODO</th>
            <?php if ($canCost): ?><th class="text-end">Giá vốn</th><?php endif; ?>
            <th class="text-end">Giá niêm yết</th>
            <th>Trạng thái</th>
            <th class="text-end">Thao tác</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($cars as $c): ?>
          <tr>
            <td>
              <a href="<?= url('cars/view.php?id=' . (int)$c['maxe']) ?>">
                <img class="car-thumb-xs" src="<?= e(get_car_image($c)) ?>" alt="<?= e(trim($c['hangxe'] . ' ' . $c['dongxe'])) ?>" loading="lazy">
              </a>
            </td>
            <td>
              <a class="fw-bold text-body" href="<?= url('cars/view.php?id=' . (int)$c['maxe']) ?>"><?= e(trim($c['hangxe'] . ' ' . $c['dongxe'])) ?></a>
              <?php if (!empty($c['phien_ban'])): ?><span class="text-muted small">· <?= e($c['phien_ban']) ?></span><?php endif; ?>
              <div class="small text-muted"><span class="doc-code py-0 px-1" style="font-size:.68rem"><?= e(doc_code('XE', $c['maxe'])) ?></span><?= $c['mausac'] ? ' · Màu ' . e($c['mausac']) : '' ?></div>
            </td>
            <td class="fw-semibold text-nowrap"><?= e($c['bienso']) ?></td>
            <td class="small text-nowrap"><?= e($c['namsanxuat']) ?> · <?= number_format((int)$c['odo'], 0, ',', '.') ?> km</td>
            <?php if ($canCost): ?>
              <td class="text-end text-muted text-nowrap"><?= !in_array($c['trangthai'], ['PROPOSED','BUYING','REJECTED'], true) ? e(money($c['giavon'])) : '—' ?></td>
            <?php endif; ?>
            <td class="text-end fw-bold text-primary text-nowrap"><?= (float)$c['giaban_dukien'] > 0 ? e(money($c['giaban_dukien'])) : '<span class="text-muted fw-normal">Chưa đặt</span>' ?></td>
            <td>
              <span class="status-badge <?= e($statusClasses[$c['trangthai']] ?? 'status-new') ?>">
                <i class="bi <?= e($statusIcons[$c['trangthai']] ?? 'bi-circle') ?>"></i><?= e($statusLabels[$c['trangthai']] ?? $c['trangthai']) ?>
              </span>
            </td>
            <td class="text-end text-nowrap">
              <?php if (can('gd.coc') && $c['trangthai'] === 'READY'): ?>
                <a class="btn btn-sm btn-primary" href="<?= url('transactions/index.php?maxe=' . (int)$c['maxe'] . '#deposit-form') ?>" title="Nhận đặt cọc">Cọc</a>
              <?php elseif (can('gd.ban') && $c['trangthai'] === 'DEPOSITED'): ?>
                <a class="btn btn-sm btn-success" href="<?= url('transactions/index.php?loc_xe=' . (int)$c['maxe'] . '&tab=coc') ?>" title="Chốt bán xe đang cọc">Chốt bán</a>
              <?php elseif (can('mua.xem') && in_array($c['trangthai'], ['PROPOSED','BUYING'], true)): ?>
                <a class="btn btn-sm btn-outline-primary" href="<?= url('purchases/index.php?maxe=' . (int)$c['maxe']) ?>" title="Xem đề xuất thu mua">Thu mua</a>
              <?php endif; ?>
              <a class="btn btn-sm btn-outline-secondary" href="<?= url('cars/view.php?id=' . (int)$c['maxe']) ?>" title="Xem chi tiết"><i class="bi bi-eye"></i></a>
              <?php if (can('xe.sua')): ?><a class="btn btn-sm btn-outline-secondary" href="<?= url('cars/form.php?id=' . (int)$c['maxe']) ?>" title="Sửa"><i class="bi bi-pencil"></i></a><?php endif; ?>
              <?php if (can('spa.sua') && !in_array($c['trangthai'], ['DEPOSITED','SOLD'], true)): ?>
                <a class="btn btn-sm btn-outline-secondary" href="<?= url('spa/form.php?maxe=' . (int)$c['maxe']) ?>" title="Phiếu Spa"><i class="bi bi-brush"></i></a>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <!-- Chế độ 2: Lưới Thẻ ảnh (4 cột gọn gàng khi cho khách xem) -->
  <div class="car-listings d-none" id="carGridView">
    <?php foreach ($cars as $c): ?>
      <article class="car-list-card">
        <div class="car-list-media">
          <a href="<?= url('cars/view.php?id=' . (int)$c['maxe']) ?>">
            <img class="car-list-image" src="<?= e(get_car_image($c)) ?>" alt="<?= e(trim($c['hangxe'] . ' ' . $c['dongxe'])) ?>" loading="lazy">
          </a>
        </div>
        <div class="car-list-main">
          <div class="car-list-topline">
            <span class="doc-code py-0 px-1" style="font-size:.68rem"><?= e(doc_code('XE', $c['maxe'])) ?></span>
            <span class="car-list-biense"><?= e($c['bienso']) ?></span>
          </div>
          <h2 class="car-list-title"><a href="<?= url('cars/view.php?id=' . (int)$c['maxe']) ?>"><?= e(trim($c['hangxe'] . ' ' . $c['dongxe'])) ?></a></h2>
          <div class="car-list-meta">
            <span><?= e($c['namsanxuat']) ?></span>
            <span>· <?= number_format((int)$c['odo'], 0, ',', '.') ?> km</span>
            <?php if ($c['mausac']): ?><span>· <?= e($c['mausac']) ?></span><?php endif; ?>
          </div>
        </div>
        <div class="car-list-side">
          <div class="car-list-price"><?= (float)$c['giaban_dukien'] > 0 ? e(money($c['giaban_dukien'])) : '<span class="text-muted small">Chưa định giá</span>' ?></div>
          <div class="car-list-status">
            <span class="status-badge <?= e($statusClasses[$c['trangthai']] ?? 'status-new') ?>"><?= e($statusLabels[$c['trangthai']] ?? $c['trangthai']) ?></span>
          </div>
          <div class="car-list-actions">
            <a class="btn btn-sm btn-outline-secondary" href="<?= url('cars/view.php?id=' . (int)$c['maxe']) ?>"><i class="bi bi-eye"></i> Chi tiết</a>
            <?php if (can('gd.coc') && $c['trangthai'] === 'READY'): ?>
              <a class="btn btn-sm btn-primary" href="<?= url('transactions/index.php?maxe=' . (int)$c['maxe'] . '#deposit-form') ?>">Nhận cọc</a>
            <?php elseif (can('gd.ban') && $c['trangthai'] === 'DEPOSITED'): ?>
              <a class="btn btn-sm btn-success" href="<?= url('transactions/index.php?loc_xe=' . (int)$c['maxe'] . '&tab=coc') ?>">Chốt bán</a>
            <?php endif; ?>
            <?php if (can('xe.sua')): ?><a class="btn btn-sm btn-outline-secondary" href="<?= url('cars/form.php?id=' . (int)$c['maxe']) ?>" title="Sửa"><i class="bi bi-pencil"></i></a><?php endif; ?>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
  <?php if ($pg['pages'] > 1): ?><div class="panel p-0 mt-2 overflow-hidden"><?= render_pagination($pg) ?></div><?php endif; ?>
<?php else: ?>
  <div class="empty-state">
    <div class="empty-icon mx-auto"><i class="bi bi-car-front"></i></div>
    <div>Không có xe nào khớp bộ lọc hiện tại.</div>
  </div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var tbl = document.getElementById('carTableView');
  var grd = document.getElementById('carGridView');
  var bTbl = document.getElementById('btnViewTable');
  var bGrd = document.getElementById('btnViewGrid');
  function setMode(m) {
    if (!tbl || !grd) return;
    var isGrid = (m === 'grid');
    tbl.classList.toggle('d-none', isGrid);
    grd.classList.toggle('d-none', !isGrid);
    if (bTbl) bTbl.classList.toggle('active', !isGrid);
    if (bGrd) bGrd.classList.toggle('active', isGrid);
    try { localStorage.setItem('tdc-car-view', m); } catch (e) {}
  }
  var saved = 'table';
  try { saved = localStorage.getItem('tdc-car-view') || 'table'; } catch (e) {}
  setMode(saved === 'grid' ? 'grid' : 'table');
  if (bTbl) bTbl.addEventListener('click', function () { setMode('table'); });
  if (bGrd) bGrd.addEventListener('click', function () { setMode('grid'); });
});
</script>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
