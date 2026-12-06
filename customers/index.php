<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/helpers.php";
require_once __DIR__ . "/../config/showroom_plus.php";
require_perm('kh.xem');

$kw = trim((string)($_GET['kw'] ?? ''));
$filter = (string)($_GET['filter'] ?? '');
$meNv = get_current_employee_id($pdo);

$fromSql = "FROM khachhang k LEFT JOIN nhanvien n ON n.manhanvien = k.nhanvien_phutrach WHERE 1=1";
$params = [];
if ($kw !== '') {
  $fromSql .= " AND (k.hoten LIKE ? OR k.sodienthoai LIKE ? OR k.socccd LIKE ? OR k.nhucau LIKE ?)";
  $params = ["%{$kw}%", "%{$kw}%", "%{$kw}%", "%{$kw}%"];
}
if ($filter === 'mine' && $meNv > 0) {
  $fromSql .= " AND k.nhanvien_phutrach = ?";
  $params[] = $meNv;
} elseif ($filter === 'hen') {
  $fromSql .= " AND EXISTS (SELECT 1 FROM lichhen_khach lh WHERE lh.makhachhang = k.makhachhang AND lh.trangthai = 'CHO_HEN')";
}
$cntSt = $pdo->prepare("SELECT COUNT(*) $fromSql");
$cntSt->execute($params);
$pg = paginate_info((int)$cntSt->fetchColumn(), 25);

