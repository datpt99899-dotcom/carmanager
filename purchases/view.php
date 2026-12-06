<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/purchase.php';
require_once __DIR__ . '/../config/views_data.php';
require_perm('mua.xem');
purchase_expire_due($pdo);

$id = (int)($_GET['id'] ?? 0);
$data = purchase_view_load($pdo, $id);
if (!$data) { flash_set('error', 'Không tìm thấy đề xuất mua.'); redirect('purchases/index.php'); }
extract($data);

$labels = purchase_status_labels();
$classes = purchase_status_classes();
$seeMoney = can('mua.tao') || can('mua.duyet') || can('mua.chi') || can('mua.hoantat');

$status = $p['trangthai'];
$today = date('Y-m-d');
$expired = $status === 'DA_DUYET' && $p['han_hieu_luc'] && $p['han_hieu_luc'] < $today;
$mucLabel = ['BINH_THUONG' => 'Bình thường', 'LUU_Y' => 'Cần lưu ý', 'NGHIEM_TRONG' => 'Nghiêm trọng'];
$kqLabel = ['DAT' => 'Đạt', 'DAT_CO_DIEU_KIEN' => 'Đạt có điều kiện', 'KHONG_DAT' => 'Không đạt'];

// Stepper 5 bước quy trình thu mua
$stepIdx = match ($status) {
  'NHAP', 'CAN_BO_SUNG' => ($inspections && $ver && !(int)$ver['dakhoa']) ? 1 : 0,
  'CHO_DUYET' => 2,
  'DA_DUYET' => 3,
  'HOAN_TAT' => 4,
  default => -1,
};
$buySteps = ['Lập đề xuất', 'Kiểm định & Dự toán', 'Trình duyệt', 'Chi cọc / Mua xe', 'Đã nhập kho'];
$title = 'Đề xuất mua ' . doc_code('PN', $id);
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div class="d-flex align-items-center gap-2 flex-wrap">
    <h1 class="page-title"><?= e($p['hangxe'] . ' ' . $p['dongxe']) ?></h1>
    <span class="doc-code"><?= e(doc_code('PN', $id)) ?></span>
    <span class="status-badge <?= e($classes[$status] ?? 'status-new') ?>"><?= e($labels[$status] ?? $status) ?></span>
    <?php if ($expired): ?><span class="status-badge status-cancel">Quá hạn hiệu lực</span><?php endif; ?>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <?php if (in_array($status, ['NHAP', 'CAN_BO_SUNG'], true) && can('kiemdinh.tao')): ?>
      <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalInspection"><i class="bi bi-wrench-adjustable"></i>Ghi kiểm định</button>
    <?php endif; ?>
    <?php if ($status === 'NHAP' && can('mua.tao')): ?>
      <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalVersion"><i class="bi bi-calculator"></i>Lập dự toán</button>
      <?php if ($inspections && $ver && !(int)$ver['dakhoa']): ?>
        <form method="post" action="<?= url('purchases/action.php') ?>" class="d-inline" onsubmit="return confirm('Trình duyệt đề xuất này? Phiên bản dự toán sẽ được khóa.');">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="submit">
          <button class="btn btn-primary"><i class="bi bi-send"></i>Trình duyệt</button>
        </form>
      <?php endif; ?>
      <a class="btn btn-outline-secondary" href="<?= url('purchases/form.php?id=' . $id) ?>"><i class="bi bi-pencil"></i>Sửa</a>
    <?php endif; ?>
    <?php if ($status === 'CHO_DUYET' && can('mua.duyet')): ?>
      <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#modalDecide"><i class="bi bi-check2-circle"></i>Xét duyệt đề xuất</button>
    <?php endif; ?>
    <?php if ($status === 'DA_DUYET' && !$expired): ?>
      <?php if (can('mua.chi')): ?><button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalPayDep"><i class="bi bi-cash"></i>Chi cọc chủ xe</button><?php endif; ?>
      <?php if (can('mua.hoantat')): ?><button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#modalCompleteBuy"><i class="bi bi-box-arrow-in-down"></i>Hoàn tất nhập kho</button><?php endif; ?>
    <?php endif; ?>
    <?php if (in_array($p['trangthai_xe'], ['NEW', 'SPA', 'READY'], true) && can('xe.xem')): ?>
      <a class="btn btn-outline-primary" href="<?= url('cars/view.php?id=' . (int)$p['maxe']) ?>">Xem xe trong kho →</a>
    <?php endif; ?>
    <a class="btn btn-outline-secondary" href="<?= url('purchases/index.php') ?>"><i class="bi bi-arrow-left"></i>Danh sách</a>
  </div>
