<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/reversal.php';
require_perm('dao.xem');

$nv = get_current_employee_id($pdo);
$soldRows = $pdo->query("SELECT p.maphieuban, p.giaban_chot, p.ngayban, x.hangxe, x.dongxe, x.bienso, k.hoten AS tenkhach
                         FROM phieuban p JOIN xe x ON x.maxe = p.maxe JOIN khachhang k ON k.makhachhang = p.makhachhang
                         WHERE p.trangthai_giaodich = 'SOLD' AND NOT EXISTS (SELECT 1 FROM dao_don_ban d WHERE d.maphieuban = p.maphieuban AND d.trangthai = 'CHO_DUYET')
                         ORDER BY p.maphieuban DESC")->fetchAll();
$reqs = $pdo->query("SELECT d.*, p.giaban_chot, p.giavon_chot, x.hangxe, x.dongxe, x.bienso, k.hoten AS tenkhach, a.hoten AS ten_dx, b.hoten AS ten_duyet
                     FROM dao_don_ban d JOIN phieuban p ON p.maphieuban = d.maphieuban JOIN xe x ON x.maxe = p.maxe JOIN khachhang k ON k.makhachhang = p.makhachhang
                     LEFT JOIN nhanvien a ON a.manhanvien = d.nguoi_dexuat LEFT JOIN nhanvien b ON b.manhanvien = d.nguoi_duyet
                     ORDER BY (d.trangthai = 'CHO_DUYET') DESC, d.madao DESC")->fetchAll();
$maker = (int)policy_value($pdo, 'MAKER_CHECKER', 1) === 1;
$sL = reversal_status_labels();
$sC = reversal_status_classes();
$preSelect = (int)($_GET['maphieuban'] ?? 0);
$title = 'Đảo đơn bán';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <h1 class="page-title">Đảo đơn bán <span class="help-tip" title="Khi chủ showroom duyệt đảo đơn: tự động hoàn tiền đúng bên (khách / ngân hàng), hủy phải thu còn mở và đưa xe về kho.">?</span></h1>
  <div class="d-flex gap-2">
    <?php if (can('dao.dexuat') && $soldRows): ?>
      <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalReqReversal"><i class="bi bi-plus-lg"></i>Đề xuất đảo đơn</button>
    <?php endif; ?>
    <a class="btn btn-outline-secondary" href="<?= url('transactions/index.php') ?>"><i class="bi bi-arrow-left"></i>Giao dịch bán</a>
  </div>
</div>

<section class="panel p-0 overflow-hidden">
  <?php if ($reqs): ?>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Mã</th><th>Phiếu bán &amp; Xe</th><th>Khách hàng</th><th>Lý do đảo đơn</th><th>Người đề xuất</th><th>Trạng thái</th><th class="text-end">Phê duyệt</th></tr></thead>
      <tbody>
      <?php foreach ($reqs as $r): $self = $maker && (int)$r['nguoi_dexuat'] === $nv; ?>
        <tr>
          <td><span class="doc-code"><?= e(doc_code('DAO', $r['madao'])) ?></span></td>
          <td>
            <a class="doc-code" href="<?= url('transactions/index.php?maphieuban=' . (int)$r['maphieuban']) ?>"><?= e(doc_code('PB', $r['maphieuban'])) ?></a>
            <b class="ms-1"><?= e($r['hangxe'] . ' ' . $r['dongxe']) ?></b>
            <div class="small text-muted"><?= e($r['bienso']) ?> · giá bán <?= e(money($r['giaban_chot'])) ?></div>
          </td>
          <td><?= e($r['tenkhach']) ?></td>
          <td class="small" style="max-width:260px"><?= e($r['lydo']) ?><?php if ($r['ghichu_duyet']): ?><div class="text-muted mt-1">Ý kiến duyệt: <?= e($r['ghichu_duyet']) ?></div><?php endif; ?></td>
          <td class="small"><?= e($r['ten_dx'] ?: '—') ?><div class="text-muted"><?= e(date('d/m/Y H:i', strtotime($r['ngay_dexuat']))) ?></div></td>
          <td>
            <span class="status-badge <?= e($sC[$r['trangthai']] ?? 'status-new') ?>"><?= e($sL[$r['trangthai']] ?? $r['trangthai']) ?></span>
            <?php if ($r['trangthai'] === 'DA_DUYET'): ?><div class="small text-muted mt-1">Hoàn <?= e(money($r['sotien_hoan'])) ?> · <?= e($r['ten_duyet'] ?: '') ?></div><?php endif; ?>
          </td>
          <td class="text-end">
            <?php if ($r['trangthai'] === 'CHO_DUYET' && can('dao.duyet')): ?>
              <?php if ($self): ?><span class="small text-muted">Chờ Giám đốc khác duyệt</span>
              <?php else: ?>
              <form method="post" action="<?= url('transactions/reversal_action.php') ?>" class="d-inline-flex gap-1 align-items-center">
                <?= csrf_field() ?><input type="hidden" name="madao" value="<?= (int)$r['madao'] ?>">
                <input class="form-control form-control-sm" style="width:165px" name="ghichu_duyet" maxlength="255" placeholder="Ý kiến duyệt / từ chối">
                <button name="action" value="approve" class="btn btn-sm btn-success" onclick="return confirm('Xác nhận duyệt đảo đơn này? Hệ thống sẽ hoàn tiền và đưa xe về kho.')">Duyệt</button>
                <button name="action" value="reject" class="btn btn-sm btn-outline-danger">Từ chối</button>
              </form>
              <?php endif; ?>
            <?php else: ?><span class="text-muted small">—</span><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?><div class="empty-state"><div class="empty-icon mx-auto"><i class="bi bi-arrow-counterclockwise"></i></div>Chưa có yêu cầu đảo đơn bán nào.</div><?php endif; ?>
</section>

<?php if (can('dao.dexuat') && $soldRows): ?>
<div class="modal fade" id="modalReqReversal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= url('transactions/reversal_action.php') ?>" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="request">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-arrow-counterclockwise text-danger me-2"></i>Đề xuất đảo đơn đã bán</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label">Chọn phiếu đã bán *</label>
            <select class="form-select" name="maphieuban" required>
              <option value="">-- Chọn đơn --</option>
              <?php foreach ($soldRows as $r): ?>
                <option value="<?= (int)$r['maphieuban'] ?>" <?= $preSelect === (int)$r['maphieuban'] ? 'selected' : '' ?>><?= e(doc_code('PB', $r['maphieuban']) . ' · ' . $r['hangxe'] . ' ' . $r['dongxe'] . ' (' . $r['bienso'] . ') · KH: ' . $r['tenkhach'] . ' · ' . money($r['giaban_chot'])) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label">Lý do đảo đơn (tối thiểu 10 ký tự) *</label>
            <textarea class="form-control" name="lydo" rows="3" required minlength="10" maxlength="255" placeholder="VD: Khách trả lại xe theo thỏa thuận bảo hành..."></textarea>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Đóng</button>
        <button class="btn btn-danger">Gửi trình duyệt</button>
      </div>
    </form>
  </div>
</div>
<?php if ($preSelect > 0): ?>
<script>document.addEventListener('DOMContentLoaded',function(){new bootstrap.Modal(document.getElementById('modalReqReversal')).show();});</script>
<?php endif; ?>
<?php endif; ?>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
