<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_perm('giayto.xem');

$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM xe WHERE maxe = ?');
$st->execute([$id]);
$car = $st->fetch();
if (!$car) { flash_set('error', 'Không tìm thấy xe.'); redirect('cars/index.php'); }

$rows = $pdo->prepare('SELECT g.*, a.hoten AS ten_nhap, b.hoten AS ten_xm FROM giayto_xe g LEFT JOIN nhanvien a ON a.manhanvien = g.nguoitao LEFT JOIN nhanvien b ON b.manhanvien = g.nguoixacminh WHERE g.maxe = ?');
$rows->execute([$id]);
$docs = [];
foreach ($rows->fetchAll() as $r) $docs[$r['loai']] = $r;
$req = car_required_docs($pdo);
$blockers = car_ready_blockers($pdo, $id);
$locked = $car['trangthai'] === 'SOLD';
$xmL = giayto_xacminh_labels();
$xmC = giayto_xacminh_classes();
$title = 'Hồ sơ giấy tờ xe';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div class="d-flex align-items-center gap-2 flex-wrap">
    <h1 class="page-title">Giấy tờ xe · <?= e(car_title($car)) ?></h1>
    <span class="doc-code"><?= e($car['bienso']) ?></span>
  </div>
  <a class="btn btn-outline-secondary" href="<?= url('cars/view.php?id=' . $id) ?>"><i class="bi bi-arrow-left"></i>Chi tiết xe</a>
</div>

<?php if ($req): ?>
  <div class="alert <?= $blockers ? 'alert-warning' : 'alert-success' ?> py-2 small mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
      <?php if ($blockers): ?><i class="bi bi-exclamation-triangle-fill me-1"></i><b>Chưa đủ điều kiện mở bán:</b> <?= e(implode('; ', $blockers)) ?>.
      <?php else: ?><i class="bi bi-check2-circle me-1"></i><b>Đã đủ giấy tờ bắt buộc</b> — xe đủ điều kiện mở bán.<?php endif; ?>
    </div>
    <?php if (!$blockers && ($car['trangthai'] ?? '') === 'NEW' && can('xe.trangthai')): ?>
      <form method="post" action="<?= url('cars/status.php') ?>" class="m-0">
        <?= csrf_field() ?><input type="hidden" name="maxe" value="<?= $id ?>"><input type="hidden" name="to" value="READY">
        <button class="btn btn-sm btn-success"><i class="bi bi-check2-circle me-1"></i>Đưa lên bán ngay</button>
      </form>
    <?php endif; ?>
  </div>
<?php endif; ?>

