<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/showroom_plus.php';
require_once __DIR__ . '/../config/views_data.php';
require_perm('xe.xem');

$id = (int)($_GET['id'] ?? 0);
$data = car_view_load($pdo, $id);
if (!$data) {
    flash_set('error', 'Không tìm thấy xe.');
    redirect('index.php');
}
extract($data);

$statusLabels = car_status_labels();
$statusClasses = car_status_classes();
$canCost = can('xe.giavon');

$buyL = purchase_status_labels();
$spaL = ['OPEN' => 'Mới mở', 'IN_PROGRESS' => 'Đang thực hiện', 'DONE' => 'Hoàn tất', 'CANCEL' => 'Đã hủy'];
$txL = ['DEPOSITED' => 'Đang cọc', 'PAID' => 'Đã thanh toán', 'SOLD' => 'Đã bán', 'CANCEL' => 'Đã hủy', 'DAO' => 'Đã đảo'];
$imgGroups = car_image_groups();
$shareText = car_build_share_post($car);
$transOpts = car_transmission_options();
$fuelOpts = car_fuel_options();

// Thanh tiến trình vòng đời xe (Stepper)
$lcSteps = [
    ['PROPOSED', 'Đề xuất mua'],
    ['NEW',      'Nhập kho'],
    ['SPA',      'Làm đẹp / Spa'],
    ['READY',    'Sẵn sàng bán'],
    ['DEPOSITED','Đã nhận cọc'],
    ['SOLD',     'Đã bán'],
];
$curMap = ['PROPOSED' => 0, 'BUYING' => 0, 'REJECTED' => 0, 'NEW' => 1, 'SPA' => 2, 'READY' => 3, 'DEPOSITED' => 4, 'SOLD' => 5];
$curIdx = $curMap[$car['trangthai']] ?? 1;

$activeDepId = 0;
foreach ($relTx as $txRow) {
    if (($txRow['trangthai_giaodich'] ?? '') === 'DEPOSITED') { $activeDepId = (int)$txRow['maphieuban']; break; }
}
$title = car_title($car);
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div class="d-flex align-items-center gap-2 flex-wrap">
    <h1 class="page-title"><?= e(car_title($car)) ?><?= !empty($car['phien_ban']) ? ' · ' . e($car['phien_ban']) : '' ?></h1>
    <span class="doc-code"><?= e(doc_code('XE', $idXe)) ?></span>
    <span class="status-badge status-new"><i class="bi bi-card-heading"></i> <?= e($car['bienso']) ?></span>
  </div>
  <a class="btn btn-outline-secondary" href="<?= url('cars/index.php') ?>"><i class="bi bi-arrow-left me-1"></i>Kho xe</a>
</div>

