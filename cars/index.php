<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/helpers.php";
require_perm('xe.xem');

$kw = trim($_GET['kw'] ?? '');
$max = trim($_GET['max'] ?? '');
$status = trim($_GET['status'] ?? '');

$sql = "SELECT * FROM xe WHERE 1=1";
$params = [];
if ($kw !== '') { $sql .= " AND (hangxe LIKE ? OR dongxe LIKE ? OR bienso LIKE ?)"; $params[] = "%{$kw}%"; $params[] = "%{$kw}%"; $params[] = "%{$kw}%"; }
if ($max !== '' && is_numeric($max)) { $sql .= " AND giaban_dukien <= ?"; $params[] = (float)$max; }
if ($status !== '') { $sql .= " AND trangthai = ?"; $params[] = $status; }
$sql .= " ORDER BY maxe DESC";
$stmt = $pdo->prepare($sql); $stmt->execute($params); $cars = $stmt->fetchAll();

$summary = $pdo->query("SELECT COUNT(*) AS total, SUM(trangthai='READY') AS ready_count, SUM(trangthai='DEPOSITED') AS deposited_count, SUM(trangthai='SOLD') AS sold_count,
                               SUM(trangthai IN ('PROPOSED','BUYING')) AS pre_count, SUM(trangthai IN ('NEW','SPA')) AS stock_count FROM xe")->fetch();
$statusLabels = car_status_labels();
$statusClasses = car_status_classes();
$statusIcons = car_status_icons();
$title = 'Quản lý xe'; require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-header">
  <div><h1 class="page-title">Quản lý xe</h1><p class="page-subtitle">Theo dõi tồn kho, hình ảnh, trạng thái và thông tin tài chính của từng đầu xe.</p></div>
</div>
<form class="row g-3 filter-bar" method="get">
  <div class="col-lg-5"><label class="form-label">Từ khóa</label><input class="form-control" name="kw" value="<?= e($kw) ?>" placeholder="Tìm theo hãng / dòng / biển số"></div>
  <div class="col-lg-3"><label class="form-label">Giá bán dự kiến tối đa</label><input class="form-control" name="max" value="<?= e($max) ?>" placeholder="VD: 1000000000"></div>
  <div class="col-lg-3"><label class="form-label">Trạng thái</label><select class="form-select" name="status"><option value="">Tất cả trạng thái</option><?php foreach (car_status_labels() as $k=>$v): ?><option value="<?= $k ?>" <?= $status===$k?'selected':''; ?>><?= $v ?></option><?php endforeach; ?></select></div>
  <div class="col-lg-1 d-grid align-self-end"><button class="btn btn-outline-secondary">Lọc</button></div>
</form>
<div class="quick-grid quick-grid-five compact-summary-row">
  <div class="stat-tile"><small>Tổng đầu xe</small><b><?= (int)($summary['total'] ?? 0) ?></b></div>
  <?php if ((int)($summary['pre_count'] ?? 0) > 0): ?><a class="stat-tile" href="<?= url('cars/index.php?status=PROPOSED') ?>" title="Xe đang trong luồng thu mua, chưa vào kho"><small>Chưa vào kho (đề xuất/chờ mua)</small><b><?= (int)$summary['pre_count'] ?></b></a><?php endif; ?>
  <a class="stat-tile" href="<?= url('cars/index.php?status=NEW') ?>" title="Đã nhập kho, chưa đưa lên bán"><small>Mới nhập / Đang spa</small><b><?= (int)($summary['stock_count'] ?? 0) ?></b></a>
  <div class="stat-tile"><small>Sẵn sàng bán</small><b><?= (int)($summary['ready_count'] ?? 0) ?></b></div>
  <div class="stat-tile"><small>Đã cọc</small><b><?= (int)($summary['deposited_count'] ?? 0) ?></b></div>
  <div class="stat-tile"><small>Đã bán</small><b><?= (int)($summary['sold_count'] ?? 0) ?></b></div>
  <?php if (can('xe.nhaptructiep')): ?><a class="stat-tile stat-action-tile" href="<?= url('cars/form.php') ?>" title="Chỉ dùng để nhập xe tồn có sẵn"><span><i class="bi bi-plus-lg me-2"></i>Nhập xe tồn</span></a><?php endif; ?>
      <?php if (can('mua.tao')): ?><a class="stat-tile stat-action-tile" href="<?= url('purchases/form.php') ?>" title="Xe mới mua: lập đề xuất, kiểm định, duyệt"><span><i class="bi bi-clipboard-check me-2"></i>Đề xuất mua xe</span></a><?php endif; ?>
</div>
<?php if ((int)($summary['pre_count'] ?? 0) > 0 && (int)($summary['ready_count'] ?? 0) === 0): ?>
<div class="alert alert-info"><b>Vì sao chưa có xe "Sẵn sàng bán"?</b> Có <?= (int)$summary['pre_count'] ?> xe đang ở trạng thái <i>Đề xuất mua / Chờ mua</i> — xe chỉ vào kho (<i>Mới nhập</i>) sau khi <b>hoàn tất thu mua</b>, rồi bấm <b>Đưa lên bán</b> trong trang chi tiết xe. Các xe này chưa lọc được "Sẵn sàng bán" và chưa chọn được khi tạo phiếu spa.
  Xe đã có sẵn trong showroom thì dùng <b>Nhập xe tồn</b> để vào kho ngay (trạng thái Mới nhập).</div>
<?php endif; ?>
<div class="car-list-wrap">
  <?php if (!empty($cars)): ?>
    <div class="car-listings">
      <?php foreach ($cars as $c): ?>
        <article class="car-list-card">
          <div class="car-list-media">
            <a href="<?= url('cars/view.php?id='.(int)$c['maxe']) ?>">
              <img class="car-list-image" src="<?= e(get_car_image($c)) ?>" alt="<?= e(trim($c['hangxe'].' '.$c['dongxe'])) ?>">
            </a>
          </div>
          <div class="car-list-main">
            <div class="car-list-topline">
              <div class="car-list-id">Mã xe <?= (int)$c['maxe']; ?></div>
              <div class="car-list-biense">Biển số: <?= e($c['bienso']) ?></div>
            </div>
            <h2 class="car-list-title">
              <a href="<?= url('cars/view.php?id='.(int)$c['maxe']) ?>"><?= e(trim($c['hangxe'].' '.$c['dongxe'])) ?></a>
            </h2>
            <div class="car-list-color">Màu: <?= e($c['mausac'] ?: 'Chưa cập nhật') ?></div>
            <div class="car-list-meta">
              <span><strong>Năm:</strong> <?= e($c['namsanxuat']) ?></span>
              <span><strong>ODO:</strong> <?= number_format((int)$c['odo'], 0, ',', '.') ?> km</span>
              <?php if (can('xe.giavon') && !in_array($c['trangthai'], ['PROPOSED', 'BUYING', 'REJECTED'], true)): ?><span><strong>Giá vốn:</strong> <?= money($c['giavon']) ?></span><?php endif; ?>
              <span><strong>Giá bán DK:</strong> <?= (float)$c['giaban_dukien'] > 0 ? money($c['giaban_dukien']) : 'Chưa định giá' ?></span>
            </div>
          </div>
          <div class="car-list-side">
            <div class="car-list-price"><?= (float)$c['giaban_dukien'] > 0 ? money($c['giaban_dukien']) : '<span class="text-muted" style="font-size:.9rem;font-weight:600">Chưa định giá</span>' ?></div>
            <div class="car-list-status">
              <span class="status-badge <?= $statusClasses[$c['trangthai']] ?? 'status-new' ?>">
                <i class="bi <?= $statusIcons[$c['trangthai']] ?? 'bi-circle' ?>"></i><?= e($statusLabels[$c['trangthai']] ?? $c['trangthai']) ?>
              </span>
            </div>
            <div class="car-list-actions">
              <a class="btn btn-sm btn-outline-dark" href="<?= url('cars/view.php?id='.(int)$c['maxe']) ?>" title="Xem"><i class="bi bi-eye"></i></a>
              <?php if (can('xe.sua')): ?><a class="btn btn-sm btn-outline-secondary" href="<?= url('cars/form.php?id='.(int)$c['maxe']) ?>" title="Chỉnh sửa"><i class="bi bi-pencil-square"></i></a><?php endif; ?>
              <?php if (can('spa.sua') && !in_array($c['trangthai'], ['DEPOSITED','SOLD'], true)): ?>
                <a class="btn btn-sm btn-outline-primary" href="<?= url('spa/form.php?maxe='.(int)$c['maxe']) ?>" title="Spa xe"><i class="bi bi-brush"></i></a>
              <?php endif; ?>
              <?php if (can('xe.xoa')): ?><form method="post" action="<?= url('cars/delete.php') ?>" style="display:inline" onsubmit="return confirm('Xóa xe này? Chỉ xóa được xe chưa phát sinh nghiệp vụ.')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['maxe'] ?>"><button class="btn btn-sm btn-outline-danger" title="Xóa"><i class="bi bi-trash3"></i></button></form><?php endif; ?>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="table-responsive"><div class="empty-state"><div class="empty-icon"><i class="bi bi-car-front"></i></div><div>Chưa có xe nào phù hợp bộ lọc.</div>
      <?php $byStatus = $pdo->query("SELECT trangthai, COUNT(*) n FROM xe GROUP BY trangthai ORDER BY n DESC")->fetchAll(PDO::FETCH_KEY_PAIR); ?>
      <?php if ($byStatus): ?><div class="small text-muted mt-2">Hiện trong hệ thống: <?= e(implode(' · ', array_map(fn($k, $n) => (($statusLabels[$k] ?? ('Trạng thái lạ: ' . $k)) . ' ' . (int)$n), array_keys($byStatus), $byStatus))) ?>.
        <?php if (array_diff(array_keys($byStatus), array_keys($statusLabels))): ?><br><b class="text-warning">Có xe mang trạng thái không hợp lệ — hãy báo quản trị hệ thống để chuẩn hóa dữ liệu.</b><?php endif; ?></div>
      <?php else: ?><div class="small text-muted mt-2">Hệ thống chưa có xe nào. Hãy <a href="<?= url('purchases/form.php') ?>">đề xuất mua xe</a> hoặc nhập xe tồn.</div><?php endif; ?></div></div>
  <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>