<section class="panel p-0 overflow-hidden">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Loại giấy tờ</th><th>Số tham chiếu</th><th>Ngày cấp → Hết hạn</th><th>Trạng thái xác minh</th><th class="text-end">Thao tác</th></tr></thead>
      <tbody>
      <?php foreach (giayto_loai() as $c => $lb): $d = $docs[$c] ?? null; $isReq = in_array($c, $req, true); ?>
        <tr>
          <td>
            <b><?= e($lb) ?></b>
            <?php if ($isReq): ?><span class="badge text-bg-danger ms-1">Bắt buộc</span><?php endif; ?>
            <?php if ($d && !empty($d['ghichu'])): ?><div class="small text-muted"><?= e($d['ghichu']) ?></div><?php endif; ?>
          </td>
          <?php if ($d): $exp = $d['ngayhethan'] !== null && $d['ngayhethan'] < date('Y-m-d'); ?>
            <td><span class="doc-code"><?= e($d['so_tham_chieu'] ?: '—') ?></span></td>
            <td class="small text-nowrap">
              <?= $d['ngaycap'] ? e(date('d/m/Y', strtotime($d['ngaycap']))) : '—' ?> →
              <span class="<?= $exp ? 'text-danger fw-bold' : '' ?>"><?= $d['ngayhethan'] ? e(date('d/m/Y', strtotime($d['ngayhethan']))) . ($exp ? ' (Quá hạn)' : '') : 'Vô thời hạn' ?></span>
            </td>
            <td>
              <span class="status-badge <?= e($xmC[$d['trangthai_xacminh']] ?? 'status-new') ?>"><?= e($xmL[$d['trangthai_xacminh']] ?? $d['trangthai_xacminh']) ?></span>
              <div class="small text-muted mt-1"><?= e($d['ten_nhap'] ?: '—') ?><?= $d['ten_xm'] ? ' · Duyệt: ' . e($d['ten_xm']) : '' ?></div>
            </td>
            <td class="text-end text-nowrap">
              <?php if (!$locked): ?>
                <?php if (can('giayto.xacminh')): ?>
                  <form method="post" action="<?= url('cars/doc_action.php') ?>" class="d-inline">
                    <?= csrf_field() ?><input type="hidden" name="maxe" value="<?= $id ?>"><input type="hidden" name="loai" value="<?= e($c) ?>">
                    <button name="action" value="verify" class="btn btn-sm btn-outline-success" title="Xác minh đạt"><i class="bi bi-check2"></i> Đạt</button>
                    <button name="action" value="invalid" class="btn btn-sm btn-outline-warning" title="Đánh dấu không hợp lệ"><i class="bi bi-x-lg"></i></button>
                  </form>
                <?php endif; ?>
                <?php if (can('giayto.sua')): ?>
                  <button type="button" class="btn btn-sm btn-outline-secondary"
                          data-doc-code="<?= e($c) ?>" data-doc-name="<?= e($lb) ?>"
                          data-doc-ref="<?= e($d['so_tham_chieu'] ?? '') ?>"
                          data-doc-cap="<?= e($d['ngaycap'] ?? '') ?>"
                          data-doc-han="<?= e($d['ngayhethan'] ?? '') ?>"
                          data-doc-note="<?= e($d['ghichu'] ?? '') ?>"><i class="bi bi-pencil"></i></button>
                  <form method="post" action="<?= url('cars/doc_action.php') ?>" class="d-inline" onsubmit="return confirm('Xóa giấy tờ này?')">
                    <?= csrf_field() ?><input type="hidden" name="maxe" value="<?= $id ?>"><input type="hidden" name="loai" value="<?= e($c) ?>"><input type="hidden" name="action" value="delete">
                    <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash3"></i></button>
                  </form>
                <?php endif; ?>
              <?php endif; ?>
            </td>
          <?php else: ?>
            <td colspan="3" class="text-muted small"><?= $isReq ? '<span class="text-danger fw-semibold">Chưa bổ sung (đang chặn mở bán)</span>' : 'Chưa cập nhật' ?></td>
            <td class="text-end">
              <?php if (can('giayto.sua') && !$locked): ?>
                <button type="button" class="btn btn-sm btn-primary" data-doc-code="<?= e($c) ?>" data-doc-name="<?= e($lb) ?>" data-doc-ref="" data-doc-cap="" data-doc-han="" data-doc-note="">+ Nhập</button>
              <?php endif; ?>
            </td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<?php if (can('giayto.sua') && !$locked): ?>
<div class="modal fade" id="modalEditDoc" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= url('cars/doc_action.php') ?>" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="maxe" value="<?= $id ?>">
      <input type="hidden" name="loai" id="docCodeInput" value="">
      <div class="modal-header">
        <h5 class="modal-title" id="docModalTitle">Cập nhật giấy tờ</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label">Số giấy tờ <span class="help-tip" title="Để bảo mật thông tin chủ xe, hệ thống tự động che và chỉ lưu 4 ký tự cuối.">?</span></label>
            <input class="form-control" name="so_tham_chieu" id="docRefInput" maxlength="60" autocomplete="off" placeholder="Nhập số giấy tờ...">
          </div>
          <div class="col-6"><label class="form-label">Ngày cấp</label><input class="form-control" type="date" name="ngaycap" id="docCapInput"></div>
          <div class="col-6"><label class="form-label">Ngày hết hạn</label><input class="form-control" type="date" name="ngayhethan" id="docHanInput"></div>
          <div class="col-12"><label class="form-label">Ghi chú</label><input class="form-control" name="ghichu" id="docNoteInput" maxlength="255" placeholder="VD: Bản gốc đang giữ tại két showroom"></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Đóng</button>
        <button class="btn btn-primary">Lưu hồ sơ</button>
      </div>
    </form>
  </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('[data-doc-code]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.getElementById('docCodeInput').value = btn.dataset.docCode;
      document.getElementById('docModalTitle').textContent = btn.dataset.docName;
      var ref = document.getElementById('docRefInput');
      ref.value = '';
      ref.placeholder = btn.dataset.docRef ? ('Đang lưu: ' + btn.dataset.docRef + ' (bỏ trống = giữ nguyên)') : 'Nhập số giấy tờ...';
      document.getElementById('docCapInput').value = btn.dataset.docCap || '';
      document.getElementById('docHanInput').value = btn.dataset.docHan || '';
      document.getElementById('docNoteInput').value = btn.dataset.docNote || '';
      new bootstrap.Modal(document.getElementById('modalEditDoc')).show();
    });
  });
});
</script>
<?php endif; ?>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
