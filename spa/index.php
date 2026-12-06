<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_perm('spa.xem');

$status = trim((string)($_GET['status'] ?? ''));
$kw = trim((string)($_GET['kw'] ?? ''));
$params = [];
$sql = "SELECT p.*, x.hangxe, x.dongxe, x.bienso, x.giamua_vao, x.tongchiphi_spa, d.tendoitac, n.hoten AS tennv,
               COALESCE(SUM(c.chiphi_thucte),0) AS tongchiphi_thucte, COUNT(c.machitietspa) AS so_hangmuc
        FROM phieuspa p
        JOIN xe x ON x.maxe = p.maxe
        LEFT JOIN doitac d ON d.madoitac = p.madoitac
        LEFT JOIN nhanvien n ON n.manhanvien = p.manhanvien
        LEFT JOIN chitietspa c ON c.maphieuspa = p.maphieuspa
        WHERE 1=1";
if ($status !== '') { $sql .= " AND p.trangthai=?"; $params[] = $status; }
if ($kw !== '') {
    $sql .= " AND (x.hangxe LIKE ? OR x.dongxe LIKE ? OR x.bienso LIKE ? OR d.tendoitac LIKE ?)";
    for ($i = 0; $i < 4; $i++) $params[] = "%{$kw}%";
}
$sql .= " GROUP BY p.maphieuspa ORDER BY p.maphieuspa DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$summary = $pdo->query("SELECT COUNT(*) total,
    COALESCE(SUM(trangthai='OPEN'),0) open_count,
    COALESCE(SUM(trangthai='IN_PROGRESS'),0) doing_count,
    COALESCE(SUM(trangthai='DONE'),0) done_count,
    COALESCE(SUM(trangthai='CANCEL'),0) cancel_count
    FROM phieuspa")->fetch();

$readyCars = $pdo->query("SELECT maxe, hangxe, dongxe, bienso, trangthai FROM xe WHERE trangthai IN ('NEW','SPA','READY') ORDER BY maxe DESC")->fetchAll();
$garages = $pdo->query("SELECT madoitac, tendoitac FROM doitac WHERE loai_doitac='gara' ORDER BY tendoitac ASC")->fetchAll();

$statusLabels = ['OPEN' => 'Mới mở', 'IN_PROGRESS' => 'Đang làm', 'DONE' => 'Hoàn tất', 'CANCEL' => 'Đã hủy'];
$statusClasses = ['OPEN' => 'status-new', 'IN_PROGRESS' => 'status-spa', 'DONE' => 'status-ready', 'CANCEL' => 'status-cancel'];
$title = 'Spa & sửa chữa';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <h1 class="page-title">Spa &amp; sửa chữa</h1>
  <?php if (can('spa.sua')): ?>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalQuickSpa"><i class="bi bi-plus-lg"></i>Tạo phiếu Spa</button>
  <?php endif; ?>
</div>

<div class="toolbar-strip">
  <nav class="nav tdc-tabs">
    <a class="nav-link <?= $status === '' ? 'active' : '' ?>" href="<?= url('spa/index.php') ?>">Tất cả <span class="cnt"><?= (int)$summary['total'] ?></span></a>
    <a class="nav-link <?= $status === 'OPEN' ? 'active' : '' ?>" href="?status=OPEN">Mới mở <span class="cnt"><?= (int)$summary['open_count'] ?></span></a>
    <a class="nav-link <?= $status === 'IN_PROGRESS' ? 'active' : '' ?>" href="?status=IN_PROGRESS">Đang làm <span class="cnt"><?= (int)$summary['doing_count'] ?></span></a>
    <a class="nav-link <?= $status === 'DONE' ? 'active' : '' ?>" href="?status=DONE">Hoàn tất <span class="cnt"><?= (int)$summary['done_count'] ?></span></a>
    <?php if ((int)$summary['cancel_count'] > 0): ?>
      <a class="nav-link <?= $status === 'CANCEL' ? 'active' : '' ?>" href="?status=CANCEL">Đã hủy <span class="cnt"><?= (int)$summary['cancel_count'] ?></span></a>
    <?php endif; ?>
  </nav>

  <form method="get" class="d-flex align-items-center gap-2">
    <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
    <div class="input-group input-group-sm" style="width:230px">
      <input class="form-control form-control-sm" name="kw" value="<?= e($kw) ?>" placeholder="Tìm xe, biển số, gara...">
      <button class="btn btn-sm btn-outline-secondary" type="submit"><i class="bi bi-search"></i></button>
    </div>
    <?php if ($kw !== ''): ?><a class="btn btn-sm btn-outline-secondary" href="<?= url('spa/index.php' . ($status !== '' ? '?status=' . urlencode($status) : '')) ?>"><i class="bi bi-x-lg"></i></a><?php endif; ?>
  </form>
