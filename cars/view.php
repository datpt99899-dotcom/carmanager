<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_perm('xe.xem');

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM xe WHERE maxe = ? LIMIT 1');
$stmt->execute([$id]);
$car = $stmt->fetch();
if (!$car) {
    flash_set('error', 'Không tìm thấy xe.');
    redirect('index.php');
}

$statusLabels = car_status_labels();
$statusClasses = car_status_classes();
$canCost = can('xe.giavon');
$blockers = car_ready_blockers($pdo, (int)$car['maxe']);
$hist = $pdo->prepare('SELECT h.*, a.hoten AS ten_nv FROM lichsu_gia_xe h LEFT JOIN nhanvien a ON a.manhanvien = h.nguoi_dexuat WHERE h.maxe = ? ORDER BY h.malichsu DESC LIMIT 15');
$hist->execute([(int)$car['maxe']]); $hist = $hist->fetchAll();
$docCnt = $pdo->prepare("SELECT COUNT(*) total, COALESCE(SUM(trangthai_xacminh='DA_KIEM_TRA'),0) ok FROM giayto_xe WHERE maxe = ?");
$docCnt->execute([(int)$car['maxe']]); $docCnt = $docCnt->fetch();
$idXe = (int)$car['maxe'];
$relBuy = $relSpa = $relTx = [];
if (can('mua.xem')) { $q = $pdo->prepare('SELECT maphieunhap, trangthai, tenchuxe FROM phieunhap WHERE maxe = ? ORDER BY maphieunhap DESC'); $q->execute([$idXe]); $relBuy = $q->fetchAll(); }
if (can('spa.xem')) { $q = $pdo->prepare("SELECT s.maphieuspa, s.trangthai, s.duyet_trangthai, s.ngaybatdau, d.tendoitac, (SELECT COALESCE(SUM(chiphi_thucte),0) FROM chitietspa WHERE maphieuspa = s.maphieuspa) AS chiphi FROM phieuspa s LEFT JOIN doitac d ON d.madoitac = s.madoitac WHERE s.maxe = ? ORDER BY s.maphieuspa DESC"); $q->execute([$idXe]); $relSpa = $q->fetchAll(); }
if (can('gd.xem')) { $q = $pdo->prepare('SELECT p.maphieuban, p.makhachhang, p.giaban_chot, p.trangthai_giaodich, p.ngaytao, k.hoten FROM phieuban p JOIN khachhang k ON k.makhachhang = p.makhachhang WHERE p.maxe = ? ORDER BY p.maphieuban DESC'); $q->execute([$idXe]); $relTx = $q->fetchAll(); }
$q = $pdo->prepare('SELECT l.trangthai_cu, l.trangthai_moi, l.thoigianthaydoi, l.ghichu, n.hoten FROM trangthaixe_log l LEFT JOIN nhanvien n ON n.manhanvien = l.manhanvien WHERE l.maxe = ? ORDER BY l.malog DESC LIMIT 8'); $q->execute([$idXe]); $relLog = $q->fetchAll();
$buyL = purchase_status_labels();
$spaL = ['OPEN' => 'Mới mở', 'IN_PROGRESS' => 'Đang thực hiện', 'DONE' => 'Hoàn tất', 'CANCEL' => 'Đã hủy'];
$txL = ['DEPOSITED' => 'Đã cọc', 'PAID' => 'Đã thanh toán', 'SOLD' => 'Đã bán', 'CANCEL' => 'Đã hủy', 'DAO' => 'Đã đảo'];
$title = car_title($car);
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-header">
  <div>
    <h1 class="page-title">Chi tiết xe</h1>
    <p class="page-subtitle">Thông tin chi tiết, giá bán và thao tác nhanh cho từng đầu xe.</p>
  </div>
  <a class="btn btn-outline-secondary" href="<?= url('index.php') ?>"><i class="bi bi-arrow-left me-2"></i>Quay lại</a>
</div>

