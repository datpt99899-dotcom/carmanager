<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_perm('spa.sua');

$id = (int)($_GET['id'] ?? 0);
$prefCarId = (int)($_GET['maxe'] ?? 0);
$prefPartnerId = (int)($_GET['madoitac'] ?? 0);

$spa = [
  'maphieuspa'=>0,'maxe'=>$prefCarId,'madoitac'=>$prefPartnerId,'ngaybatdau'=>date('Y-m-d'),'ngayketthuc_dukien'=>'',
  'tongchiphi_dukien'=>0,'trangthai'=>'OPEN','ghichu'=>'', 'gara_tu_nhap'=>''
];
$details = [];
if ($id > 0) {
  $stmt = $pdo->prepare("SELECT * FROM phieuspa WHERE maphieuspa=?");
  $stmt->execute([$id]);
  $spa = $stmt->fetch() ?: $spa;
  $stmt = $pdo->prepare("SELECT * FROM chitietspa WHERE maphieuspa=? ORDER BY machitietspa ASC");
  $stmt->execute([$id]);
  $details = $stmt->fetchAll();
}
if (!$details) {
  $details = [
    ['hangmuc_congviec'=>'Sơn tỉa','chiphi_thucte'=>0,'ghichu'=>''],
    ['hangmuc_congviec'=>'Đánh bóng','chiphi_thucte'=>0,'ghichu'=>''],
    ['hangmuc_congviec'=>'Dọn nội thất','chiphi_thucte'=>0,'ghichu'=>''],
  ];
}
// Phiếu mới chỉ chọn được xe còn trong kho (đã cọc/đã bán không mở spa được); phiếu đã có thì luôn hiện xe của phiếu đó.
$carsQ = $pdo->prepare("SELECT maxe, hangxe, dongxe, bienso, trangthai FROM xe WHERE trangthai IN ('NEW','SPA','READY') OR maxe = ? ORDER BY maxe DESC");
$carsQ->execute([(int)($spa['maxe'] ?? ($_GET['maxe'] ?? 0))]); $cars = $carsQ->fetchAll();
$garages = $pdo->query("SELECT madoitac, tendoitac FROM doitac WHERE loai_doitac='gara' ORDER BY tendoitac ASC")->fetchAll();
$statusLabels = ['OPEN'=>'Mới tạo','IN_PROGRESS'=>'Đang thực hiện','DONE'=>'Hoàn tất','CANCEL'=>'Đã hủy'];
$locked = ((int)$spa['maphieuspa'] > 0) && in_array($spa['trangthai'], ['DONE','CANCEL'], true);
$nextMap = ['NEW'=>['OPEN','IN_PROGRESS'],'OPEN'=>['IN_PROGRESS','CANCEL'],'IN_PROGRESS'=>['OPEN','CANCEL'],'DONE'=>[],'CANCEL'=>[]];   // DONE chỉ qua nút Nghiệm thu (spa/accept.php)
$cur = (int)$spa['maphieuspa'] > 0 ? $spa['trangthai'] : 'NEW';
$allowedStatus = ((int)$spa['maphieuspa'] > 0 ? [$spa['trangthai']] : []);
$allowedStatus = array_values(array_unique(array_merge($allowedStatus, $nextMap[$cur] ?? [])));
$nvNow = get_current_employee_id($pdo);
$names = []; foreach ($pdo->query('SELECT manhanvien, hoten FROM nhanvien')->fetchAll() as $r) $names[(int)$r['manhanvien']] = $r['hoten'];
$spaAmount = $id > 0 ? spa_amount($pdo, $id) : 0.0; $spaLimit = spa_limit($pdo);
$needApproval = $spaAmount > $spaLimit + 0.004;
$isOpenSpa = $id > 0 && in_array($spa['trangthai'], ['OPEN', 'IN_PROGRESS'], true);
$sodMsg = $id > 0 ? spa_sod_violation($pdo, $spa, $nvNow) : null;
$title = $id ? 'Chi tiết phiếu Spa' : 'Tạo phiếu Spa';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div class="d-flex align-items-center gap-2 flex-wrap">
    <h1 class="page-title"><?= $id ? 'Phiếu Spa' : 'Tạo phiếu Spa mới' ?></h1>
    <?php if ($id): ?><span class="doc-code"><?= e(doc_code('SPA', $id)) ?></span><?php endif; ?>
    <?php if ($id): ?><span class="status-badge <?= e(['OPEN'=>'status-new','IN_PROGRESS'=>'status-spa','DONE'=>'status-ready','CANCEL'=>'status-cancel'][$spa['trangthai']] ?? 'status-new') ?>"><?= e($statusLabels[$spa['trangthai']] ?? $spa['trangthai']) ?></span><?php endif; ?>
  </div>
  <div class="d-flex gap-2">
    <?php if ($id && !empty($spa['maxe']) && can('xe.xem')): ?>
      <a class="btn btn-outline-primary" href="<?= url('cars/view.php?id=' . (int)$spa['maxe']) ?>"><i class="bi bi-car-front"></i>Xem xe</a>
    <?php endif; ?>
    <a class="btn btn-outline-secondary" href="<?= url('spa/index.php') ?>"><i class="bi bi-arrow-left"></i>Danh sách Spa</a>
  </div>
