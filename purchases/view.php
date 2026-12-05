<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/purchase.php';
require_perm('mua.xem');
purchase_expire_due($pdo);

$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT p.*, x.bienso, x.sokhung, x.hangxe, x.dongxe, x.namsanxuat, x.odo, x.mausac, x.trangthai AS trangthai_xe, n.hoten AS nguoilap, d.hoten AS nguoiduyet_ten
                     FROM phieunhap p JOIN xe x ON x.maxe = p.maxe JOIN nhanvien n ON n.manhanvien = p.manhanvien LEFT JOIN nhanvien d ON d.manhanvien = p.nguoiduyet WHERE p.maphieunhap = ?');
$st->execute([$id]); $p = $st->fetch();
if (!$p) { flash_set('error', 'Không tìm thấy đề xuất mua.'); redirect('purchases/index.php'); }

$labels = purchase_status_labels(); $classes = purchase_status_classes();
$seeMoney = can('mua.tao') || can('mua.duyet') || can('mua.chi') || can('mua.hoantat');
$ver = purchase_latest_version($pdo, $id);
$vs = $pdo->prepare('SELECT v.*, n.hoten FROM phienban_dexuat v JOIN nhanvien n ON n.manhanvien = v.nguoitao WHERE v.maphieunhap = ? ORDER BY v.sophienban DESC'); $vs->execute([$id]); $versions = $vs->fetchAll();
$ks = $pdo->prepare('SELECT k.*, n.hoten FROM kiemdinh_xe k JOIN nhanvien n ON n.manhanvien = k.nguoikiemdinh WHERE k.maphieunhap = ? ORDER BY k.makiemdinh DESC'); $ks->execute([$id]); $inspections = $ks->fetchAll();
$items = [];
foreach ($inspections as $k) { $s = $pdo->prepare('SELECT * FROM hangmuc_kiemdinh WHERE makiemdinh = ? ORDER BY mahangmuc'); $s->execute([$k['makiemdinh']]); $items[$k['makiemdinh']] = $s->fetchAll(); }
$suggest = 0.0; if ($inspections) foreach ($items[$inspections[0]['makiemdinh']] as $it) $suggest += (float)$it['chiphi_dukien'];
$log = $pdo->prepare("SELECT k.thoigian, k.hanhdong, k.chitiet, t.tendangnhap FROM nhatky_hethong k LEFT JOIN taikhoan t ON t.mataikhoan = k.mataikhoan WHERE k.doituong = 'phieunhap' AND k.madoituong = ? ORDER BY k.manhatky DESC LIMIT 30");
$log->execute([$id]); $events = $log->fetchAll();

$status = $p['trangthai']; $today = date('Y-m-d');
$expired = $status === 'DA_DUYET' && $p['han_hieu_luc'] && $p['han_hieu_luc'] < $today;
$gross = $net = $roi = null;
if ($ver) {
  $gross = (float)$ver['gia_ban_kyvong'] - (float)$ver['gia_dexuat_mua'] - (float)$ver['chiphi_sau_mua'];
  $net = $gross - (float)$ver['chiphi_ban'] - (float)$ver['chiphi_von_thue'];
  $den = (float)$ver['gia_dexuat_mua'] + (float)$ver['chiphi_sau_mua']; $roi = $den > 0 ? $gross / $den * 100 : null;
}
$mucLabel = ['BINH_THUONG' => 'Bình thường', 'LUU_Y' => 'Cần lưu ý', 'NGHIEM_TRONG' => 'Nghiêm trọng'];
$kqLabel = ['DAT' => 'Đạt', 'DAT_CO_DIEU_KIEN' => 'Đạt có điều kiện', 'KHONG_DAT' => 'Không đạt'];
$title = 'Đề xuất mua #' . $id;
require_once __DIR__ . '/../partials/header.php';

