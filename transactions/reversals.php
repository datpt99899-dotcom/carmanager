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
$sL = reversal_status_labels(); $sC = reversal_status_classes();
$title = 'Đảo đơn bán';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div><h1 class="page-title">Đảo đơn bán</h1>
    <p class="page-subtitle">Đơn đã bán chỉ được đảo qua đề xuất có lý do và được chủ showroom duyệt (khác người đề xuất). Khi duyệt: hoàn tiền đã thu, hủy phải thu còn mở, xe về kho, giá vốn chốt giữ nguyên.</p></div>
  <a class="btn btn-outline-secondary" href="<?= url('transactions/index.php') ?>"><i class="bi bi-arrow-left"></i>Về Bán hàng</a>
</div>

<?php if (can('dao.dexuat')): ?>
<section class="panel mb-4">
  <h3 class="panel-title"><i class="bi bi-arrow-counterclockwise text-primary"></i>Đề xuất đảo đơn</h3>
  <form method="post" action="<?= url('transactions/reversal_action.php') ?>" class="row g-3 align-items-end"><?= csrf_field() ?><input type="hidden" name="action" value="request">
    <div class="col-lg-5"><label class="form-label">Đơn đã bán</label><select class="form-select" name="maphieuban" required><option value="">Chọn đơn…</option>
      <?php foreach ($soldRows as $r): ?><option value="<?= (int)$r['maphieuban'] ?>" <?= (int)($_GET['maphieuban'] ?? 0) === (int)$r['maphieuban'] ? 'selected' : '' ?>>#<?= (int)$r['maphieuban'] ?> – <?= e($r['hangxe'] . ' ' . $r['dongxe'] . ' (' . $r['bienso'] . ') – ' . $r['tenkhach'] . ' – ' . money($r['giaban_chot'])) ?></option><?php endforeach; ?></select></div>
    <div class="col-lg-5"><label class="form-label">Lý do đảo *</label><input class="form-control" name="lydo" required minlength="10" maxlength="255" placeholder="VD: Khách trả xe do phát hiện lỗi hộp số"></div>
    <div class="col-lg-2 d-grid"><button class="btn btn-outline-danger">Gửi đề xuất</button></div>
  </form>
</section>
<?php endif; ?>

<section class="panel">
  <h3 class="panel-title"><i class="bi bi-list-check text-primary"></i>Yêu cầu đảo đơn</h3>
  <?php if ($reqs): ?>
  <div class="table-responsive"><table class="table align-middle">
    <thead><tr><th>Mã</th><th>Đơn / Xe</th><th>Khách</th><th>Lý do</th><th>Đề xuất</th><th>Trạng thái</th><th class="text-end">Xử lý</th></tr></thead><tbody>
    <?php foreach ($reqs as $r): $self = $maker && (int)$r['nguoi_dexuat'] === $nv; ?>
      <tr>
        <td>#<?= (int)$r['madao'] ?></td>
        <td><b>#<?= (int)$r['maphieuban'] ?></b> · <?= e($r['hangxe'] . ' ' . $r['dongxe']) ?><div class="small text-muted"><?= e($r['bienso']) ?> · bán <?= e(money($r['giaban_chot'])) ?></div></td>
        <td><?= e($r['tenkhach']) ?></td>
        <td class="small" style="max-width:260px"><?= e($r['lydo']) ?><?php if ($r['ghichu_duyet']): ?><div class="text-muted mt-1">Duyệt: <?= e($r['ghichu_duyet']) ?></div><?php endif; ?></td>
        <td class="small"><?= e($r['ten_dx'] ?: '—') ?><div class="text-muted"><?= e(date('d/m/Y H:i', strtotime($r['ngay_dexuat']))) ?></div></td>
        <td><span class="status-badge <?= e($sC[$r['trangthai']] ?? 'status-new') ?>"><?= e($sL[$r['trangthai']] ?? $r['trangthai']) ?></span>
          <?php if ($r['trangthai'] === 'DA_DUYET'): ?><div class="small text-muted mt-1">Hoàn <?= e(money($r['sotien_hoan'])) ?> · <?= e($r['ten_duyet'] ?: '') ?></div><?php endif; ?></td>
        <td class="text-end">
          <?php if ($r['trangthai'] === 'CHO_DUYET' && can('dao.duyet')): ?>
            <?php if ($self): ?><span class="small text-muted">Chờ người khác duyệt</span>
            <?php else: ?>
            <form method="post" action="<?= url('transactions/reversal_action.php') ?>" class="d-flex flex-wrap gap-2 justify-content-end"><?= csrf_field() ?><input type="hidden" name="madao" value="<?= (int)$r['madao'] ?>">
              <input class="form-control form-control-sm" style="max-width:190px" name="ghichu_duyet" maxlength="255" placeholder="Ghi chú (bắt buộc khi từ chối)">
              <button name="action" value="approve" class="btn btn-sm btn-success" onclick="return confirm('Duyệt đảo đơn #<?= (int)$r['maphieuban'] ?>? Hệ thống sẽ hoàn tiền đã thu và đưa xe về kho.')">Duyệt</button>
              <button name="action" value="reject" class="btn btn-sm btn-outline-danger">Từ chối</button></form>
            <?php endif; ?>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?></tbody></table></div>
  <?php else: ?><div class="empty-state"><div class="empty-icon mx-auto"><i class="bi bi-arrow-counterclockwise"></i></div>Chưa có yêu cầu đảo đơn nào.</div><?php endif; ?>
</section>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