<!-- Thanh tiến trình vòng đời xe -->
<?php if ($car['trangthai'] !== 'REJECTED'): ?>
<div class="lc-stepper">
  <?php foreach ($lcSteps as $idx => [$code, $lb]):
    $cls = $idx < $curIdx ? 'is-done' : ($idx === $curIdx ? 'is-current' : '');
  ?>
    <?php if ($idx > 0): ?><i class="bi bi-chevron-right lc-sep"></i><?php endif; ?>
    <span class="lc-step <?= $cls ?>">
      <span class="num"><?= $idx < $curIdx ? '<i class="bi bi-check2"></i>' : ($idx + 1) ?></span>
      <?= e($lb) ?>
    </span>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="detail-shell">
  <div class="detail-gallery">
    <img id="carHeroImg" class="detail-hero-img" src="<?= e(get_car_image($car)) ?>" alt="<?= e(car_title($car)) ?>">
    <?php if ($gallery): ?>
    <div class="mt-3 d-flex flex-wrap gap-2">
      <?php foreach ($gallery as $g): $src = url($g['duong_dan']); ?>
        <div class="border rounded-3 p-1 text-center" style="width:92px;background:var(--panel-2)">
          <img src="<?= e($src) ?>" alt="<?= e($imgGroups[$g['nhom_anh']] ?? '') ?>" style="width:100%;height:60px;object-fit:cover;border-radius:6px;cursor:pointer"
               onclick="document.getElementById('carHeroImg').src=this.src">
          <div class="small text-muted text-truncate mt-1" style="font-size:.68rem"><?= e($imgGroups[$g['nhom_anh']] ?? $g['nhom_anh']) ?></div>
          <?php if (can('xe.sua')): ?>
          <div class="d-flex justify-content-center gap-1 mt-1">
            <?php if ((int)$g['la_anh_chinh'] === 1): ?>
              <span class="badge bg-primary" style="font-size:.6rem">Chính</span>
            <?php else: ?>
              <form method="post" action="<?= url('cars/images.php') ?>" style="display:inline"><?= csrf_field() ?><input type="hidden" name="maxe" value="<?= $idXe ?>"><input type="hidden" name="action" value="set_main"><input type="hidden" name="img_id" value="<?= (int)$g['id'] ?>"><button class="btn btn-outline-primary py-0 px-1" style="font-size:.65rem" title="Đặt làm ảnh chính"><i class="bi bi-star"></i></button></form>
            <?php endif; ?>
            <form method="post" action="<?= url('cars/images.php') ?>" style="display:inline" onsubmit="return confirm('Xóa ảnh này khỏi album?')"><?= csrf_field() ?><input type="hidden" name="maxe" value="<?= $idXe ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="img_id" value="<?= (int)$g['id'] ?>"><button class="btn btn-outline-danger py-0 px-1" style="font-size:.65rem" title="Xóa ảnh"><i class="bi bi-trash"></i></button></form>
          </div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if (can('xe.sua')): ?>
    <div class="mt-3">
      <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#boxUploadAlbum"><i class="bi bi-images me-1"></i>+ Thêm ảnh vào album (<?= count($gallery) ?>)</button>
      <div class="collapse mt-2" id="boxUploadAlbum">
        <form method="post" action="<?= url('cars/images.php') ?>" enctype="multipart/form-data" class="p-3 border rounded-3" style="background:var(--panel-2)">
          <?= csrf_field() ?>
          <input type="hidden" name="maxe" value="<?= $idXe ?>">
          <input type="hidden" name="action" value="upload">
          <div class="row g-2 align-items-center">
            <div class="col-sm-4">
              <select class="form-select form-select-sm" name="nhom_anh">
                <?php foreach ($imgGroups as $k => $lb): ?><option value="<?= e($k) ?>"><?= e($lb) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="col-sm-5"><input class="form-control form-control-sm" type="file" name="anh_files[]" accept="image/*" multiple required></div>
            <div class="col-sm-3 d-grid"><button class="btn btn-sm btn-primary">Tải lên</button></div>
          </div>
        </form>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <div class="detail-info">
    <div class="d-flex justify-content-between align-items-center mb-2">
      <span class="status-badge <?= e($statusClasses[$car['trangthai']] ?? 'status-new') ?>"><?= e($statusLabels[$car['trangthai']] ?? $car['trangthai']) ?></span>
      <button type="button" class="btn btn-sm btn-outline-primary" id="btnCopyShare"><i class="bi bi-clipboard-check me-1"></i>Copy tin đăng Zalo/FB</button>
    </div>
    <div class="d-flex align-items-baseline gap-2">
      <div class="detail-price mb-0"><?= (float)($car['giaban_dukien'] ?? 0) > 0 ? money($car['giaban_dukien']) : 'Chưa niêm yết' ?></div>
      <?php if ($canCost && (float)($car['giasan'] ?? 0) > 0): ?><span class="small text-muted">· Sàn: <b><?= money($car['giasan']) ?></b></span><?php endif; ?>
      <?php if (can('gia.sua') && $car['trangthai'] !== 'SOLD'): ?>
        <button type="button" class="btn btn-sm btn-outline-secondary ms-auto" data-bs-toggle="modal" data-bs-target="#modalChangePrice"><i class="bi bi-tags"></i>Đổi giá</button>
      <?php endif; ?>
    </div>
    <div class="detail-meta mt-2">
      <div class="meta-box"><small>Hãng &amp; Dòng</small><b><?= e($car['hangxe'] . ' ' . $car['dongxe']) ?></b></div>
      <div class="meta-box"><small>Năm SX · ODO</small><b><?= e($car['namsanxuat']) ?> · <?= number_format((int)($car['odo'] ?? 0), 0, ',', '.') ?> km</b></div>
      <div class="meta-box"><small>Hộp số · Nhiên liệu</small><b><?= e(($transOpts[$car['hop_so'] ?? ''] ?? '—') . ' · ' . ($fuelOpts[$car['nhien_lieu'] ?? ''] ?? '—')) ?></b></div>
      <div class="meta-box"><small>Màu · Xuất xứ</small><b><?= e(($car['mausac'] ?: '—') . ' · ' . ($car['xuatxu'] ?: '—')) ?></b></div>
      <?php if ($canCost): ?><div class="meta-box"><small>Giá vốn hiện tại</small><b><?= money($car['giavon'] ?? 0) ?></b></div><?php endif; ?>
      <div class="meta-box"><small>Pháp lý<?= !empty($car['so_doi_chu']) ? ' · Đời chủ' : '' ?></small><b><?= e(($car['tinhtrang_phaply'] ?: '—') . (!empty($car['so_doi_chu']) ? ' (' . (int)$car['so_doi_chu'] . ' chủ)' : '')) ?></b></div>
    </div>
    <?php if (!empty($car['mota'])): ?>
    <div class="detail-note-line"><?= nl2br(e($car['mota'])) ?></div>
    <?php endif; ?>

    <div class="detail-actions">
      <?php if (can('gd.coc') && ($car['trangthai'] ?? '') === 'READY'): ?>
        <a class="btn btn-primary" href="<?= url('transactions/index.php?maxe=' . $idXe . '#deposit-form') ?>"><i class="bi bi-bookmark-plus"></i>Nhận đặt cọc</a>
      <?php endif; ?>
      <?php if (can('gd.xem') && ($car['trangthai'] ?? '') === 'DEPOSITED'): ?>
        <a class="btn btn-success" href="<?= url('transactions/index.php?' . ($activeDepId > 0 ? 'maphieuban=' . $activeDepId : 'loc_xe=' . $idXe . '&tab=coc')) ?>"><i class="bi bi-cart-check"></i>Chốt bán / Phiếu cọc</a>
      <?php endif; ?>
      <?php if (can('gd.xem') && ($car['trangthai'] ?? '') === 'SOLD'): ?>
        <a class="btn btn-outline-primary" href="<?= url('transactions/transfer.php') ?>"><i class="bi bi-file-earmark-check"></i>Tiến độ sang tên</a>
      <?php endif; ?>
      <?php if (can('mua.xem') && in_array($car['trangthai'] ?? '', ['PROPOSED','BUYING'], true) && $relBuy): ?>
        <a class="btn btn-primary" href="<?= url('purchases/view.php?id=' . (int)$relBuy[0]['maphieunhap']) ?>"><i class="bi bi-clipboard-check"></i>Mở đề xuất thu mua</a>
      <?php endif; ?>
      <?php if (can('xe.trangthai') && ($car['trangthai'] ?? '') === 'NEW'): ?>
        <form method="post" action="<?= url('cars/status.php') ?>" style="display:inline"><?= csrf_field() ?><input type="hidden" name="maxe" value="<?= $idXe ?>"><input type="hidden" name="to" value="READY"><button class="btn <?= $blockers ? 'btn-outline-secondary' : 'btn-success' ?>" <?= $blockers ? 'disabled' : '' ?>><i class="bi bi-check2-circle"></i>Đưa lên bán</button></form>
      <?php endif; ?>
      <?php if (can('xe.trangthai') && ($car['trangthai'] ?? '') === 'READY'): ?>
        <form method="post" action="<?= url('cars/status.php') ?>" style="display:inline" onsubmit="return confirm('Rút xe khỏi danh sách đang bán?')"><?= csrf_field() ?><input type="hidden" name="maxe" value="<?= $idXe ?>"><input type="hidden" name="to" value="NEW"><button class="btn btn-outline-warning">Rút khỏi bán</button></form>
      <?php endif; ?>
      <?php if (can('giayto.xem')): ?><a class="btn btn-outline-secondary" href="<?= url('cars/documents.php?id=' . $idXe) ?>"><i class="bi bi-folder-check"></i>Giấy tờ (<?= (int)$docCnt['ok'] ?>/<?= (int)$docCnt['total'] ?>)</a><?php endif; ?>
      <?php if (can('spa.sua') && !in_array($car['trangthai'], ['DEPOSITED','SOLD'], true)): ?>
        <a class="btn btn-outline-secondary" href="<?= url('spa/form.php?maxe=' . $idXe) ?>"><i class="bi bi-brush"></i>Phiếu Spa</a>
      <?php endif; ?>
      <?php if (can('xe.sua')): ?>
        <a class="btn btn-outline-secondary" href="<?= url('cars/form.php?id=' . $idXe) ?>"><i class="bi bi-pencil"></i>Sửa xe</a>
      <?php endif; ?>
    </div>

    <?php if ($car['trangthai'] === 'NEW' && $blockers): ?>
      <div class="alert alert-warning mt-3 mb-0 py-2 small">
        <i class="bi bi-exclamation-triangle-fill me-1"></i><b>Cần bổ sung trước khi mở bán:</b> <?= e(implode('; ', $blockers)) ?>.
        <?php if (can('giayto.xem')): ?><a class="fw-bold ms-1" href="<?= url('cars/documents.php?id=' . $idXe) ?>">Cập nhật giấy tờ →</a><?php endif; ?>
      </div>
    <?php endif; ?>
    <textarea id="sharePostSource" class="d-none"><?= e($shareText) ?></textarea>
  </div>