<div class="detail-shell">
  <div class="detail-gallery">
    <img class="detail-hero-img" src="<?= e(get_car_image($car)) ?>" alt="<?= e(car_title($car)) ?>">
  </div>
  <div class="detail-info">
    <span class="status-badge <?= $statusClasses[$car['trangthai']] ?? 'status-new' ?> mb-3"><?= e($statusLabels[$car['trangthai']] ?? $car['trangthai']) ?></span>
    <h1><?= e(car_title($car)) ?></h1>
    <div class="detail-price"><?= money($car['giaban_dukien'] ?? 0) ?></div>
    <div class="detail-meta">
      <div class="meta-box"><small>Hãng</small><b><?= e($car['hangxe'] ?? '') ?></b></div>
      <div class="meta-box"><small>Dòng xe</small><b><?= e($car['dongxe'] ?? '') ?></b></div>
      <div class="meta-box"><small>Năm</small><b><?= e($car['namsanxuat'] ?? '') ?></b></div>
      <div class="meta-box"><small>Biển số</small><b><?= e($car['bienso'] ?? '') ?></b></div>
      <?php if (can('xe.giavon')): ?><div class="meta-box"><small>Giá vốn</small><b><?= money($car['giavon'] ?? 0) ?></b></div><?php endif; ?>
      <div class="meta-box"><small>ODO</small><b><?= number_format((int)($car['odo'] ?? 0), 0, ',', '.') ?> km</b></div>
    </div>
    <div class="meta-box">
      <small>Mô tả</small>
      <b style="font-size:1rem;font-weight:600;"><?= e($car['mota'] ?: 'Chưa có mô tả.') ?></b>
    </div>
    <div class="detail-actions">
      <?php if (can('gd.coc') && ($car['trangthai'] ?? '') === 'READY'): ?>
        <a class="btn btn-primary" href="<?= url('transactions/index.php?maxe=' . (int)$car['maxe'] . '#deposit-form') ?>">Tạo giao dịch</a>
      <?php endif; ?>
      <?php if (can('xe.sua')): ?>
        <a class="btn btn-outline-secondary" href="<?= url('cars/form.php?id=' . (int)$car['maxe']) ?>">Sửa</a>
      <?php endif; ?>
      <?php if (can('xe.trangthai') && ($car['trangthai'] ?? '') === 'NEW'): ?>
        <form method="post" action="<?= url('cars/status.php') ?>" style="display:inline"><?= csrf_field() ?><input type="hidden" name="maxe" value="<?= (int)$car['maxe'] ?>"><input type="hidden" name="to" value="READY"><button class="btn btn-success" <?= $blockers ? 'title="' . e('Còn giấy tờ chưa đạt: ' . implode('; ', $blockers)) . '"' : '' ?>>Đưa lên bán</button></form>
      <?php endif; ?>
      <?php if (can('xe.trangthai') && ($car['trangthai'] ?? '') === 'READY'): ?>
        <form method="post" action="<?= url('cars/status.php') ?>" style="display:inline" onsubmit="return confirm('Rút xe khỏi danh sách bán?')"><?= csrf_field() ?><input type="hidden" name="maxe" value="<?= (int)$car['maxe'] ?>"><input type="hidden" name="to" value="NEW"><button class="btn btn-outline-warning">Rút khỏi bán</button></form>
      <?php endif; ?>
      <?php if (can('giayto.xem')): ?><a class="btn btn-outline-secondary" href="<?= url('cars/documents.php?id=' . (int)$car['maxe']) ?>"><i class="bi bi-folder-check me-1"></i>Giấy tờ (<?= (int)$docCnt['ok'] ?>/<?= (int)$docCnt['total'] ?>)</a><?php endif; ?>
      <?php if (can('spa.sua') && !in_array($car['trangthai'], ['DEPOSITED','SOLD'], true)): ?>
        <a class="btn btn-outline-primary" href="<?= url('spa/form.php?maxe=' . (int)$car['maxe']) ?>">Spa</a>
      <?php endif; ?>
    </div>
  </div>
</div>