$stmt = $pdo->prepare("SELECT k.*, n.hoten AS ten_phutrach,
               (SELECT COUNT(*) FROM phieuban p WHERE p.makhachhang = k.makhachhang AND p.trangthai_giaodich IN ('DEPOSITED','SOLD')) AS so_gd,
               (SELECT COUNT(*) FROM lichhen_khach l WHERE l.makhachhang = k.makhachhang AND l.trangthai = 'CHO_HEN') AS so_hen
        $fromSql ORDER BY k.makhachhang DESC LIMIT " . (int)$pg['per'] . " OFFSET " . (int)$pg['offset']);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$totalAll = (int)$pdo->query("SELECT COUNT(*) FROM khachhang")->fetchColumn();
$mineCnt = $meNv > 0 ? (int)$pdo->query("SELECT COUNT(*) FROM khachhang WHERE nhanvien_phutrach = " . (int)$meNv)->fetchColumn() : 0;
$henCustCnt = (int)$pdo->query("SELECT COUNT(DISTINCT makhachhang) FROM lichhen_khach WHERE trangthai = 'CHO_HEN'")->fetchColumn();
$upcomingAppts = crm_upcoming_appointments($pdo, 7, 6);
$actTypes = crm_activity_types();

$title = 'Khách hàng';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <h1 class="page-title">Khách hàng</h1>
  <?php if (can('kh.sua')): ?><a class="btn btn-primary" href="<?= url('customers/form.php') ?>"><i class="bi bi-person-plus"></i>Thêm khách</a><?php endif; ?>
</div>

<?php if ($upcomingAppts): ?>
<section class="panel mb-3 py-2 px-3">
  <div class="d-flex justify-content-between align-items-center mb-2">
    <div class="fw-bold small"><i class="bi bi-calendar-event text-primary me-1"></i>Lịch hẹn xem xe / lái thử sắp tới</div>
    <span class="small text-muted">7 ngày tới</span>
  </div>
  <div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
      <tbody>
        <?php foreach ($upcomingAppts as $ap): ?>
        <tr>
          <td class="small fw-semibold text-nowrap" style="width:125px"><?= e(date('d/m H:i', strtotime($ap['thoigian_hen']))) ?></td>
          <td><a class="fw-bold text-body" href="<?= url('customers/view.php?id=' . (int)$ap['makhachhang']) ?>"><?= e($ap['ten_khach']) ?></a> · <span class="small text-nowrap"><?= e($ap['sodienthoai']) ?></span></td>
          <td class="small"><?= e($actTypes[$ap['loai']] ?? $ap['loai']) ?><?= !empty($ap['hangxe']) ? ' · <b>' . e($ap['hangxe'] . ' ' . $ap['dongxe']) . '</b>' : '' ?></td>
          <td class="small text-muted"><?= e($ap['ghichu'] ?: '') ?></td>
          <td class="text-end text-nowrap">
            <?php if (can('gd.coc')): ?><a class="btn btn-sm btn-outline-primary py-0" href="<?= url('transactions/index.php?makhachhang=' . (int)$ap['makhachhang'] . (!empty($ap['maxe']) ? '&maxe=' . (int)$ap['maxe'] : '') . '#deposit-form') ?>">Nhận cọc</a><?php endif; ?>
            <?php if (can('kh.sua')): ?>
              <form method="post" action="<?= url('customers/activity.php') ?>" style="display:inline">
                <?= csrf_field() ?>
                <input type="hidden" name="makhachhang" value="<?= (int)$ap['makhachhang'] ?>">
                <input type="hidden" name="back" value="list">
                <input type="hidden" name="action" value="status">
                <input type="hidden" name="id" value="<?= (int)$ap['id'] ?>">
                <input type="hidden" name="trangthai" value="DA_GAP">
                <button class="btn btn-sm btn-outline-success py-0">Đã gặp</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>

<div class="toolbar-strip">
  <nav class="nav tdc-tabs">
    <a class="nav-link <?= $filter === '' ? 'active' : '' ?>" href="<?= url('customers/index.php' . ($kw !== '' ? '?kw=' . urlencode($kw) : '')) ?>">Tất cả <span class="cnt"><?= $totalAll ?></span></a>
    <?php if ($meNv > 0): ?>
      <a class="nav-link <?= $filter === 'mine' ? 'active' : '' ?>" href="<?= url('customers/index.php?filter=mine' . ($kw !== '' ? '&kw=' . urlencode($kw) : '')) ?>">Của tôi phụ trách <span class="cnt"><?= $mineCnt ?></span></a>
    <?php endif; ?>
    <a class="nav-link <?= $filter === 'hen' ? 'active' : '' ?>" href="<?= url('customers/index.php?filter=hen' . ($kw !== '' ? '&kw=' . urlencode($kw) : '')) ?>">Có lịch hẹn <span class="cnt"><?= $henCustCnt ?></span></a>
  </nav>
  <form method="get" class="d-flex align-items-center gap-2">
    <?php if ($filter !== ''): ?><input type="hidden" name="filter" value="<?= e($filter) ?>"><?php endif; ?>
    <div class="input-group input-group-sm" style="width:240px">
      <input class="form-control form-control-sm" name="kw" value="<?= e($kw) ?>" placeholder="Tìm tên, SĐT, CCCD, nhu cầu...">
      <button class="btn btn-sm btn-outline-secondary" type="submit"><i class="bi bi-search"></i></button>
    </div>
    <?php if ($kw !== ''): ?><a class="btn btn-sm btn-outline-secondary" href="<?= url('customers/index.php' . ($filter !== '' ? '?filter=' . urlencode($filter) : '')) ?>" title="Xóa lọc"><i class="bi bi-x-lg"></i></a><?php endif; ?>
  </form>
</div>

<section class="panel p-0 overflow-hidden">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th style="width:90px">Mã</th>
          <th>Khách hàng</th>
          <th>Điện thoại</th>
          <th>Nhu cầu / Quan tâm</th>
          <th>Nguồn · Phụ trách</th>
          <th class="text-end" style="width:130px">Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
        <tr>
          <td><span class="doc-code"><?= e(doc_code('KH', $r['makhachhang'])) ?></span></td>
          <td>
            <a class="fw-bold text-body" href="<?= url('customers/view.php?id=' . (int)$r['makhachhang']) ?>"><?= e($r['hoten']) ?></a>
            <?php if ((int)$r['so_gd'] > 0): ?><span class="status-badge status-ready ms-1"><?= (int)$r['so_gd'] ?> GD</span><?php endif; ?>
            <?php if (!empty($r['email'])): ?><div class="small text-muted"><?= e($r['email']) ?></div><?php endif; ?>
          </td>
          <td class="fw-semibold text-nowrap"><?= e($r['sodienthoai']) ?></td>
          <td class="small">
            <?php if (!empty($r['hang_quantam'])): ?><span class="badge bg-primary-subtle text-primary-emphasis me-1"><?= e($r['hang_quantam']) ?></span><?php endif; ?>
            <?= e($r['nhucau'] ?: '—') ?>
          </td>
          <td class="small text-muted">
            <?= e($r['nguonkhach'] ?: '—') ?>
            <?php if (!empty($r['ten_phutrach'])): ?><div>Sales: <b><?= e($r['ten_phutrach']) ?></b></div><?php endif; ?>
          </td>
          <td class="text-end text-nowrap">
            <a class="btn btn-sm btn-outline-secondary" href="<?= url('customers/view.php?id=' . (int)$r['makhachhang']) ?>" title="Hồ sơ & lịch hẹn"><i class="bi bi-eye"></i></a>
            <?php if (can('kh.sua')): ?><a class="btn btn-sm btn-outline-secondary" href="<?= url('customers/form.php?id=' . (int)$r['makhachhang']) ?>" title="Sửa"><i class="bi bi-pencil"></i></a><?php endif; ?>
            <?php if (can('kh.xoa')): ?>
              <form method="post" action="<?= url('customers/delete.php') ?>" style="display:inline" onsubmit="return confirm('Xóa khách hàng này? Chỉ xóa được khách chưa có giao dịch.')">
                <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['makhachhang'] ?>">
                <button class="btn btn-sm btn-outline-danger" title="Xóa"><i class="bi bi-trash3"></i></button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($rows)): ?>
          <tr><td colspan="6"><div class="empty-state"><div class="empty-icon mx-auto"><i class="bi bi-people"></i></div>Chưa có khách hàng nào.</div></td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= render_pagination($pg) ?>
</section>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