</div>

<?php if ($stepIdx >= 0): ?>
<div class="lc-stepper">
  <?php foreach ($buySteps as $idx => $lb): $cls = $idx < $stepIdx ? 'is-done' : ($idx === $stepIdx ? 'is-current' : ''); ?>
    <?php if ($idx > 0): ?><i class="bi bi-chevron-right lc-sep"></i><?php endif; ?>
    <span class="lc-step <?= $cls ?>"><span class="num"><?= $idx < $stepIdx ? '<i class="bi bi-check2"></i>' : ($idx + 1) ?></span><?= e($lb) ?></span>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Khối tóm tắt gọn trên 1 hàng -->
<div class="row g-3 mb-3">
  <div class="col-xl-6">
    <section class="panel h-100">
      <h3 class="panel-title mb-2"><i class="bi bi-car-front text-primary"></i>Thông tin xe &amp; Chủ xe</h3>
      <div class="detail-meta mb-0">
        <div class="meta-box"><small>Biển số · Năm</small><b><?= e($p['bienso'] . ' (' . $p['namsanxuat'] . ')') ?></b></div>
        <div class="meta-box"><small>Số khung · ODO</small><b><?= e($p['sokhung']) ?> · <?= number_format((int)$p['odo'], 0, ',', '.') ?> km</b></div>
        <div class="meta-box"><small>Chủ xe</small><b><?= e($p['tenchuxe']) ?> · <?= e($p['sdt_chuxe']) ?></b></div>
        <div class="meta-box"><small>Giấy tờ mua bán</small><b><?= e(['cong_chung' => 'Công chứng', 'uy_quyen' => 'Ủy quyền', 'viet_tay' => 'Viết tay', 'khac' => 'Khác'][$p['hinhthucgiayto']] ?? '—') ?></b></div>
        <?php if ($seeMoney): ?><div class="meta-box"><small>Chủ xe chào giá</small><b><?= $p['giachao'] !== null ? e(money($p['giachao'])) : '—' ?></b></div><?php endif; ?>
        <div class="meta-box"><small>Người lập<?= $p['nguoiduyet_ten'] ? ' · Duyệt' : '' ?></small><b><?= e($p['nguoilap'] . ($p['nguoiduyet_ten'] ? ' · ' . $p['nguoiduyet_ten'] : '')) ?></b></div>
      </div>
      <?php if ($p['lydo_duyet']): ?><div class="small text-muted mt-2"><b>Ý kiến duyệt:</b> <?= e($p['lydo_duyet']) ?></div><?php endif; ?>
    </section>
  </div>

  <?php if ($seeMoney): ?>
  <div class="col-xl-6">
    <section class="panel h-100">
      <div class="panel-head mb-2">
        <h3 class="panel-title"><i class="bi bi-calculator text-primary"></i>Dự toán hiệu lực <?= $ver ? '(v' . (int)$ver['sophienban'] . ')' : '' ?></h3>
        <?php if ((float)$p['tiencoc_mua'] > 0): ?><span class="status-badge status-deposited">Đã cọc chủ xe: <?= e(money($p['tiencoc_mua'])) ?></span><?php endif; ?>
      </div>
      <?php if ($ver): ?>
      <div class="detail-meta mb-0">
        <div class="meta-box"><small>Giá đề xuất mua</small><b class="text-primary"><?= e(money($ver['gia_dexuat_mua'])) ?></b></div>
        <div class="meta-box"><small>Trần mua tối đa</small><b><?= e(money($ver['gia_mua_toida'])) ?></b></div>
        <div class="meta-box"><small>Giá bán kỳ vọng</small><b><?= e(money($ver['gia_ban_kyvong'])) ?></b></div>
        <div class="meta-box"><small>Lợi nhuận gộp</small><b class="text-success"><?= e(money($gross)) ?></b></div>
        <div class="meta-box"><small>ROI dự kiến</small><b><?= $roi !== null ? e(number_format($roi, 1, ',', '.')) . '%' : '—' ?></b></div>
        <div class="meta-box"><small>Lãi ròng dự kiến</small><b><?= e(money($net)) ?></b></div>
      </div>
      <?php else: ?>
        <div class="empty-state py-3">Chưa lập dự toán giá mua.</div>
      <?php endif; ?>
    </section>
  </div>
  <?php endif; ?>