</div>
<?php if ($locked): ?><div class="alert alert-secondary py-2 small">Phiếu đã <?= $spa['trangthai']==='DONE' ? 'nghiệm thu hoàn tất' : 'hủy' ?> nên được khóa để cố định giá vốn xe.</div><?php endif; ?>
<form method="post" action="<?= url('spa/save.php') ?>"><?= csrf_field() ?><fieldset <?= $locked ? 'disabled' : '' ?>>
  <input type="hidden" name="maphieuspa" value="<?= (int)$spa['maphieuspa'] ?>">
  <div class="row g-4">
    <div class="col-lg-4">
      <div class="form-section h-100">
        <div class="form-section-title"><span class="dot"></span>Thông tin phiếu</div>
        <div class="row g-3">
          <?php if (!$cars): ?><div class="col-12"><div class="alert alert-warning mb-0">Chưa có xe nào đủ điều kiện làm spa. Xe phải đã nhập kho (không ở trạng thái Đề xuất mua / Chờ mua / Không mua). Xe đang ở "Đề xuất mua / Chờ mua" phải hoàn tất thu mua (hoặc dùng "Nhập xe tồn" cho xe có sẵn) mới chọn được ở đây. Nếu xe đã có mà vẫn không hiện, hãy báo quản trị hệ thống kiểm tra dữ liệu.</div></div><?php endif; ?>
          <div class="col-12"><label class="form-label">Xe</label><select class="form-select" name="maxe" required><?php foreach($cars as $c): ?><option value="<?= (int)$c['maxe'] ?>" <?= (int)$spa['maxe']===(int)$c['maxe']?'selected':'' ?>><?= e($c['hangxe'].' '.$c['dongxe'].' - '.$c['bienso'].' ('.(car_status_labels()[$c['trangthai']] ?? $c['trangthai']).')') ?></option><?php endforeach; ?></select></div>
          <div class="col-12"><label class="form-label">Gara liên kết</label><select class="form-select" name="madoitac"><option value="">Chọn gara hoặc nhập mới bên dưới</option><?php foreach($garages as $g): ?><option value="<?= (int)$g['madoitac'] ?>" <?= (int)$spa['madoitac']===(int)$g['madoitac']?'selected':'' ?>><?= e($g['tendoitac']) ?></option><?php endforeach; ?></select></div>
          <div class="col-12"><label class="form-label">Tên gara mới (nếu chưa có)</label><input class="form-control" name="gara_tu_nhap" value="<?= e($spa['gara_tu_nhap'] ?? '') ?>" placeholder="VD: Gara Thành Công"></div>
          <div class="col-md-6"><label class="form-label">Ngày bắt đầu</label><input class="form-control" type="date" name="ngaybatdau" value="<?= e($spa['ngaybatdau']) ?>" required></div>
          <div class="col-md-6"><label class="form-label">Ngày kết thúc dự kiến</label><input class="form-control" type="date" name="ngayketthuc_dukien" value="<?= e($spa['ngayketthuc_dukien']) ?>"></div>
          <div class="col-md-6">
            <div class="d-flex justify-content-between align-items-center mb-1">
              <label class="form-label mb-0">Chi phí dự kiến</label>
              <?php if (!$locked): ?><button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" style="font-size:.72rem" id="btnSyncSpaEst">= Tổng hạng mục</button><?php endif; ?>
            </div>
            <input class="form-control" type="text" name="tongchiphi_dukien" id="spaEstInput" data-money value="<?= e($spa['tongchiphi_dukien']) ?>" placeholder="VD: 5.000.000">
          </div>
          <div class="col-md-6"><label class="form-label">Trạng thái</label><select class="form-select" name="trangthai"><?php foreach($statusLabels as $k=>$v): if (!in_array($k, $allowedStatus, true)) continue; ?><option value="<?= $k ?>" <?= $spa['trangthai']===$k?'selected':'' ?>><?= $v ?></option><?php endforeach; ?></select></div>
          <div class="col-12"><label class="form-label">Ghi chú</label><textarea class="form-control" rows="2" name="ghichu"><?= e($spa['ghichu']) ?></textarea></div>
        </div>
      </div>
    </div>
    <div class="col-lg-8">
      <div class="form-section">
        <div class="d-flex justify-content-between align-items-center mb-3"><div class="form-section-title mb-0"><span class="dot"></span>Hạng mục Spa</div><button class="btn btn-sm btn-outline-secondary no-print" type="button" id="addSpaRow"><i class="bi bi-plus-lg me-1"></i>Thêm hạng mục</button></div>
        <div class="table-responsive">
          <table class="table align-middle" id="spaDetailTable">
            <thead><tr><th>Hạng mục</th><th style="width:180px;">Chi phí thực tế</th><th>Ghi chú</th><th style="width:56px;"></th></tr></thead>
            <tbody>
              <?php foreach($details as $d): ?>
              <tr>
                <td><input class="form-control" name="hangmuc_congviec[]" value="<?= e($d['hangmuc_congviec']) ?>" required></td>
                <td><input class="form-control spa-cost" type="text" name="chiphi_thucte[]" data-money value="<?= e($d['chiphi_thucte']) ?>" placeholder="0"></td>
                <td><input class="form-control" name="ghichu_ct[]" value="<?= e($d['ghichu']) ?>"></td>
                <td><button class="btn btn-sm btn-outline-danger" type="button" onclick="this.closest('tr').remove(); recalcSpaTotal();"><i class="bi bi-trash3"></i></button></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="d-flex justify-content-between align-items-center pt-2 border-top mt-2">
          <span class="text-muted fw-semibold">Tổng chi phí thực tế:</span>
          <b class="fs-5 text-primary" id="spaTotalDisplay">0</b>
        </div>
        <?php if (!$locked): ?>
        <div class="mt-3 d-flex gap-2 justify-content-end">
          <a class="btn btn-outline-secondary" href="<?= url('spa/index.php') ?>">Hủy</a>
          <button class="btn btn-primary"><i class="bi bi-floppy"></i>Lưu phiếu Spa</button>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</fieldset></form>