function post_form(string $action, int $id, string $inner, string $btn, string $cls = 'btn-primary', string $confirm = ''): string {
  return '<form method="post" action="' . e(url('purchases/action.php')) . '" class="mb-3"' . ($confirm ? ' onsubmit="return confirm(\'' . e($confirm) . '\');"' : '') . '>'
    . csrf_field() . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="action" value="' . e($action) . '">' . $inner
    . '<button class="btn ' . e($cls) . '">' . e($btn) . '</button></form>';
}
$noteField = fn(string $ph, bool $req = false) => '<input class="form-control mb-2" name="note" maxlength="255" placeholder="' . e($ph) . '"' . ($req ? ' required minlength="5"' : '') . '>';
?>
<div class="page-head">
  <div><h1 class="page-title">Đề xuất mua #<?= (int)$id ?> – <?= e($p['hangxe'] . ' ' . $p['dongxe']) ?></h1>
    <p class="page-subtitle"><span class="status-badge <?= e($classes[$status] ?? 'status-new') ?>"><?= e($labels[$status] ?? $status) ?></span>
      <?php if ($expired): ?> <span class="text-danger fw-bold">QUÁ HẠN HIỆU LỰC – cần xử lý</span><?php endif; ?>
      · Xe: <?php echo can('xe.xem') ? '<a href="' . e(url('cars/view.php?id=' . (int)$p['maxe'])) . '">' . e($p['bienso']) . '</a>' : e($p['bienso']); ?> (<?= e(car_status_labels()[$p['trangthai_xe']] ?? $p['trangthai_xe']) ?>)</p></div>
  <div class="d-flex gap-2">
    <?php if ($status === 'NHAP' && can('mua.tao')): ?><a class="btn btn-outline-secondary" href="<?= url('purchases/form.php?id=' . $id) ?>">Sửa thông tin</a><?php endif; ?>
    <?php if (in_array($p['trangthai_xe'], ['NEW', 'SPA', 'READY'], true)): ?>
      <?php if (can('giayto.xem')): ?><a class="btn btn-outline-secondary" href="<?= url('cars/documents.php?id=' . (int)$p['maxe']) ?>"><i class="bi bi-folder-check me-1"></i>Giấy tờ xe</a><?php endif; ?>
      <?php if (can('spa.sua')): ?><a class="btn btn-outline-secondary" href="<?= url('spa/form.php?maxe=' . (int)$p['maxe']) ?>"><i class="bi bi-brush me-1"></i>Tạo phiếu spa</a><?php endif; ?>
    <?php endif; ?>
    <a class="btn btn-outline-secondary" href="<?= url('purchases/index.php') ?>">Danh sách</a>
  </div>
</div>