</div>

<!-- Tab chi tiết bên dưới + Các thao tác phụ gọn gàng -->
<div class="toolbar-strip">
  <ul class="nav tdc-tabs" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabKd" type="button">Biên bản kiểm định (<?= count($inspections) ?>)</button></li>
    <?php if ($seeMoney): ?><li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabVer" type="button">Các phiên bản dự toán (<?= count($versions) ?>)</button></li><?php endif; ?>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabEv" type="button">Lịch sử thao tác (<?= count($events) ?>)</button></li>
  </ul>

  <div class="d-flex gap-2">
    <?php if (in_array($status, ['CAN_BO_SUNG', 'DA_DUYET'], true) && can('mua.tao')): ?>
      <form method="post" action="<?= url('purchases/action.php') ?>" onsubmit="return confirm('Đưa đề xuất về Nháp để lập lại dự toán?');">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="reopen_edit">
        <button class="btn btn-sm btn-outline-secondary">Quay về Nháp</button>
      </form>
    <?php endif; ?>
    <?php if ((float)$p['tiencoc_mua'] > 0 && $status !== 'HOAN_TAT' && can('mua.chi')): ?>
      <button type="button" class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#modalRefundDep">Nhận lại cọc (<?= e(money($p['tiencoc_mua'])) ?>)</button>
    <?php endif; ?>
    <?php if (in_array($status, ['NHAP', 'CHO_DUYET', 'CAN_BO_SUNG', 'DA_DUYET'], true) && can('mua.huy')): ?>
      <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#modalCancelBuy">Hủy đề xuất</button>
    <?php endif; ?>
    <?php if (in_array($status, ['TU_CHOI', 'HET_HAN', 'DA_HUY'], true) && can('xe.molai')): ?>
      <form method="post" action="<?= url('purchases/action.php') ?>">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="reopen_new">
        <button class="btn btn-sm btn-outline-primary">Mở thành đề xuất mới</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<div class="tab-content">
  <div class="tab-pane fade show active" id="tabKd">
    <section class="panel">
      <?php if ($inspections): foreach ($inspections as $k): ?>
        <div class="border rounded-3 p-3 mb-2">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <div><b><?= e(date('d/m/Y', strtotime($k['ngaykiemdinh']))) ?></b> · KTV: <?= e($k['hoten']) ?><?= (int)$k['co_loi_nghiem_trong'] ? ' <span class="text-danger fw-bold ms-2">⚠ Có lỗi nghiêm trọng</span>' : '' ?></div>
            <span class="status-badge <?= $k['ketqua'] === 'KHONG_DAT' ? 'status-cancel' : ($k['ketqua'] === 'DAT' ? 'status-ready' : 'status-spa') ?>"><?= e($kqLabel[$k['ketqua']] ?? $k['ketqua']) ?></span>
          </div>
          <?php if ($k['ghichu']): ?><div class="small text-muted mb-2"><?= e($k['ghichu']) ?></div><?php endif; ?>
          <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Nhóm</th><th>Hạng mục</th><th>Tình trạng</th><th>Mức độ</th><?php if ($seeMoney): ?><th class="text-end">Dự kiến sửa</th><?php endif; ?></tr></thead><tbody>
          <?php foreach ($items[$k['makiemdinh']] as $it): ?>
            <tr><td><?= e($it['nhom']) ?></td><td><?= e($it['ten_hangmuc']) ?></td><td><?= e($it['tinhtrang'] ?? '—') ?></td><td><?= e($mucLabel[$it['mucdo']] ?? $it['mucdo']) ?></td><?php if ($seeMoney): ?><td class="text-end"><?= e(money($it['chiphi_dukien'])) ?></td><?php endif; ?></tr>
          <?php endforeach; ?>
          </tbody></table></div>
        </div>
      <?php endforeach; else: ?><div class="empty-state">Chưa có biên bản kiểm định kỹ thuật.</div><?php endif; ?>
    </section>
  </div>

  <?php if ($seeMoney): ?>
  <div class="tab-pane fade" id="tabVer">
    <section class="panel p-0 overflow-hidden">
      <?php if ($versions): ?>
      <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Phiên bản</th><th class="text-end">Đề xuất mua</th><th class="text-end">Bán kỳ vọng</th><th class="text-end">CP dọn xe</th><th class="text-end">CP bán</th><th class="text-end">LN mục tiêu</th><th class="text-end">Trần mua tối đa</th><th>Người lập</th></tr></thead><tbody>
        <?php foreach ($versions as $v): ?>
        <tr>
          <td><span class="doc-code">v<?= (int)$v['sophienban'] ?></span><?= (int)$v['dakhoa'] ? ' <i class="bi bi-lock-fill text-muted"></i>' : '' ?></td>
          <td class="text-end fw-bold"><?= e(money($v['gia_dexuat_mua'])) ?></td>
          <td class="text-end"><?= e(money($v['gia_ban_kyvong'])) ?></td>
          <td class="text-end"><?= e(money($v['chiphi_sau_mua'])) ?></td>
          <td class="text-end"><?= e(money($v['chiphi_ban'])) ?></td>
          <td class="text-end"><?= e(money($v['loinhuan_muctieu'])) ?></td>
          <td class="text-end fw-bold text-primary"><?= e(money($v['gia_mua_toida'])) ?></td>
          <td class="small"><?= e($v['hoten']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody></table></div>
      <?php else: ?><div class="empty-state">Chưa có phiên bản dự toán nào.</div><?php endif; ?>
    </section>
  </div>
  <?php endif; ?>

  <div class="tab-pane fade" id="tabEv">
    <section class="panel">
      <?php foreach ($events as $ev): ?>
        <div class="small border-bottom py-2"><b><?= e(date('d/m/Y H:i', strtotime($ev['thoigian']))) ?></b> · <?= e($ev['ten_hienthi'] ?? 'Hệ thống') ?> · <b><?= e(audit_action_label($ev['hanhdong'])) ?></b><?php $sm = audit_summary($ev['hanhdong'], $ev['chitiet'] ?? null); if ($sm !== ''): ?> <span class="text-muted">— <?= e($sm) ?></span><?php endif; ?></div>
      <?php endforeach; ?>
      <?php if (!$events): ?><div class="text-muted small">Chưa có lịch sử.</div><?php endif; ?>
    </section>
  </div>
</div>

<!-- Modal 1: Ghi nhận kiểm định -->
<?php if (in_array($status, ['NHAP', 'CAN_BO_SUNG'], true) && can('kiemdinh.tao')): ?>
<div class="modal fade" id="modalInspection" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <form method="post" action="<?= url('purchases/action.php') ?>" class="modal-content">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="add_inspection">
      <div class="modal-header"><h5 class="modal-title"><i class="bi bi-wrench-adjustable text-primary me-2"></i>Ghi nhận kiểm định kỹ thuật</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-2 mb-3">
          <div class="col-md-4"><label class="form-label">Ngày kiểm định</label><input class="form-control" type="date" name="ngaykiemdinh" max="<?= e($today) ?>" value="<?= e($today) ?>" required></div>
          <div class="col-md-4"><label class="form-label">Kết luận chung</label><select class="form-select" name="ketqua" required><?php foreach ($kqLabel as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-4"><label class="form-label">Nhận xét tổng quát</label><input class="form-control" name="note" maxlength="255" placeholder="VD: Máy nguyên bản, sơn dặm nhẹ"></div>
        </div>
        <div class="d-flex justify-content-between align-items-center mb-1">
          <span class="small text-muted">Checklist tiêu chuẩn xe cũ (chỉnh sửa trực tiếp hoặc thêm dòng):</span>
          <button type="button" class="btn btn-sm btn-outline-secondary py-0" id="btnAddKdRow">+ Thêm hạng mục</button>
        </div>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0" id="kdItemsTable"><thead><tr><th>Nhóm</th><th>Hạng mục *</th><th>Tình trạng</th><th>Mức độ</th><th>Chi phí dự kiến (đ)</th><th></th></tr></thead><tbody>
        <?php
        $defaultKdRows = [
          ['Động cơ & Hộp số', 'Máy số, hộp số, két nước', 'Nguyên bản, hoạt động êm'],
          ['Khung gầm & Thân vỏ', 'Keo chỉ, cột kèo, nước sơn', 'Keo chỉ zin, không đâm đụng'],
          ['Nội thất & Điện', 'Ghế da, điều hòa, điện tử', 'Hoạt động tốt'],
          ['Pháp lý & Số khung', 'Đăng ký, đăng kiểm, số khung/máy', 'Trùng khớp hồ sơ gốc'],
        ];
        foreach ($defaultKdRows as [$defNhom, $defTen, $defTt]): ?>
          <tr>
            <td><input class="form-control form-control-sm" name="hm_nhom[]" value="<?= e($defNhom) ?>" maxlength="50"></td>
            <td><input class="form-control form-control-sm" name="hm_ten[]" value="<?= e($defTen) ?>" maxlength="100"></td>
            <td><input class="form-control form-control-sm" name="hm_tinhtrang[]" value="<?= e($defTt) ?>" maxlength="100"></td>
            <td><select class="form-select form-select-sm" name="hm_mucdo[]"><?php foreach ($mucLabel as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></td>
            <td><input class="form-control form-control-sm" name="hm_chiphi[]" data-money value="0"></td>
            <td><button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" onclick="if(document.querySelectorAll('#kdItemsTable tbody tr').length>1)this.closest('tr').remove()"><i class="bi bi-x"></i></button></td>
          </tr>
        <?php endforeach; ?>
        </tbody></table></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Đóng</button><button class="btn btn-primary">Lưu biên bản</button></div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- Modal 2: Lập dự toán mua -->
<?php if ($status === 'NHAP' && can('mua.tao')): ?>
<div class="modal fade" id="modalVersion" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <form method="post" action="<?= url('purchases/action.php') ?>" class="modal-content">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="add_version">
      <div class="modal-header"><h5 class="modal-title"><i class="bi bi-calculator text-primary me-2"></i>Lập dự toán thu mua <span class="help-tip" title="Giá mua tối đa = Giá bán kỳ vọng − Chi phí sau mua − Chi phí bán − Chi phí vốn/thuế − Lợi nhuận mục tiêu">?</span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label">Giá đề xuất mua (đ) *</label><input class="form-control" name="gia_dexuat_mua" data-money required value="<?= e($ver['gia_dexuat_mua'] ?? '') ?>"></div>
          <div class="col-md-6"><label class="form-label">Giá bán kỳ vọng (đ) *</label><input class="form-control" name="gia_ban_kyvong" data-money required value="<?= e($ver['gia_ban_kyvong'] ?? '') ?>"></div>
          <div class="col-md-6"><label class="form-label">Chi phí dọn/spa dự kiến (đ)</label><input class="form-control" name="chiphi_sau_mua" data-money required value="<?= e($ver ? $ver['chiphi_sau_mua'] : ($suggest > 0 ? $suggest : 0)) ?>"></div>
          <div class="col-md-6"><label class="form-label">Chi phí bán hàng dự kiến (đ)</label><input class="form-control" name="chiphi_ban" data-money required value="<?= e($ver['chiphi_ban'] ?? 0) ?>"></div>
          <div class="col-md-6"><label class="form-label">Chi phí vốn / thuế (đ)</label><input class="form-control" name="chiphi_von_thue" data-money required value="<?= e($ver['chiphi_von_thue'] ?? 0) ?>"></div>
          <div class="col-md-6"><label class="form-label">Lợi nhuận mục tiêu (đ)</label><input class="form-control" name="loinhuan_muctieu" data-money required value="<?= e($ver['loinhuan_muctieu'] ?? 0) ?>"></div>
          <div class="col-12"><label class="form-label">Ghi chú dự toán</label><input class="form-control" name="note" maxlength="255"></div>
          <div class="col-12">
            <div class="p-2 px-3 rounded-3 border d-flex justify-content-between align-items-center flex-wrap gap-2 small" style="background:var(--panel-2)" id="verLiveSummary">
              <span>Trần mua tối đa: <b class="text-primary" id="verMaxBuy">—</b></span>
              <span>Lãi gộp dự kiến: <b class="text-success" id="verGross">—</b></span>
              <span>ROI: <b id="verRoi">—</b></span>
              <span id="verStatusHint" class="fw-semibold"></span>
            </div>
          </div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Đóng</button><button class="btn btn-primary">Lưu dự toán</button></div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- Modal 3: Giám đốc / Quản lý xét duyệt -->
<?php if ($status === 'CHO_DUYET' && can('mua.duyet')): ?>
<div class="modal fade" id="modalDecide" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= url('purchases/action.php') ?>" class="modal-content">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
      <div class="modal-header"><h5 class="modal-title"><i class="bi bi-shield-check text-success me-2"></i>Xét duyệt đề xuất thu mua</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <?php if ($ver): ?><div class="alert alert-info py-2 small">Đề xuất mua: <b><?= e(money($ver['gia_dexuat_mua'])) ?></b> · Trần tối đa: <b><?= e(money($ver['gia_mua_toida'])) ?></b> · Lãi gộp dự kiến: <b><?= e(money($gross)) ?></b></div><?php endif; ?>
        <label class="form-label">Ý kiến phê duyệt / Lý do (bắt buộc nếu từ chối hoặc yêu cầu bổ sung)</label>
        <textarea class="form-control" name="note" rows="3" maxlength="255" placeholder="Nhập ghi chú chỉ đạo..."></textarea>
      </div>
      <div class="modal-footer justify-content-between">
        <button name="action" value="reject" class="btn btn-outline-danger" onclick="return confirm('Từ chối đề xuất mua này?')">Từ chối</button>
        <div class="d-flex gap-2">
          <button name="action" value="need_more" class="btn btn-outline-warning">Yêu cầu bổ sung</button>
          <button name="action" value="approve" class="btn btn-success"><i class="bi bi-check2-circle me-1"></i>Phê duyệt mua</button>
        </div>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- Modal 4: Chi cọc chủ xe -->
<?php if ($status === 'DA_DUYET' && !$expired && can('mua.chi')): ?>
<div class="modal fade" id="modalPayDep" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= url('purchases/action.php') ?>" class="modal-content">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="pay_deposit">
      <div class="modal-header"><h5 class="modal-title">Chi tiền đặt cọc cho chủ xe</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-7"><label class="form-label">Số tiền cọc (đ) *</label><input class="form-control" name="sotien" data-money required placeholder="VD: 30.000.000"></div>
          <div class="col-md-5"><label class="form-label">Hình thức chi</label><select class="form-select" name="hinhthuc"><option value="bank">Chuyển khoản</option><option value="cash">Tiền mặt</option></select></div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Đóng</button><button class="btn btn-primary">Xác nhận chi cọc</button></div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- Modal 5: Hoàn tất mua & nhập kho -->
<?php if ($status === 'DA_DUYET' && !$expired && can('mua.hoantat')): ?>
<div class="modal fade" id="modalCompleteBuy" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= url('purchases/action.php') ?>" class="modal-content" onsubmit="return confirm('Xác nhận hoàn tất mua và đưa xe vào kho?');">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="complete">
      <div class="modal-header"><h5 class="modal-title"><i class="bi bi-box-arrow-in-down text-success me-2"></i>Hoàn tất thu mua &amp; nhập kho</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-7"><label class="form-label">Giá mua chốt thực tế (đ) *</label><input class="form-control" name="giamua_thucte" data-money required value="<?= e($ver['gia_dexuat_mua'] ?? '') ?>"></div>
          <div class="col-md-5"><label class="form-label">Hình thức thanh toán</label><select class="form-select" name="hinhthuc"><option value="bank">Chuyển khoản</option><option value="cash">Tiền mặt</option></select></div>
          <div class="col-6"><label class="form-label">Ngày mua *</label><input class="form-control" type="date" name="ngaymua" max="<?= e($today) ?>" value="<?= e($today) ?>" required></div>
          <div class="col-6"><label class="form-label">Ngày công chứng</label><input class="form-control" type="date" name="ngaycongchung"></div>
          <div class="col-6"><label class="form-label">Trả ngay hôm nay (bỏ trống = trả đủ)</label><input class="form-control" name="thanhtoan_ngay" data-money></div>
          <div class="col-6"><label class="form-label">Hạn trả phần nợ lại (nếu có)</label><input class="form-control" type="date" name="han_tra" min="<?= e($today) ?>"></div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Đóng</button><button class="btn btn-success">Nhập xe vào kho</button></div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- Modal phụ: Hoàn cọc / Hủy đề xuất -->
<?php if ((float)$p['tiencoc_mua'] > 0 && $status !== 'HOAN_TAT' && can('mua.chi')): ?>
<div class="modal fade" id="modalRefundDep" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= url('purchases/action.php') ?>" class="modal-content">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="refund_deposit">
      <div class="modal-header"><h5 class="modal-title">Ghi nhận chủ xe hoàn lại tiền cọc</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="mb-3"><label class="form-label">Hình thức nhận tiền</label><select class="form-select" name="hinhthuc"><option value="bank">Chuyển khoản</option><option value="cash">Tiền mặt</option></select></div>
        <div><label class="form-label">Lý do hoàn cọc *</label><input class="form-control" name="note" required minlength="5" maxlength="255"></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Đóng</button><button class="btn btn-warning">Xác nhận thu lại <?= e(money($p['tiencoc_mua'])) ?></button></div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php if (in_array($status, ['NHAP', 'CHO_DUYET', 'CAN_BO_SUNG', 'DA_DUYET'], true) && can('mua.huy')): ?>
<div class="modal fade" id="modalCancelBuy" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= url('purchases/action.php') ?>" class="modal-content">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="cancel">
      <div class="modal-header"><h5 class="modal-title text-danger">Hủy đề xuất thu mua</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body"><label class="form-label">Lý do hủy đề xuất *</label><input class="form-control" name="note" required minlength="5" maxlength="255" placeholder="VD: Chủ xe đổi ý không bán nữa"></div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Đóng</button><button class="btn btn-danger">Xác nhận hủy</button></div>
    </form>
  </div>
</div>
<?php endif; ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var addKdBtn = document.getElementById('btnAddKdRow');
  if (addKdBtn) {
    addKdBtn.addEventListener('click', function () {
      var tb = document.querySelector('#kdItemsTable tbody');
      if (!tb) return;
      var tr = document.createElement('tr');
      tr.innerHTML = '<td><input class="form-control form-control-sm" name="hm_nhom[]" placeholder="Nhóm..." maxlength="50"></td>'
        + '<td><input class="form-control form-control-sm" name="hm_ten[]" placeholder="Tên hạng mục..." maxlength="100"></td>'
        + '<td><input class="form-control form-control-sm" name="hm_tinhtrang[]" maxlength="100"></td>'
        + '<td><select class="form-select form-select-sm" name="hm_mucdo[]"><option value="BINH_THUONG">Bình thường</option><option value="LUU_Y">Cần lưu ý</option><option value="NGHIEM_TRONG">Nghiêm trọng</option></select></td>'
        + '<td><input class="form-control form-control-sm" name="hm_chiphi[]" data-money value="0"></td>'
        + '<td><button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" onclick="if(document.querySelectorAll(\'#kdItemsTable tbody tr\').length>1)this.closest(\'tr\').remove()"><i class="bi bi-x"></i></button></td>';
      tb.appendChild(tr);
    });
  }

  var modalVer = document.getElementById('modalVersion');
  if (modalVer) {
    var fmtShort = function (n) {
      var s = n < 0 ? '-' : '', a = Math.abs(Math.round(n));
      if (a === 0) return '0';
      var ty = Math.floor(a / 1e9), tr = Math.floor((a % 1e9) / 1e6), ng = Math.floor((a % 1e6) / 1e3);
      var p = [];
      if (ty > 0) p.push(ty + ' tỷ');
      if (tr > 0) p.push(tr + ' triệu');
      if (ng > 0 && ty === 0) p.push(ng + ' nghìn');
      return p.length ? (s + p.join(' ')) : (s + a + ' đ');
    };
    var calcVer = function () {
      var pm = window.tdcParseMoney || function (el) { return Number(String(el.value || '').replace(/[^\d]/g, '')) || 0; };
      var dx = pm(modalVer.querySelector('[name="gia_dexuat_mua"]') || {});
      var kv = pm(modalVer.querySelector('[name="gia_ban_kyvong"]') || {});
      var sm = pm(modalVer.querySelector('[name="chiphi_sau_mua"]') || {});
      var cb = pm(modalVer.querySelector('[name="chiphi_ban"]') || {});
      var vt = pm(modalVer.querySelector('[name="chiphi_von_thue"]') || {});
      var mt = pm(modalVer.querySelector('[name="loinhuan_muctieu"]') || {});
      var maxBuy = kv - sm - cb - vt - mt;
      var gross = kv - dx - sm;
      var roi = (dx + sm) > 0 ? (gross / (dx + sm) * 100) : 0;
      document.getElementById('verMaxBuy').textContent = kv > 0 ? fmtShort(maxBuy) : '—';
      document.getElementById('verGross').textContent = (kv > 0 && dx > 0) ? fmtShort(gross) : '—';
      document.getElementById('verRoi').textContent = (kv > 0 && dx > 0) ? roi.toFixed(1).replace('.', ',') + '%' : '—';
      var hint = document.getElementById('verStatusHint');
      if (kv > 0 && dx > 0) {
        if (dx <= maxBuy) { hint.className = 'fw-semibold text-success'; hint.textContent = '✓ Đạt trần mua'; }
        else { hint.className = 'fw-semibold text-danger'; hint.textContent = '⚠ Vượt trần ' + fmtShort(dx - maxBuy); }
      } else { hint.textContent = ''; }
    };
    modalVer.addEventListener('input', calcVer);
    modalVer.addEventListener('shown.bs.modal', calcVer);
  }
});
</script>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