</div>

<!-- Hệ thống Tab gọn gàng cho phần chi tiết bên dưới -->
<ul class="nav tdc-tabs" role="tablist">
  <li class="nav-item" role="presentation"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabPriceSpa" type="button" role="tab"><i class="bi bi-tags"></i>Định giá &amp; Spa (<?= count($relSpa) ?>)</button></li>
  <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabDeals" type="button" role="tab"><i class="bi bi-receipt"></i>Giao dịch &amp; Nguồn mua (<?= count($relTx) ?>)</button></li>
  <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabHistory" type="button" role="tab"><i class="bi bi-clock-history"></i>Lịch sử trạng thái (<?= count($relLog) ?>)</button></li>
</ul>

<div class="tab-content">
  <!-- Tab 1: Định giá & Spa -->
  <div class="tab-pane fade show active" id="tabPriceSpa" role="tabpanel">
    <div class="row g-3">
      <?php if (can('spa.xem')): ?>
      <div class="col-xl-5">
        <section class="panel h-100">
          <div class="panel-head"><h3 class="panel-title"><i class="bi bi-brush text-primary"></i>Phiếu Spa &amp; dọn xe</h3><?php if (can('spa.sua') && !in_array($car['trangthai'], ['DEPOSITED','SOLD'], true)): ?><a href="<?= url('spa/form.php?maxe=' . $idXe) ?>">+ Mở phiếu</a><?php endif; ?></div>
          <?php if ($relSpa): foreach ($relSpa as $s): ?>
            <div class="mini-item">
              <a class="doc-code" href="<?= url('spa/form.php?id=' . (int)$s['maphieuspa']) ?>"><?= e(doc_code('SPA', $s['maphieuspa'])) ?></a>
              <span class="small text-muted"><?= e($spaL[$s['trangthai']] ?? $s['trangthai']) ?> · <b><?= e(money($s['chiphi'])) ?></b><?= $s['tendoitac'] ? ' · ' . e($s['tendoitac']) : '' ?></span>
            </div>
          <?php endforeach; else: ?><div class="text-muted small">Chưa phát sinh chi phí Spa.</div><?php endif; ?>
        </section>
      </div>
      <?php endif; ?>

      <div class="<?= can('spa.xem') ? 'col-xl-7' : 'col-12' ?>">
        <section class="panel h-100">
          <div class="panel-head">
            <h3 class="panel-title"><i class="bi bi-graph-up text-primary"></i>Lịch sử điều chỉnh giá</h3>
            <?php if (can('gia.sua') && $car['trangthai'] !== 'SOLD'): ?><a href="#" data-bs-toggle="modal" data-bs-target="#modalChangePrice">+ Điều chỉnh giá</a><?php endif; ?>
          </div>
          <?php if ($hist): ?>
          <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Thời điểm</th><th>Loại giá</th><th class="text-end">Giá cũ</th><th class="text-end">Giá mới</th><th>Người thực hiện</th><th>Lý do</th></tr></thead><tbody>
            <?php foreach ($hist as $h): if ($h['loai_gia'] === 'SAN' && !$canCost) continue; ?>
              <tr><td class="small text-nowrap"><?= e(date('d/m/Y H:i', strtotime($h['hieuluc_tu']))) ?></td><td><?= e(price_type_labels()[$h['loai_gia']] ?? $h['loai_gia']) ?></td>
                <td class="text-end text-muted"><?= $h['gia_cu'] !== null ? e(money($h['gia_cu'])) : '—' ?></td><td class="text-end fw-bold"><?= $h['gia_moi'] !== null ? e(money($h['gia_moi'])) : '—' ?></td>
                <td class="small"><?= e($h['ten_nv'] ?: '—') ?></td><td class="small"><?= e($h['lydo'] ?: '') ?></td></tr>
            <?php endforeach; ?></tbody></table></div>
          <?php else: ?><div class="text-muted small py-2">Chưa có lịch sử đổi giá.</div><?php endif; ?>
        </section>
      </div>
    </div>
  </div>

  <!-- Tab 2: Giao dịch & Nguồn thu mua -->
  <div class="tab-pane fade" id="tabDeals" role="tabpanel">
    <div class="row g-4">
      <?php if (can('mua.xem')): ?>
      <div class="col-lg-5">
        <section class="panel h-100">
          <h3 class="panel-title mb-3"><i class="bi bi-clipboard-check text-primary"></i>Hồ sơ thu mua đầu vào</h3>
          <?php if ($relBuy): foreach ($relBuy as $b): ?>
            <div class="mini-item">
              <a class="doc-code" href="<?= url('purchases/view.php?id=' . (int)$b['maphieunhap']) ?>"><?= e(doc_code('PN', $b['maphieunhap'])) ?></a>
              <span class="small text-muted"><?= e($buyL[$b['trangthai']] ?? $b['trangthai']) ?><?= $b['tenchuxe'] ? ' · Chủ cũ: ' . e($b['tenchuxe']) : '' ?></span>
            </div>
          <?php endforeach; else: ?><div class="text-muted small">Xe nhập kho trực tiếp, không qua đề xuất thu mua.</div><?php endif; ?>
        </section>
      </div>
      <?php endif; ?>

      <?php if (can('gd.xem')): ?>
      <div class="col-lg-7">
        <section class="panel h-100">
          <h3 class="panel-title mb-3"><i class="bi bi-receipt text-primary"></i>Các phiếu đặt cọc / bán của xe</h3>
          <?php if ($relTx): foreach ($relTx as $t): ?>
            <div class="mini-item">
              <a class="doc-code" href="<?= url('transactions/index.php?maphieuban=' . (int)$t['maphieuban']) ?>"><?= e(doc_code('PB', $t['maphieuban'])) ?></a>
              <span class="small"><?= e($txL[$t['trangthai_giaodich']] ?? $t['trangthai_giaodich']) ?> · <?= can('kh.xem') ? '<a href="' . e(url('customers/view.php?id=' . (int)$t['makhachhang'])) . '">' . e($t['hoten']) . '</a>' : e($t['hoten']) ?> · <b><?= e(money($t['giaban_chot'])) ?></b></span>
            </div>
          <?php endforeach; else: ?><div class="text-muted small">Xe chưa phát sinh giao dịch đặt cọc hay bán.</div><?php endif; ?>
        </section>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Tab 3: Lịch sử trạng thái -->
  <div class="tab-pane fade" id="tabHistory" role="tabpanel">
    <section class="panel">
      <h3 class="panel-title mb-3"><i class="bi bi-clock-history text-primary"></i>Nhật ký chuyển trạng thái xe</h3>
      <?php if ($relLog): ?>
      <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Thời điểm</th><th>Bước chuyển</th><th>Nhân sự thực hiện</th><th>Ghi chú</th></tr></thead><tbody>
        <?php foreach ($relLog as $l): ?><tr><td class="small text-nowrap"><?= e(date('d/m/Y H:i', strtotime($l['thoigianthaydoi']))) ?></td><td><?= e($l['trangthai_cu'] ? ($statusLabels[$l['trangthai_cu']] ?? $l['trangthai_cu']) : 'Khởi tạo') ?> → <b><?= e($statusLabels[$l['trangthai_moi']] ?? $l['trangthai_moi']) ?></b></td><td class="small"><?= e($l['hoten'] ?: 'Hệ thống') ?></td><td class="small text-muted"><?= e(humanize_codes((string)$l['ghichu'])) ?></td></tr><?php endforeach; ?></tbody></table></div>
      <?php else: ?><div class="text-muted small">Chưa có lịch sử trạng thái.</div><?php endif; ?>
    </section>
  </div>