<div class="row g-4 mb-4">
  <?php if (can('mua.xem')): ?><div class="col-xl-4"><section class="panel h-100"><h3 class="panel-title"><i class="bi bi-clipboard-check text-primary"></i>Nguồn thu mua</h3>
    <?php if ($relBuy): foreach ($relBuy as $b): ?><div class="mini-item"><a href="<?= url('purchases/view.php?id=' . (int)$b['maphieunhap']) ?>">Đề xuất mua #<?= (int)$b['maphieunhap'] ?></a><span class="small text-muted"><?= e($buyL[$b['trangthai']] ?? $b['trangthai']) ?><?= $b['tenchuxe'] ? ' · ' . e($b['tenchuxe']) : '' ?></span></div><?php endforeach;
    else: ?><div class="text-muted small">Xe nhập trực tiếp, không qua đề xuất mua.</div><?php endif; ?></section></div><?php endif; ?>
  <?php if (can('spa.xem')): ?><div class="col-xl-4"><section class="panel h-100"><h3 class="panel-title"><i class="bi bi-brush text-primary"></i>Phiếu spa &amp; chi phí</h3>
    <?php if ($relSpa): foreach ($relSpa as $s): ?><div class="mini-item"><a href="<?= url('spa/form.php?id=' . (int)$s['maphieuspa']) ?>">Phiếu spa #<?= (int)$s['maphieuspa'] ?></a><span class="small text-muted"><?= e($spaL[$s['trangthai']] ?? $s['trangthai']) ?> · <?= e(money($s['chiphi'])) ?><?= $s['tendoitac'] ? ' · ' . e($s['tendoitac']) : '' ?></span></div><?php endforeach;
    else: ?><div class="text-muted small">Chưa có phiếu spa.</div><?php endif; ?></section></div><?php endif; ?>
  <?php if (can('gd.xem')): ?><div class="col-xl-4"><section class="panel h-100"><h3 class="panel-title"><i class="bi bi-receipt text-primary"></i>Giao dịch của xe</h3>
    <?php if ($relTx): foreach ($relTx as $t): ?><div class="mini-item"><a href="<?= url('transactions/index.php?maphieuban=' . (int)$t['maphieuban']) ?>">Phiếu #<?= (int)$t['maphieuban'] ?></a><span class="small text-muted"><?= e($txL[$t['trangthai_giaodich']] ?? $t['trangthai_giaodich']) ?> · <?= can('kh.xem') ? '<a href="' . e(url('customers/view.php?id=' . (int)$t['makhachhang'])) . '">' . e($t['hoten']) . '</a>' : e($t['hoten']) ?> · <?= e(money($t['giaban_chot'])) ?></span></div><?php endforeach;
    else: ?><div class="text-muted small">Chưa có phiếu cọc/bán.</div><?php endif; ?></section></div><?php endif; ?>
  <div class="col-12"><section class="panel"><h3 class="panel-title"><i class="bi bi-clock-history text-primary"></i>Lịch sử trạng thái</h3>
    <?php if ($relLog): ?><div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Thời điểm</th><th>Thay đổi</th><th>Người thực hiện</th><th>Ghi chú</th></tr></thead><tbody>
      <?php foreach ($relLog as $l): ?><tr><td class="small text-nowrap"><?= e(date('d/m/Y H:i', strtotime($l['thoigianthaydoi']))) ?></td><td><?= e($l['trangthai_cu'] ? (car_status_labels()[$l['trangthai_cu']] ?? $l['trangthai_cu']) : 'Tạo mới') ?> → <b><?= e(car_status_labels()[$l['trangthai_moi']] ?? $l['trangthai_moi']) ?></b></td><td class="small"><?= e($l['hoten'] ?: '—') ?></td><td class="small"><?= e(humanize_codes((string)$l['ghichu'])) ?></td></tr><?php endforeach; ?></tbody></table></div>
    <?php else: ?><div class="text-muted small">Chưa có lịch sử.</div><?php endif; ?></section></div>