<?php if ($id > 0): $dt = $spa['duyet_trangthai'] ?? 'KHONG_CAN'; ?>
<section class="panel mt-4">
  <h3 class="panel-title"><i class="bi bi-shield-check text-primary"></i>Duyệt dự toán &amp; nghiệm thu</h3>
  <div class="detail-meta mb-3" style="grid-template-columns:repeat(auto-fit,minmax(190px,1fr))">
    <div class="meta-box"><small>Người lập phiếu</small><b><?= e($names[(int)($spa['nguoi_lap'] ?? 0)] ?? '—') ?></b></div>
    <div class="meta-box"><small>Người cập nhật tiến độ gần nhất</small><b><?= e($names[(int)($spa['nguoi_capnhat_cuoi'] ?? 0)] ?? '—') ?></b></div>
    <div class="meta-box"><small>Dự toán / chi phí hiện tại</small><b><?= e(money($spaAmount)) ?></b></div>
    <div class="meta-box"><small>Hạn mức tự duyệt</small><b><?= e(money($spaLimit)) ?></b></div>
    <div class="meta-box"><small>Duyệt dự toán</small><b><span class="status-badge <?= e(spa_approval_classes()[$dt] ?? 'status-new') ?>"><?= e($needApproval || $dt !== 'KHONG_CAN' ? (spa_approval_labels()[$dt] ?? $dt) : 'Trong hạn mức') ?></span></b></div>
    <?php if ($spa['trangthai'] === 'DONE'): ?><div class="meta-box"><small>Người nghiệm thu</small><b><?= e($names[(int)($spa['nguoi_nghiemthu'] ?? 0)] ?? '—') ?></b></div><?php endif; ?>
  </div>
  <?php if (!empty($spa['ghichu_duyet'])): ?><div class="small text-muted mb-3">Ghi chú duyệt: <?= e($spa['ghichu_duyet']) ?></div><?php endif; ?>
  <?php if ($isOpenSpa): ?>
  <div class="d-flex flex-wrap gap-3 align-items-start">
    <?php if ($needApproval && in_array($dt, ['KHONG_CAN', 'TU_CHOI'], true) && can('spa.sua')): ?>
      <form method="post" action="<?= url('spa/approval.php') ?>"><?= csrf_field() ?><input type="hidden" name="maphieuspa" value="<?= $id ?>"><input type="hidden" name="action" value="submit"><button class="btn btn-outline-primary"><i class="bi bi-send"></i>Trình duyệt dự toán</button></form>
    <?php endif; ?>
    <?php if ($dt === 'CHO_DUYET' && can('spa.duyet')): ?>
      <?php if (in_array($nvNow, [(int)$spa['nguoi_lap'], (int)$spa['nguoi_trinh']], true) && (int)policy_value($pdo, 'MAKER_CHECKER', 1) === 1): ?>
        <div class="text-muted small align-self-center">Đang chờ người khác (không phải người lập/người trình) duyệt.</div>
      <?php else: ?>
      <form method="post" action="<?= url('spa/approval.php') ?>" class="d-flex flex-wrap gap-2 align-items-end"><?= csrf_field() ?><input type="hidden" name="maphieuspa" value="<?= $id ?>">
        <div><label class="form-label">Ghi chú duyệt</label><input class="form-control" name="ghichu_duyet" maxlength="255" placeholder="Bắt buộc khi từ chối"></div>
        <button name="action" value="approve" class="btn btn-success"><i class="bi bi-check2-circle"></i>Duyệt</button>
        <button name="action" value="reject" class="btn btn-outline-danger"><i class="bi bi-x-circle"></i>Từ chối</button></form>
      <?php endif; ?>
    <?php elseif ($dt === 'CHO_DUYET'): ?><div class="text-muted small align-self-center">Đang chờ quản lý duyệt dự toán.</div><?php endif; ?>
    <?php if (can('spa.nghiemthu') && $sodMsg === null): ?>
      <form method="post" action="<?= url('spa/accept.php') ?>" onsubmit="return confirm('Nghiệm thu phiếu spa? Chi phí sẽ vào sổ và tính vào giá vốn xe, phiếu bị khóa.')"><?= csrf_field() ?><input type="hidden" name="maphieuspa" value="<?= $id ?>" class="d-none">
        <div class="d-flex flex-wrap gap-2 align-items-end">
          <div><label class="form-label">Thanh toán cho gara</label><select class="form-select" name="cach_tra" id="cachTra"><option value="bank">Trả ngay – chuyển khoản</option><option value="cash">Trả ngay – tiền mặt</option><option value="no">Ghi nợ gara (trả sau)</option></select></div>
          <div id="hanTraBox" style="display:none"><label class="form-label">Hạn trả gara</label><input class="form-control" type="date" name="han_tra" value="<?= e(date('Y-m-d', strtotime('+15 days'))) ?>" min="<?= e(date('Y-m-d')) ?>"></div>
          <button class="btn btn-primary"><i class="bi bi-patch-check"></i>Nghiệm thu</button>
        </div></form>
      <script>(function(){var s=document.getElementById('cachTra'),b=document.getElementById('hanTraBox');if(s&&b){s.addEventListener('change',function(){b.style.display=s.value==='no'?'block':'none';});}})();</script>
    <?php elseif (can('spa.nghiemthu')): ?><div class="text-muted small align-self-center"><i class="bi bi-info-circle"></i> Bạn không nghiệm thu được phiếu này: <?= e($sodMsg) ?></div><?php endif; ?>
  </div>
  <?php endif; ?>