</div>

<section class="panel p-0 overflow-hidden">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th>Mã phiếu</th>
          <th>Xe làm đẹp</th>
          <th>Gara thực hiện</th>
          <th>Ngày bắt đầu</th>
          <th class="text-center">Hạng mục</th>
          <th class="text-end">Dự kiến</th>
          <th class="text-end">Thực tế</th>
          <th>Trạng thái</th>
          <th class="text-end">Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
        <tr>
          <td><span class="doc-code"><?= e(doc_code('SPA', $r['maphieuspa'])) ?></span></td>
          <td>
            <div class="fw-bold"><?= can('xe.xem') ? '<a class="text-body" href="' . e(url('cars/view.php?id=' . (int)$r['maxe'])) . '">' . e($r['hangxe'] . ' ' . $r['dongxe']) . '</a>' : e($r['hangxe'] . ' ' . $r['dongxe']) ?></div>
            <div class="small text-muted"><?= e($r['bienso']) ?></div>
          </td>
          <td>
            <div><?= e($r['tendoitac'] ?: 'Chưa gán') ?></div>
            <div class="small text-muted">NV: <?= e($r['tennv'] ?: '—') ?></div>
          </td>
          <td class="small text-nowrap"><?= $r['ngaybatdau'] ? e(date('d/m/Y', strtotime($r['ngaybatdau']))) : '—' ?></td>
          <td class="text-center"><span class="badge bg-secondary-subtle text-body"><?= (int)$r['so_hangmuc'] ?></span></td>
          <td class="text-end text-muted"><?= e(money($r['tongchiphi_dukien'])) ?></td>
          <td class="text-end fw-bold"><?= e(money($r['tongchiphi_thucte'])) ?></td>
          <td>
            <span class="status-badge <?= e($statusClasses[$r['trangthai']] ?? 'status-new') ?>"><?= e($statusLabels[$r['trangthai']] ?? $r['trangthai']) ?></span>
            <?php if (in_array($r['trangthai'], ['OPEN','IN_PROGRESS'], true) && ($r['duyet_trangthai'] ?? 'KHONG_CAN') !== 'KHONG_CAN'): ?>
              <div class="mt-1"><span class="status-badge <?= e(spa_approval_classes()[$r['duyet_trangthai']] ?? 'status-new') ?>"><?= e(spa_approval_labels()[$r['duyet_trangthai']] ?? $r['duyet_trangthai']) ?></span></div>
            <?php endif; ?>
          </td>
          <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= url('spa/form.php?id=' . (int)$r['maphieuspa']) ?>">Mở phiếu</a></td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($rows)): ?>
          <tr><td colspan="9"><div class="empty-state"><div class="empty-icon mx-auto"><i class="bi bi-brush"></i></div>Chưa có phiếu Spa nào.</div></td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php if (can('spa.sua')): ?>
<div class="modal fade" id="modalQuickSpa" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="get" action="<?= url('spa/form.php') ?>" class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-brush text-primary me-2"></i>Mở phiếu Spa mới</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label">Chọn xe trong kho *</label>
            <select class="form-select" name="maxe" required>
              <option value="">-- Chọn xe --</option>
              <?php foreach ($readyCars as $x): ?>
                <option value="<?= (int)$x['maxe'] ?>"><?= e($x['hangxe'] . ' ' . $x['dongxe'] . ' (' . $x['bienso'] . ') · ' . (car_status_labels()[$x['trangthai']] ?? $x['trangthai'])) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label">Gara thực hiện</label>
            <select class="form-select" name="madoitac">
              <option value="">Mặc định / Nhập tên gara ở bước sau</option>
              <?php foreach ($garages as $g): ?><option value="<?= (int)$g['madoitac'] ?>"><?= e($g['tendoitac']) ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Đóng</button>
        <button class="btn btn-primary">Tiếp tục nhập hạng mục →</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
