<?php
// Hồ sơ khách hàng: thông tin liên hệ + toàn bộ phiếu cọc/bán + công nợ phải thu liên quan (nối khách ↔ giao dịch ↔ xe ↔ tài chính).
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/showroom_plus.php';
require_perm('kh.xem');

$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT k.*, n.hoten AS ten_phutrach FROM khachhang k LEFT JOIN nhanvien n ON n.manhanvien = k.nhanvien_phutrach WHERE k.makhachhang = ?'); $st->execute([$id]); $k = $st->fetch();
if (!$k) { flash_set('error', 'Không tìm thấy khách hàng.'); redirect('customers/index.php'); }
$phieu = $pdo->prepare("SELECT p.maphieuban, p.maxe, p.giaban_chot, p.tiencoc_ban, p.trangthai_giaodich, p.ngaytao, p.ngayban, x.hangxe, x.dongxe, x.bienso
                        FROM phieuban p JOIN xe x ON x.maxe = p.maxe WHERE p.makhachhang = ? ORDER BY p.maphieuban DESC");
$phieu->execute([$id]); $phieu = $phieu->fetchAll();
$tongMua = 0.0; $dangCoc = 0.0; $soXeMua = 0;
foreach ($phieu as $p) { if ($p['trangthai_giaodich'] === 'SOLD') { $tongMua += (float)$p['giaban_chot']; $soXeMua++; } elseif ($p['trangthai_giaodich'] === 'DEPOSITED') $dangCoc += (float)$p['tiencoc_ban']; }
$debts = [];
if (can('congno.xem')) {
  $d = $pdo->prepare("SELECT c.maphieuban, c.sotien_goc, c.da_thanh_toan, c.han_thanhtoan, c.trangthai, c.ten_doituong FROM congno c JOIN phieuban p ON p.maphieuban = c.maphieuban WHERE p.makhachhang = ? AND c.loai = 'PHAI_THU' ORDER BY c.macongno DESC");
  $d->execute([$id]); $debts = $d->fetchAll();
}
$sL = ['DEPOSITED' => 'Đã cọc', 'PAID' => 'Đã thanh toán', 'SOLD' => 'Đã bán', 'CANCEL' => 'Đã hủy', 'DAO' => 'Đã đảo'];
$sC = ['DEPOSITED' => 'status-deposited', 'PAID' => 'status-ready', 'SOLD' => 'status-sold', 'CANCEL' => 'status-cancel', 'DAO' => 'status-cancel'];
$matchedCars = can('xe.xem') ? crm_matching_cars($pdo, $k, 6) : [];
$acts = $pdo->prepare("SELECT l.*, x.hangxe, x.dongxe, x.bienso, n.hoten AS ten_nv FROM lichhen_khach l LEFT JOIN xe x ON x.maxe = l.maxe LEFT JOIN nhanvien n ON n.manhanvien = l.manhanvien WHERE l.makhachhang = ? ORDER BY l.thoigian_hen DESC LIMIT 20");
$acts->execute([$id]); $acts = $acts->fetchAll(PDO::FETCH_ASSOC);
$readyCars = can('kh.sua') ? $pdo->query("SELECT maxe, hangxe, dongxe, bienso, namsanxuat FROM xe WHERE trangthai IN ('READY','DEPOSITED','NEW','SPA') ORDER BY maxe DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC) : [];
$actTypes = crm_activity_types();
$actStatuses = crm_activity_statuses();
$actClasses = crm_activity_status_classes();
$budgetText = '';
if ((float)($k['ngansach_tu'] ?? 0) > 0 || (float)($k['ngansach_den'] ?? 0) > 0) {
  $budgetText = ((float)($k['ngansach_tu'] ?? 0) > 0 ? money($k['ngansach_tu']) : '0') . ' – ' . ((float)($k['ngansach_den'] ?? 0) > 0 ? money($k['ngansach_den']) : 'không giới hạn');
}
$title = $k['hoten'];
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div class="d-flex align-items-center gap-2 flex-wrap">
    <h1 class="page-title"><?= e($k['hoten']) ?></h1>
    <span class="doc-code"><?= e(doc_code('KH', $k['makhachhang'])) ?></span>
    <span class="status-badge status-new"><i class="bi bi-telephone"></i> <?= e($k['sodienthoai']) ?></span>
    <?php if ($soXeMua > 0): ?><span class="status-badge status-ready">Đã mua <?= (int)$soXeMua ?> xe (<?= e(money_compact($tongMua)) ?>)</span><?php endif; ?>
    <?php if ($dangCoc > 0): ?><span class="status-badge status-deposited">Đang cọc <?= e(money_compact($dangCoc)) ?></span><?php endif; ?>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <?php if (can('kh.sua')): ?><button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalAddAppt"><i class="bi bi-calendar-plus"></i>Đặt lịch hẹn</button><?php endif; ?>
    <?php if (can('gd.coc')): ?><a class="btn btn-primary" href="<?= url('transactions/index.php?makhachhang=' . $id . '#deposit-form') ?>"><i class="bi bi-bookmark-plus"></i>Nhận đặt cọc</a><?php endif; ?>
    <?php if (can('kh.sua')): ?><a class="btn btn-outline-secondary" href="<?= url('customers/form.php?id=' . $id) ?>"><i class="bi bi-pencil"></i>Sửa</a><?php endif; ?>
    <a class="btn btn-outline-secondary" href="<?= url('customers/index.php') ?>"><i class="bi bi-arrow-left"></i>Danh sách</a>
  </div>
</div>
<div class="row g-3">
  <div class="col-xl-4"><section class="panel h-100"><h3 class="panel-title"><i class="bi bi-person-lines-fill text-primary"></i>Thông tin liên hệ</h3>
    <div class="mini-list">
      <?php foreach ([['Điện thoại', $k['sodienthoai']], ['Email', $k['email']], ['CCCD', $k['socccd']], ['Địa chỉ', $k['diachi']], ['Sales phụ trách', $k['ten_phutrach'] ?? ''], ['Nguồn khách', $k['nguonkhach']], ['Hãng quan tâm', $k['hang_quantam'] ?? ''], ['Ngân sách', $budgetText], ['Nhu cầu', $k['nhucau']], ['Ghi chú', $k['ghichu']]] as [$lb, $v]): ?>
        <div class="mini-item"><span class="text-muted small"><?= e($lb) ?></span><b class="text-end"><?= e(($v !== null && $v !== '') ? $v : '—') ?></b></div>
      <?php endforeach; ?>
    </div></section></div>
  <div class="col-xl-8">
    <section class="panel mb-4"><h3 class="panel-title"><i class="bi bi-clock-history text-primary"></i>Lịch sử giao dịch</h3>
      <?php if ($phieu): ?><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Phiếu</th><th>Xe</th><th class="text-end">Giá bán</th><th class="text-end">Cọc</th><th>Trạng thái</th><th>Ngày</th><th class="text-end">Chứng từ</th></tr></thead><tbody>
        <?php foreach ($phieu as $p): ?><tr><td><span class="doc-code"><?= e(doc_code('PB', $p['maphieuban'])) ?></span></td>
          <td><?php $xt = e($p['hangxe'] . ' ' . $p['dongxe'] . ' · ' . $p['bienso']); echo can('xe.xem') ? '<a href="' . e(url('cars/view.php?id=' . (int)$p['maxe'])) . '">' . $xt . '</a>' : $xt; ?></td>
          <td class="text-end"><?= e(money($p['giaban_chot'])) ?></td><td class="text-end"><?= e(money($p['tiencoc_ban'])) ?></td>
          <td><span class="status-badge <?= e($sC[$p['trangthai_giaodich']] ?? 'status-new') ?>"><?= e($sL[$p['trangthai_giaodich']] ?? $p['trangthai_giaodich']) ?></span></td>
          <td class="small"><?= e(date('d/m/Y', strtotime($p['ngayban'] ?: $p['ngaytao']))) ?></td>
          <td class="text-end text-nowrap"><?php if ($p['trangthai_giaodich'] === 'DEPOSITED'): ?><a class="btn btn-sm btn-outline-primary" target="_blank" href="<?= url('transactions/invoice_deposit.php?id=' . (int)$p['maphieuban']) ?>">Phiếu cọc</a><?php elseif (in_array($p['trangthai_giaodich'], ['SOLD', 'DAO'], true)): ?><a class="btn btn-sm btn-outline-success" target="_blank" href="<?= url('transactions/invoice_sale.php?id=' . (int)$p['maphieuban']) ?>">Hóa đơn</a><?php endif; ?></td></tr>
        <?php endforeach; ?></tbody></table></div>
      <?php else: ?><div class="empty-state"><div class="empty-icon mx-auto"><i class="bi bi-receipt"></i></div>Khách này chưa có giao dịch.</div><?php endif; ?></section>
    <?php if ($debts): ?><section class="panel mb-4"><h3 class="panel-title"><i class="bi bi-cash-stack text-primary"></i>Công nợ phải thu (ngân hàng giải ngân)</h3>
      <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Phiếu</th><th>Đối tượng thu</th><th class="text-end">Còn lại</th><th>Hạn</th></tr></thead><tbody>
        <?php foreach ($debts as $d): ?><tr><td><span class="doc-code"><?= e(doc_code('PB', $d['maphieuban'])) ?></span></td><td><?= e($d['ten_doituong']) ?></td><td class="text-end"><?= e(money((float)$d['sotien_goc'] - (float)$d['da_thanh_toan'])) ?></td><td class="small"><?= e(date('d/m/Y', strtotime($d['han_thanhtoan']))) ?><?= $d['trangthai'] === 'DA_HUY' ? ' (đã hủy)' : '' ?></td></tr><?php endforeach; ?></tbody></table></div>
      <a class="small" href="<?= url('finance/debts.php') ?>">Mở trang công nợ →</a></section><?php endif; ?>

    <?php if ($matchedCars): ?>
    <section class="panel mb-4">
      <h3 class="panel-title"><i class="bi bi-stars text-warning"></i>Xe đang bán khớp nhu cầu (<?= count($matchedCars) ?>)</h3>
      <div class="table-responsive">
        <table class="table table-sm align-middle">
          <thead><tr><th>Xe</th><th>Biển số</th><th>ODO</th><th class="text-end">Giá niêm yết</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($matchedCars as $mc): ?>
            <tr>
              <td><a href="<?= url('cars/view.php?id=' . (int)$mc['maxe']) ?>"><b><?= e($mc['namsanxuat'] . ' ' . $mc['hangxe'] . ' ' . $mc['dongxe']) ?></b></a><?= !empty($mc['phien_ban']) ? ' <span class="small text-muted">' . e($mc['phien_ban']) . '</span>' : '' ?></td>
              <td class="small"><?= e($mc['bienso']) ?></td>
              <td class="small"><?= number_format((int)$mc['odo'], 0, ',', '.') ?> km</td>
              <td class="text-end fw-semibold"><?= e(money($mc['giaban_dukien'])) ?></td>
              <td class="text-end text-nowrap">
                <?php if (can('gd.coc')): ?><a class="btn btn-sm btn-primary" href="<?= url('transactions/index.php?makhachhang=' . $id . '&maxe=' . (int)$mc['maxe'] . '#deposit-form') ?>">Cọc ngay</a><?php endif; ?>
                <a class="btn btn-sm btn-outline-secondary" href="<?= url('cars/view.php?id=' . (int)$mc['maxe']) ?>">Xem xe</a>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
    <?php endif; ?>

    <section class="panel">
      <div class="panel-head">
        <h3 class="panel-title"><i class="bi bi-calendar-event text-primary"></i>Lịch hẹn xem xe / lái thử &amp; tư vấn</h3>
        <?php if (can('kh.sua')): ?><a href="#" data-bs-toggle="modal" data-bs-target="#modalAddAppt">+ Thêm lịch hẹn</a><?php endif; ?>
      </div>
      <?php if ($acts): ?>
      <div class="table-responsive">
        <table class="table table-sm align-middle">
          <thead><tr><th>Thời gian</th><th>Loại</th><th>Xe</th><th>Ghi chú</th><th>Trạng thái</th><th class="text-end">Thao tác</th></tr></thead>
          <tbody>
            <?php foreach ($acts as $a): ?>
            <tr>
              <td class="small text-nowrap"><?= e(date('d/m/Y H:i', strtotime($a['thoigian_hen']))) ?></td>
              <td class="small"><?= e($actTypes[$a['loai']] ?? $a['loai']) ?></td>
              <td class="small"><?= $a['maxe'] ? '<a href="' . e(url('cars/view.php?id=' . (int)$a['maxe'])) . '">' . e($a['hangxe'] . ' ' . $a['dongxe']) . '</a>' : '—' ?></td>
              <td class="small"><?= e($a['ghichu'] ?: '—') ?><div class="text-muted" style="font-size:.75rem"><?= e($a['ten_nv'] ?: '') ?></div></td>
              <td><span class="status-badge <?= e($actClasses[$a['trangthai']] ?? 'status-new') ?>"><?= e($actStatuses[$a['trangthai']] ?? $a['trangthai']) ?></span></td>
              <td class="text-end text-nowrap">
                <?php if (can('kh.sua') && $a['trangthai'] === 'CHO_HEN'): ?>
                  <form method="post" action="<?= url('customers/activity.php') ?>" style="display:inline"><?= csrf_field() ?><input type="hidden" name="makhachhang" value="<?= $id ?>"><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><input type="hidden" name="trangthai" value="DA_GAP"><button class="btn btn-sm btn-outline-success py-0">Đã gặp</button></form>
                  <form method="post" action="<?= url('customers/activity.php') ?>" style="display:inline"><?= csrf_field() ?><input type="hidden" name="makhachhang" value="<?= $id ?>"><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><input type="hidden" name="trangthai" value="HUY"><button class="btn btn-sm btn-outline-secondary py-0">Hủy</button></form>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php else: ?><div class="text-muted small">Chưa có lịch hẹn hay nhật ký tư vấn nào.</div><?php endif; ?>
    </section>
  </div>
</div>

<?php if (can('kh.sua')): ?>
<div class="modal fade" id="modalAddAppt" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= url('customers/activity.php') ?>" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="makhachhang" value="<?= $id ?>">
      <input type="hidden" name="action" value="create">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-calendar-plus text-primary me-2"></i>Đặt lịch hẹn / Ghi nhận tư vấn</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-5">
            <label class="form-label">Hình thức</label>
            <select class="form-select" name="loai">
              <?php foreach ($actTypes as $tk => $tl): ?><option value="<?= e($tk) ?>"><?= e($tl) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-7"><label class="form-label">Thời gian hẹn *</label><input class="form-control" type="datetime-local" name="thoigian_hen" value="<?= date('Y-m-d\TH:i', strtotime('+2 hours')) ?>" required></div>
          <div class="col-12">
            <label class="form-label">Xe khách quan tâm (tùy chọn)</label>
            <select class="form-select" name="maxe">
              <option value="0">-- Chưa chọn xe cụ thể --</option>
              <?php foreach ($readyCars as $rc): ?><option value="<?= (int)$rc['maxe'] ?>"><?= e($rc['namsanxuat'] . ' ' . $rc['hangxe'] . ' ' . $rc['dongxe'] . ' (' . $rc['bienso'] . ')') ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-12"><label class="form-label">Ghi chú tư vấn</label><textarea class="form-control" name="ghichu" rows="2" maxlength="500" placeholder="VD: Khách hẹn ghé showroom xem xe cùng gia đình..."></textarea></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Đóng</button>
        <button class="btn btn-primary">Lưu lịch hẹn</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