</section>
<?php endif; ?>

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
function recalcSpaTotal(){
  let total = 0;
  const p = window.tdcParseMoney || (x => parseFloat(x.value || 0) || 0);
  document.querySelectorAll('.spa-cost').forEach(i => total += p(i));
  document.getElementById('spaTotalDisplay').textContent = formatMoneyText(total);
}
document.addEventListener('input', function(e){ if (e.target.classList.contains('spa-cost')) recalcSpaTotal(); });
document.getElementById('addSpaRow').addEventListener('click', function(){
  const tr = document.createElement('tr');
  tr.innerHTML = `<td><input class="form-control" name="hangmuc_congviec[]" required></td><td><input class="form-control spa-cost" type="text" name="chiphi_thucte[]" data-money value="0" placeholder="0"></td><td><input class="form-control" name="ghichu_ct[]"></td><td><button class="btn btn-sm btn-outline-danger" type="button" onclick="this.closest('tr').remove(); recalcSpaTotal();"><i class="bi bi-trash3"></i></button></td>`;
  document.querySelector('#spaDetailTable tbody').appendChild(tr);
  recalcSpaTotal();
});
document.getElementById('btnSyncSpaEst')?.addEventListener('click', function(){
  let total = 0;
  const p = window.tdcParseMoney || (x => parseFloat(x.value || 0) || 0);
  document.querySelectorAll('.spa-cost').forEach(i => total += p(i));
  const est = document.getElementById('spaEstInput');
  if (est) { est.value = total; if (window.tdcFormatMoneyInput) window.tdcFormatMoneyInput(est); }
});
recalcSpaTotal();
</script>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
