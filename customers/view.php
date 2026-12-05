<?php
// Hồ sơ khách hàng: thông tin liên hệ + toàn bộ phiếu cọc/bán + công nợ phải thu liên quan (nối khách ↔ giao dịch ↔ xe ↔ tài chính).
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_perm('kh.xem');

$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM khachhang WHERE makhachhang = ?'); $st->execute([$id]); $k = $st->fetch();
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
$title = $k['hoten'];
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div><h1 class="page-title"><?= e($k['hoten']) ?></h1><p class="page-subtitle">Khách hàng #<?= (int)$k['makhachhang'] ?> · <?= e($k['sodienthoai']) ?></p></div>
  <div class="d-flex gap-2">
    <?php if (can('kh.sua')): ?><a class="btn btn-outline-secondary" href="<?= url('customers/form.php?id=' . $id) ?>"><i class="bi bi-pencil"></i>Sửa hồ sơ</a><?php endif; ?>
    <?php if (can('gd.xem')): ?><a class="btn btn-primary" href="<?= url('transactions/index.php') ?>#deposit-form"><i class="bi bi-plus-lg"></i>Tạo giao dịch</a><?php endif; ?>
    <a class="btn btn-outline-secondary" href="<?= url('customers/index.php') ?>">Danh sách</a>
  </div>
</div>
<div class="kpi-grid">
  <div class="kpi k-blue"><span class="kpi-ic"><i class="bi bi-receipt"></i></span><span class="kpi-body"><span class="kpi-label d-block">Số phiếu giao dịch</span><span class="kpi-value"><?= count($phieu) ?></span></span></div>
  <div class="kpi k-green"><span class="kpi-ic"><i class="bi bi-car-front-fill"></i></span><span class="kpi-body"><span class="kpi-label d-block">Xe đã mua</span><span class="kpi-value"><?= (int)$soXeMua ?><small>xe</small></span><span class="kpi-trend d-block"><?= e(money($tongMua)) ?></span></span></div>
  <div class="kpi k-amber"><span class="kpi-ic"><i class="bi bi-bookmark-check-fill"></i></span><span class="kpi-body"><span class="kpi-label d-block">Tiền cọc đang giữ</span><span class="kpi-value"><?= e(money_compact($dangCoc)) ?></span></span></div>
</div>
<div class="row g-4">
  <div class="col-xl-4"><section class="panel h-100"><h3 class="panel-title"><i class="bi bi-person-lines-fill text-primary"></i>Thông tin liên hệ</h3>
    <div class="mini-list">
      <?php foreach ([['Điện thoại', $k['sodienthoai']], ['Email', $k['email']], ['CCCD', $k['socccd']], ['Địa chỉ', $k['diachi']], ['Nguồn khách', $k['nguonkhach']], ['Nhu cầu', $k['nhucau']], ['Ghi chú', $k['ghichu']]] as [$lb, $v]): ?>
        <div class="mini-item"><span class="text-muted small"><?= e($lb) ?></span><b class="text-end"><?= e(($v !== null && $v !== '') ? $v : '—') ?></b></div>
      <?php endforeach; ?>
    </div></section></div>
  <div class="col-xl-8">
    <section class="panel mb-4"><h3 class="panel-title"><i class="bi bi-clock-history text-primary"></i>Lịch sử giao dịch</h3>
      <?php if ($phieu): ?><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Phiếu</th><th>Xe</th><th class="text-end">Giá bán</th><th class="text-end">Cọc</th><th>Trạng thái</th><th>Ngày</th><th class="text-end">Chứng từ</th></tr></thead><tbody>
        <?php foreach ($phieu as $p): ?><tr><td>#<?= (int)$p['maphieuban'] ?></td>
          <td><?php $xt = e($p['hangxe'] . ' ' . $p['dongxe'] . ' · ' . $p['bienso']); echo can('xe.xem') ? '<a href="' . e(url('cars/view.php?id=' . (int)$p['maxe'])) . '">' . $xt . '</a>' : $xt; ?></td>
          <td class="text-end"><?= e(money($p['giaban_chot'])) ?></td><td class="text-end"><?= e(money($p['tiencoc_ban'])) ?></td>
          <td><span class="status-badge <?= e($sC[$p['trangthai_giaodich']] ?? 'status-new') ?>"><?= e($sL[$p['trangthai_giaodich']] ?? $p['trangthai_giaodich']) ?></span></td>
          <td class="small"><?= e(date('d/m/Y', strtotime($p['ngayban'] ?: $p['ngaytao']))) ?></td>
          <td class="text-end text-nowrap"><?php if ($p['trangthai_giaodich'] === 'DEPOSITED'): ?><a class="btn btn-sm btn-outline-primary" target="_blank" href="<?= url('transactions/invoice_deposit.php?id=' . (int)$p['maphieuban']) ?>">Phiếu cọc</a><?php elseif (in_array($p['trangthai_giaodich'], ['SOLD', 'DAO'], true)): ?><a class="btn btn-sm btn-outline-success" target="_blank" href="<?= url('transactions/invoice_sale.php?id=' . (int)$p['maphieuban']) ?>">Hóa đơn</a><?php endif; ?></td></tr>
        <?php endforeach; ?></tbody></table></div>
      <?php else: ?><div class="empty-state"><div class="empty-icon mx-auto"><i class="bi bi-receipt"></i></div>Khách này chưa có giao dịch.</div><?php endif; ?></section>
    <?php if ($debts): ?><section class="panel"><h3 class="panel-title"><i class="bi bi-cash-stack text-primary"></i>Công nợ phải thu (ngân hàng giải ngân)</h3>
      <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Phiếu</th><th>Đối tượng thu</th><th class="text-end">Còn lại</th><th>Hạn</th></tr></thead><tbody>
        <?php foreach ($debts as $d): ?><tr><td>#<?= (int)$d['maphieuban'] ?></td><td><?= e($d['ten_doituong']) ?></td><td class="text-end"><?= e(money((float)$d['sotien_goc'] - (float)$d['da_thanh_toan'])) ?></td><td class="small"><?= e(date('d/m/Y', strtotime($d['han_thanhtoan']))) ?><?= $d['trangthai'] === 'DA_HUY' ? ' (đã hủy)' : '' ?></td></tr><?php endforeach; ?></tbody></table></div>
      <a class="small" href="<?= url('finance/debts.php') ?>">Mở trang công nợ →</a></section><?php endif; ?>
  </div>
</div>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