<div class="row g-4">
<div class="col-xl-8">
  <div class="card form-card mb-4"><h5 class="mb-3">Thông tin xe & chủ xe</h5>
    <div class="row g-2 small">
      <div class="col-6"><b>Số khung:</b> <?= e($p['sokhung']) ?></div><div class="col-6"><b>Năm SX:</b> <?= e($p['namsanxuat']) ?> · <b>ODO:</b> <?= e(number_format((int)$p['odo'], 0, ',', '.')) ?> km</div>
      <div class="col-6"><b>Chủ xe:</b> <?= e($p['tenchuxe']) ?></div><div class="col-6"><b>SĐT:</b> <?= e($p['sdt_chuxe']) ?></div>
      <div class="col-6"><b>Giấy tờ:</b> <?= e(['cong_chung' => 'Công chứng mua bán', 'uy_quyen' => 'Ủy quyền', 'viet_tay' => 'Hợp đồng viết tay', 'khac' => 'Khác'][$p['hinhthucgiayto']] ?? '—') ?></div>
      <?php if ($seeMoney): ?><div class="col-6"><b>Giá chủ xe chào:</b> <?= $p['giachao'] !== null ? e(money($p['giachao'])) : '—' ?></div><?php endif; ?>
      <div class="col-6"><b>Người lập:</b> <?= e($p['nguoilap']) ?></div>
      <?php if ($p['nguoiduyet_ten']): ?><div class="col-6"><b>Người duyệt:</b> <?= e($p['nguoiduyet_ten']) ?><?= $p['ngayduyet'] ? ' (' . e(date('d/m/Y H:i', strtotime($p['ngayduyet']))) . ')' : '' ?></div><?php endif; ?>
      <?php if ($p['han_hieu_luc']): ?><div class="col-6"><b>Hiệu lực đến:</b> <?= e(date('d/m/Y', strtotime($p['han_hieu_luc']))) ?></div><?php endif; ?>
      <?php if ($p['lydo_duyet']): ?><div class="col-12"><b>Ý kiến người duyệt:</b> <?= e($p['lydo_duyet']) ?></div><?php endif; ?>
      <?php if ($p['ghichu']): ?><div class="col-12"><b>Ghi chú:</b> <?= e($p['ghichu']) ?></div><?php endif; ?>
    </div></div>

  <?php if ($seeMoney): ?>
  <div class="card form-card mb-4"><h5 class="mb-3">Dự toán</h5>
    <?php if ($ver): ?>
    <div class="row g-3 mb-3">
      <div class="col-md-4"><div class="meta-box"><small>Giá đề xuất mua (v<?= (int)$ver['sophienban'] ?>)</small><b><?= e(money($ver['gia_dexuat_mua'])) ?></b></div></div>
      <div class="col-md-4"><div class="meta-box"><small>Giá mua tối đa</small><b><?= e(money($ver['gia_mua_toida'])) ?></b></div></div>
      <div class="col-md-4"><div class="meta-box"><small>Trạng thái dự toán</small><b><?= (int)$ver['dakhoa'] ? 'Đã khóa' : 'Chưa trình' ?></b></div></div>
      <div class="col-md-4"><div class="meta-box"><small>Lợi nhuận gộp</small><b><?= e(money($gross)) ?></b></div></div>
      <div class="col-md-4"><div class="meta-box"><small>ROI gộp</small><b><?= $roi !== null ? e(number_format($roi, 2, ',', '.')) . '%' : '—' ?></b></div></div>
      <div class="col-md-4"><div class="meta-box"><small>Lợi nhuận sau chi phí bán</small><b><?= e(money($net)) ?></b></div></div>
    </div>
    <div class="table-responsive"><table class="table table-sm"><thead><tr><th>Bản</th><th class="text-end">Đề xuất mua</th><th class="text-end">Bán kỳ vọng</th><th class="text-end">Sau mua</th><th class="text-end">CP bán</th><th class="text-end">LN mục tiêu</th><th class="text-end">Mua tối đa</th></tr></thead><tbody>
      <?php foreach ($versions as $v): ?><tr><td>v<?= (int)$v['sophienban'] ?><?= (int)$v['dakhoa'] ? ' 🔒' : '' ?></td><td class="text-end"><?= e(money($v['gia_dexuat_mua'])) ?></td><td class="text-end"><?= e(money($v['gia_ban_kyvong'])) ?></td><td class="text-end"><?= e(money($v['chiphi_sau_mua'])) ?></td><td class="text-end"><?= e(money($v['chiphi_ban'])) ?></td><td class="text-end"><?= e(money($v['loinhuan_muctieu'])) ?></td><td class="text-end"><b><?= e(money($v['gia_mua_toida'])) ?></b></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php else: ?><p class="text-muted">Chưa có dự toán.</p><?php endif; ?>

    <?php if ($status === 'NHAP' && can('mua.tao')): ?>
    <hr><h6>Lập dự toán mới <small class="text-muted">(giá mua tối đa = giá bán kỳ vọng − chi phí sau mua − chi phí bán − chi phí vốn/thuế − lợi nhuận mục tiêu)</small></h6>
    <?= post_form('add_version', $id, '<div class="row g-2 mb-2">'
      . implode('', array_map(fn($k, $lb, $def) => '<div class="col-md-4"><label class="form-label small">' . e($lb) . '</label><input class="form-control" type="number" min="0" step="1" name="' . $k . '" required value="' . e($def) . '"></div>',
          ['gia_dexuat_mua', 'gia_ban_kyvong', 'chiphi_sau_mua', 'chiphi_ban', 'chiphi_von_thue', 'loinhuan_muctieu'],
          ['Giá đề xuất mua (đ)', 'Giá bán kỳ vọng (đ)', 'Chi phí sau mua (đ) – gợi ý từ kiểm định', 'Chi phí bán hàng (đ)', 'Chi phí vốn/thuế (đ)', 'Lợi nhuận mục tiêu (đ)'],
          [$ver ? $ver['gia_dexuat_mua'] : '', $ver ? $ver['gia_ban_kyvong'] : '', $ver ? $ver['chiphi_sau_mua'] : ($suggest > 0 ? $suggest : 0), $ver ? $ver['chiphi_ban'] : 0, $ver ? $ver['chiphi_von_thue'] : 0, $ver ? $ver['loinhuan_muctieu'] : 0]))
      . '</div>' . $noteField('Ghi chú phiên bản (tuỳ chọn)'), 'Lưu dự toán mới', 'btn-outline-primary') ?>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <div class="card form-card mb-4"><h5 class="mb-3">Kiểm định kỹ thuật</h5>
    <?php foreach ($inspections as $k): ?>
      <div class="border rounded p-3 mb-3">
        <b><?= e(date('d/m/Y', strtotime($k['ngaykiemdinh']))) ?></b> · <?= e($k['hoten']) ?> · <span class="status-badge <?= $k['ketqua'] === 'KHONG_DAT' ? 'status-cancel' : ($k['ketqua'] === 'DAT' ? 'status-ready' : 'status-spa') ?>"><?= e($kqLabel[$k['ketqua']] ?? $k['ketqua']) ?></span>
        <?= (int)$k['co_loi_nghiem_trong'] ? ' <span class="text-danger fw-bold">⚠ có lỗi nghiêm trọng</span>' : '' ?>
        <?php if ($k['ghichu']): ?><div class="small text-muted"><?= e($k['ghichu']) ?></div><?php endif; ?>
        <div class="table-responsive"><table class="table table-sm mt-2 mb-0"><thead><tr><th>Nhóm</th><th>Hạng mục</th><th>Tình trạng</th><th>Mức độ</th><?php if ($seeMoney): ?><th class="text-end">Chi phí dự kiến</th><?php endif; ?></tr></thead><tbody>
        <?php foreach ($items[$k['makiemdinh']] as $it): ?><tr><td><?= e($it['nhom']) ?></td><td><?= e($it['ten_hangmuc']) ?></td><td><?= e($it['tinhtrang'] ?? '') ?></td><td><?= e($mucLabel[$it['mucdo']] ?? $it['mucdo']) ?></td><?php if ($seeMoney): ?><td class="text-end"><?= e(money($it['chiphi_dukien'])) ?></td><?php endif; ?></tr><?php endforeach; ?>
        </tbody></table></div>
      </div>
    <?php endforeach; ?>
    <?php if (!$inspections): ?><p class="text-muted">Chưa có biên bản kiểm định. Cần ít nhất một biên bản trước khi trình duyệt.</p><?php endif; ?>

    <?php if (in_array($status, ['NHAP', 'CAN_BO_SUNG'], true) && can('kiemdinh.tao')): ?>
    <hr><h6>Ghi nhận kiểm định</h6>
    <form method="post" action="<?= url('purchases/action.php') ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$id ?>"><input type="hidden" name="action" value="add_inspection">
      <div class="row g-2 mb-2">
        <div class="col-md-3"><label class="form-label small">Ngày kiểm định</label><input class="form-control" type="date" name="ngaykiemdinh" max="<?= e($today) ?>" value="<?= e($today) ?>" required></div>
        <div class="col-md-3"><label class="form-label small">Kết quả</label><select class="form-select" name="ketqua" required><?php foreach ($kqLabel as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-6"><label class="form-label small">Nhận xét chung</label><input class="form-control" name="note" maxlength="255"></div>
      </div>
      <div class="table-responsive"><table class="table table-sm"><thead><tr><th>Nhóm</th><th>Hạng mục</th><th>Tình trạng</th><th>Mức độ</th><th>Chi phí dự kiến (đ)</th></tr></thead><tbody>
      <?php for ($i = 0; $i < 5; $i++): ?><tr>
        <td><input class="form-control form-control-sm" name="hm_nhom[]" placeholder="Động cơ, Gầm…" maxlength="50"></td>
        <td><input class="form-control form-control-sm" name="hm_ten[]" maxlength="100"></td>
        <td><input class="form-control form-control-sm" name="hm_tinhtrang[]" maxlength="100"></td>
        <td><select class="form-select form-select-sm" name="hm_mucdo[]"><?php foreach ($mucLabel as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></td>
        <td><input class="form-control form-control-sm" type="number" min="0" step="1" name="hm_chiphi[]" value="0"></td></tr><?php endfor; ?>
      </tbody></table></div>
      <button class="btn btn-outline-primary">Lưu biên bản kiểm định</button>
    </form>
    <?php endif; ?>
  </div>
</div>

<div class="col-xl-4">
  <div class="card form-card mb-4"><h5 class="mb-3">Thao tác</h5>
  <?php if ($status === 'NHAP' && can('mua.tao')): ?>
    <p class="small text-muted">Trình duyệt cần: ≥ 1 biên bản kiểm định, một dự toán chưa khóa và đủ thông tin chủ xe, giấy tờ.</p>
    <?= post_form('submit', $id, '', 'Trình duyệt', 'btn-primary', 'Trình duyệt? Dự toán sẽ bị khóa, không sửa được nữa.') ?>
  <?php endif; ?>
  <?php if ($status === 'CHO_DUYET' && can('mua.duyet')): ?>
    <?= post_form('approve', $id, $noteField('Ý kiến (tuỳ chọn)'), 'Duyệt', 'btn-success') ?>
    <?= post_form('need_more', $id, $noteField('Cần bổ sung gì? (bắt buộc)', true), 'Yêu cầu bổ sung', 'btn-outline-warning') ?>
    <?= post_form('reject', $id, $noteField('Lý do từ chối (bắt buộc)', true), 'Từ chối', 'btn-outline-danger', 'Từ chối đề xuất này? Xe sẽ chuyển sang "Không mua".') ?>
  <?php endif; ?>
  <?php if ($status === 'CAN_BO_SUNG' && can('mua.tao')): ?>
    <?= post_form('reopen_edit', $id, '', 'Quay về Nháp để chỉnh sửa', 'btn-primary') ?>
  <?php endif; ?>
  <?php if ($status === 'DA_DUYET'): ?>
    <div class="alert <?= $expired ? 'alert-danger' : 'alert-info' ?> py-2 small">Đã duyệt<?= $ver ? ' · giá mua tối đa <b>' . e(money($ver['gia_mua_toida'])) . '</b>' : '' ?> · đã chi cọc <b><?= e(money($p['tiencoc_mua'])) ?></b><?= $expired ? ' · <b>QUÁ HẠN</b>: cần điều chỉnh và duyệt lại, hoặc hoàn cọc rồi hủy' : '' ?></div>
    <?php if (can('mua.chi') && !$expired): ?>
      <?= post_form('pay_deposit', $id, '<div class="row g-2 mb-2"><div class="col-7"><input class="form-control" type="number" min="1" step="1" name="sotien" required placeholder="Số tiền cọc (đ)"></div><div class="col-5"><select class="form-select" name="hinhthuc"><option value="bank">Chuyển khoản</option><option value="cash">Tiền mặt</option></select></div></div>', 'Chi cọc cho chủ xe', 'btn-outline-primary') ?>
    <?php endif; ?>
    <?php if (can('mua.hoantat') && !$expired): ?>
      <?= post_form('complete', $id, '<div class="row g-2 mb-2"><div class="col-12"><input class="form-control" type="number" min="1" step="1" name="giamua_thucte" required placeholder="Giá mua thực tế (đ)" value="' . e($ver['gia_dexuat_mua'] ?? '') . '"></div><div class="col-6"><label class="form-label small mb-0">Ngày mua</label><input class="form-control" type="date" name="ngaymua" max="' . e($today) . '" value="' . e($today) . '" required></div><div class="col-6"><label class="form-label small mb-0">Ngày công chứng</label><input class="form-control" type="date" name="ngaycongchung"></div><div class="col-12"><select class="form-select" name="hinhthuc"><option value="bank">Chuyển khoản</option><option value="cash">Tiền mặt</option></select></div><div class="col-6"><label class="form-label small mb-0">Trả ngay (đ) – bỏ trống = trả đủ</label><input class="form-control" type="number" min="0" step="1" name="thanhtoan_ngay"></div><div class="col-6"><label class="form-label small mb-0">Hạn trả phần còn nợ</label><input class="form-control" type="date" name="han_tra" min="' . e($today) . '"></div></div>', 'Hoàn tất mua – nhập xe vào kho', 'btn-success', 'Hoàn tất mua? Xe sẽ vào kho và ghi sổ chi tiền.') ?>
    <?php endif; ?>
    <?php if (can('mua.tao')): ?><?= post_form('reopen_edit', $id, $noteField('Lý do điều chỉnh (tuỳ chọn)'), 'Điều chỉnh giá (quay về Nháp)', 'btn-outline-secondary', 'Quay về Nháp? Phải lập dự toán mới và duyệt lại.') ?><?php endif; ?>
  <?php endif; ?>
  <?php if ((float)$p['tiencoc_mua'] > 0 && $status !== 'HOAN_TAT' && can('mua.chi')): ?>
    <?= post_form('refund_deposit', $id, '<div class="row g-2 mb-2"><div class="col-7"><input class="form-control" name="note" required minlength="5" maxlength="255" placeholder="Lý do hoàn cọc"></div><div class="col-5"><select class="form-select" name="hinhthuc"><option value="bank">Chuyển khoản</option><option value="cash">Tiền mặt</option></select></div></div>', 'Ghi nhận chủ xe hoàn lại cọc (' . money($p['tiencoc_mua']) . ')', 'btn-outline-warning', 'Ghi nhận đã nhận lại tiền cọc từ chủ xe?') ?>
  <?php endif; ?>
  <?php if (in_array($status, ['NHAP', 'CHO_DUYET', 'CAN_BO_SUNG', 'DA_DUYET'], true) && can('mua.huy')): ?>
    <?= post_form('cancel', $id, $noteField('Lý do hủy (bắt buộc)', true), 'Hủy đề xuất', 'btn-outline-danger', 'Hủy đề xuất này? Xe sẽ chuyển sang "Không mua".') ?>
  <?php endif; ?>
  <?php if (in_array($status, ['TU_CHOI', 'HET_HAN', 'DA_HUY'], true) && can('xe.molai')): ?>
    <?= post_form('reopen_new', $id, '', 'Mở lại thành đề xuất mới', 'btn-outline-primary') ?>
  <?php endif; ?>
  <?php if ($status === 'HOAN_TAT'): ?>
    <div class="alert alert-success py-2 small mb-2">Mua hoàn tất ngày <?= e($p['ngaynhap'] ? date('d/m/Y', strtotime($p['ngaynhap'])) : '') ?><?= $seeMoney ? ' · giá mua ' . e(money($p['giamua_chot'])) : '' ?>.</div>
    <?php if (can('xe.xem')): ?><a class="btn btn-outline-secondary" href="<?= url('cars/view.php?id=' . (int)$p['maxe']) ?>">Xem xe trong kho</a><?php endif; ?>
  <?php endif; ?>
  </div>

  <div class="card form-card"><h5 class="mb-3">Lịch sử thao tác</h5>
    <?php foreach ($events as $ev): ?><div class="small border-bottom py-1"><b><?= e(date('d/m H:i', strtotime($ev['thoigian']))) ?></b> · <?= e($ev['tendangnhap'] ?? 'Hệ thống') ?> · <?= e(audit_action_label($ev['hanhdong'])) ?><?php $sm = audit_summary($ev['hanhdong'], $ev['chitiet'] ?? null); if ($sm !== ''): ?> <span class="text-muted">— <?= e($sm) ?></span><?php endif; ?></div><?php endforeach; ?>
    <?php if (!$events): ?><p class="text-muted small mb-0">Chưa có.</p><?php endif; ?>
  </div>
</div>
</div>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