</div>

<?php if (can('gia.sua') && $car['trangthai'] !== 'SOLD'): ?>
<div class="modal fade" id="modalChangePrice" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= url('cars/price.php') ?>" class="modal-content">
      <?= csrf_field() ?><input type="hidden" name="maxe" value="<?= $idXe ?>">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-tags text-primary me-2"></i>Điều chỉnh giá xe <span class="help-tip" title="Giá sàn không được cao hơn giá niêm yết. Bán dưới giá sàn chỉ Quản lý/Giám đốc thực hiện được.">?</span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-5"><label class="form-label">Loại giá</label><select class="form-select" name="loai_gia"><option value="NIEM_YET">Giá niêm yết</option><option value="SAN">Giá sàn tối thiểu</option></select></div>
          <div class="col-md-7"><label class="form-label">Mức giá mới (đ) *</label><input class="form-control" name="gia_moi" id="changePriceInput" data-money value="<?= (float)($car['giaban_dukien'] ?? 0) > 0 ? (float)$car['giaban_dukien'] : '' ?>" placeholder="VD: 950.000.000" required></div>
          <div class="col-12"><label class="form-label">Lý do điều chỉnh *</label><input class="form-control" name="lydo" minlength="5" maxlength="255" required placeholder="VD: Điều chỉnh theo giá thị trường"></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Đóng</button>
        <button class="btn btn-primary">Lưu mức giá mới</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>
<script>
document.getElementById('btnCopyShare')?.addEventListener('click', async function(){
  const txt = document.getElementById('sharePostSource').value;
  try { await navigator.clipboard.writeText(txt); }
  catch (e) { const t = document.createElement('textarea'); t.value = txt; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); }
  const old = this.innerHTML;
  this.innerHTML = '<i class="bi bi-check2 me-1"></i>Đã copy tin đăng!';
  setTimeout(() => this.innerHTML = old, 2200);
});
if (location.hash === '#open-price') {
  const pm = document.getElementById('modalChangePrice');
  if (pm && window.bootstrap) new bootstrap.Modal(pm).show();
}
</script>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