</div>
<?php if ($car['trangthai'] === 'NEW' && $blockers): ?>
  <div class="alert alert-warning"><b>Chưa thể đưa lên bán:</b> <?= e(implode('; ', $blockers)) ?>. <?php if (can('giayto.xem')): ?><a href="<?= url('cars/documents.php?id=' . (int)$car['maxe']) ?>">Mở hồ sơ giấy tờ</a><?php endif; ?></div>
<?php endif; ?>
<div class="row g-4 mb-4">
  <div class="col-xl-5">
    <section class="panel h-100">
      <h3 class="panel-title"><i class="bi bi-tags-fill text-primary"></i>Định giá</h3>
      <div class="detail-meta mb-3">
        <div class="meta-box"><small>Giá niêm yết</small><b><?= (float)($car['giaban_dukien'] ?? 0) > 0 ? money($car['giaban_dukien']) : 'Chưa có' ?></b></div>
        <?php if ($canCost): ?><div class="meta-box"><small>Giá sàn</small><b><?= (float)($car['giasan'] ?? 0) > 0 ? money($car['giasan']) : 'Chưa đặt' ?></b></div><?php endif; ?>
      </div>
      <?php if (can('gia.sua') && $car['trangthai'] !== 'SOLD'): ?>
      <form method="post" action="<?= url('cars/price.php') ?>" class="row g-2"><?= csrf_field() ?><input type="hidden" name="maxe" value="<?= (int)$car['maxe'] ?>">
        <div class="col-md-5"><label class="form-label">Loại giá</label><select class="form-select" name="loai_gia"><option value="NIEM_YET">Giá niêm yết</option><option value="SAN">Giá sàn</option></select></div>
        <div class="col-md-7"><label class="form-label">Giá mới (đ)</label><input class="form-control" name="gia_moi" inputmode="numeric" placeholder="VD: 950000000" required></div>
        <div class="col-12"><label class="form-label">Lý do đổi giá *</label><input class="form-control" name="lydo" minlength="5" maxlength="255" required placeholder="VD: Điều chỉnh theo thị trường"></div>
        <div class="col-12 d-grid"><button class="btn btn-outline-primary">Cập nhật giá</button></div>
        <div class="col-12 small text-muted">Giá sàn không được cao hơn giá niêm yết. Bán dưới giá sàn chỉ Quản lý/Giám đốc thực hiện được. Mỗi lần đổi đều lưu lịch sử.</div>
      </form>
      <?php endif; ?>
    </section>
  </div>
  <div class="col-xl-7">
    <section class="panel h-100">
      <h3 class="panel-title"><i class="bi bi-clock-history text-primary"></i>Lịch sử giá</h3>
      <?php if ($hist): ?>
      <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Thời điểm</th><th>Loại</th><th class="text-end">Giá cũ</th><th class="text-end">Giá mới</th><th>Người đổi</th><th>Lý do</th></tr></thead><tbody>
        <?php foreach ($hist as $h): if ($h['loai_gia'] === 'SAN' && !$canCost) continue; ?>
          <tr><td class="small"><?= e(date('d/m/Y H:i', strtotime($h['hieuluc_tu']))) ?></td><td><?= e(price_type_labels()[$h['loai_gia']] ?? $h['loai_gia']) ?></td>
            <td class="text-end"><?= $h['gia_cu'] !== null ? e(money($h['gia_cu'])) : '—' ?></td><td class="text-end fw-bold"><?= $h['gia_moi'] !== null ? e(money($h['gia_moi'])) : '—' ?></td>
            <td class="small"><?= e($h['ten_nv'] ?: '—') ?></td><td class="small"><?= e($h['lydo'] ?: '') ?></td></tr>
        <?php endforeach; ?></tbody></table></div>
      <?php else: ?><div class="empty-state"><div class="empty-icon mx-auto"><i class="bi bi-clock-history"></i></div>Chưa có lịch sử giá.</div><?php endif; ?>
    </section>
  </div>
</div>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
