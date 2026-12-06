<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/helpers.php";
require_once __DIR__ . "/../config/views_data.php";
require_perm('gd.xem');

$selectedCarId = (int)($_GET['maxe'] ?? 0);
$selectedCustId = (int)($_GET['makhachhang'] ?? 0);
extract(transactions_index_load($pdo, $_GET));

$statusLabels = ['DEPOSITED' => 'Đang cọc', 'PAID' => 'Đã thanh toán', 'SOLD' => 'Đã bán', 'CANCEL' => 'Đã hủy cọc', 'DAO' => 'Đã đảo đơn'];
$paymentLabels = ['cash' => 'Tiền mặt', 'bank' => 'Chuyển khoản', 'loan' => 'Trả góp'];
$statusClasses = ['DEPOSITED' => 'status-deposited', 'PAID' => 'status-ready', 'SOLD' => 'status-sold', 'CANCEL' => 'status-cancel', 'DAO' => 'status-cancel'];
$title = 'Giao dịch bán xe';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div>
    <h1 class="page-title">Giao dịch bán xe</h1>
    <p class="page-subtitle">Nhận đặt cọc, chốt bán và in chứng từ nhanh cho nhân viên kinh doanh.</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <?php if (can('gd.coc')): ?><button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalDeposit"><i class="bi bi-plus-lg"></i>Nhận đặt cọc</button><?php endif; ?>
    <?php if (can('gd.ban') && $depositedRows): ?><button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#modalSale"><i class="bi bi-check2-circle"></i>Chốt bán xe</button><?php endif; ?>
    <a class="btn btn-outline-secondary" href="<?= url('transactions/transfer.php') ?>"><i class="bi bi-file-earmark-check"></i>Rút hồ sơ / Sang tên</a>
    <?php if (can('dao.xem')): ?><a class="btn btn-outline-secondary" href="<?= url('transactions/reversals.php') ?>"><i class="bi bi-arrow-counterclockwise"></i>Đảo đơn</a><?php endif; ?>
  </div>
</div>

<div class="kpi-grid">
  <div class="kpi k-green"><span class="kpi-ic"><i class="bi bi-car-front-fill"></i></span><span class="kpi-body"><span class="kpi-label d-block">Xe sẵn sàng bán</span><span class="kpi-value"><?= count($carsReady) ?><small>xe</small></span></span></div>
  <div class="kpi k-amber"><span class="kpi-ic"><i class="bi bi-bookmark-check-fill"></i></span><span class="kpi-body"><span class="kpi-label d-block">Phiếu đang giữ cọc</span><span class="kpi-value"><?= count($depositedRows) ?><small>phiếu</small></span></span></div>
  <div class="kpi k-blue"><span class="kpi-ic"><i class="bi bi-patch-check-fill"></i></span><span class="kpi-body"><span class="kpi-label d-block">Xe đã bán thành công</span><span class="kpi-value"><?= $soldCnt ?><small>xe</small></span></span></div>
  <div class="kpi k-cyan"><span class="kpi-ic"><i class="bi bi-people-fill"></i></span><span class="kpi-body"><span class="kpi-label d-block">Hồ sơ khách hàng</span><span class="kpi-value"><?= count($customers) ?></span></span></div>
</div>

<div class="toolbar-strip">
  <nav class="nav tdc-tabs">
    <a class="nav-link <?= $fTab === '' ? 'active' : '' ?>" href="<?= url('transactions/index.php' . ($kw !== '' ? '?kw=' . urlencode($kw) : '')) ?>">Tất cả</a>
    <a class="nav-link <?= $fTab === 'coc' ? 'active' : '' ?>" href="<?= url('transactions/index.php?tab=coc' . ($kw !== '' ? '&kw=' . urlencode($kw) : '')) ?>">Đang cọc <span class="cnt"><?= count($depositedRows) ?></span></a>
    <a class="nav-link <?= $fTab === 'ban' ? 'active' : '' ?>" href="<?= url('transactions/index.php?tab=ban' . ($kw !== '' ? '&kw=' . urlencode($kw) : '')) ?>">Đã bán</a>
    <a class="nav-link <?= $fTab === 'huy' ? 'active' : '' ?>" href="<?= url('transactions/index.php?tab=huy' . ($kw !== '' ? '&kw=' . urlencode($kw) : '')) ?>">Đã hủy / đảo</a>
  </nav>
  <div class="d-flex align-items-center gap-2 flex-wrap">
    <form method="get" class="d-flex align-items-center gap-2">
      <?php if ($fTab !== ''): ?><input type="hidden" name="tab" value="<?= e($fTab) ?>"><?php endif; ?>
      <div class="input-group input-group-sm" style="width:240px">
        <input class="form-control form-control-sm" name="kw" value="<?= e($kw) ?>" placeholder="Tìm PB-, biển số, tên/SĐT khách...">
        <button class="btn btn-sm btn-outline-secondary" type="submit"><i class="bi bi-search"></i></button>
      </div>
      <?php if ($kw !== '' || $fPhieu || $fXe || $fKhach): ?>
        <a class="btn btn-sm btn-outline-secondary" href="<?= url('transactions/index.php' . ($fTab !== '' ? '?tab=' . urlencode($fTab) : '')) ?>" title="Bỏ bộ lọc"><i class="bi bi-x-lg"></i></a>
      <?php endif; ?>
    </form>
  </div>
</div>

<section class="panel p-0 overflow-hidden">
  <div class="table-responsive">
    <table class="table align-middle">
      <thead>
        <tr>
          <th>Mã phiếu</th>
          <th>Xe giao dịch</th>
          <th>Khách hàng</th>
          <th class="text-end">Giá chốt</th>
          <th class="text-end">Tiền cọc</th>
          <th>Hình thức</th>
          <th>Trạng thái</th>
          <th>Ngày tạo</th>
          <th class="text-end">Thao tác &amp; Chứng từ</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): $code = doc_code('PB', $r['maphieuban']); ?>
        <tr>
          <td><span class="doc-code"><?= e($code) ?></span></td>
          <td>
            <?php $xt = e($r['hangxe'] . ' ' . $r['dongxe']); ?>
            <div><?= can('xe.xem') ? '<a class="fw-bold" href="' . e(url('cars/view.php?id=' . (int)$r['maxe'])) . '">' . $xt . '</a>' : '<b>' . $xt . '</b>' ?></div>
            <div class="small text-muted"><?= e($r['bienso']) ?></div>
          </td>
          <td>
            <div><?= can('kh.xem') ? '<a href="' . e(url('customers/view.php?id=' . (int)$r['makhachhang'])) . '">' . e($r['tenkhach']) . '</a>' : e($r['tenkhach']) ?></div>
            <div class="small text-muted">NV: <?= e($r['tennv'] ?: '—') ?></div>
          </td>
          <td class="text-end fw-bold"><?= e(money($r['giaban_chot'])) ?></td>
          <td class="text-end"><?= e(money($r['tiencoc_ban'])) ?></td>
          <td class="small"><?= e($paymentLabels[$r['hinhthucthanhtoan']] ?? $r['hinhthucthanhtoan']) ?></td>
          <td><span class="status-badge <?= e($statusClasses[$r['trangthai_giaodich']] ?? 'status-new') ?>"><?= e($statusLabels[$r['trangthai_giaodich']] ?? $r['trangthai_giaodich']) ?></span></td>
          <td class="text-nowrap small text-muted"><?= e(date('d/m/Y H:i', strtotime($r['ngayban'] ?: $r['ngaytao']))) ?></td>
          <td class="text-end text-nowrap">
            <?php if ($r['trangthai_giaodich'] === 'DEPOSITED'): ?>
              <?php if (can('gd.ban')): ?>
                <button type="button" class="btn btn-sm btn-success" data-open-sale="<?= (int)$r['maphieuban'] ?>" data-price="<?= (float)$r['giaban_chot'] ?>" data-pay="<?= e($r['hinhthucthanhtoan']) ?>">Chốt bán</button>
              <?php endif; ?>
              <?php if (can('gd.huy')): ?>
                <button type="button" class="btn btn-sm btn-outline-danger" data-open-cancel="<?= (int)$r['maphieuban'] ?>">Hủy cọc</button>
              <?php endif; ?>
              <a class="btn btn-sm btn-outline-primary" target="_blank" href="<?= url('transactions/invoice_deposit.php?id=' . (int)$r['maphieuban']) ?>" title="In phiếu cọc"><i class="bi bi-printer"></i> Phiếu cọc</a>
            <?php elseif ($r['trangthai_giaodich'] === 'SOLD'): ?>
              <a class="btn btn-sm btn-outline-success" target="_blank" href="<?= url('transactions/invoice_sale.php?id=' . (int)$r['maphieuban']) ?>"><i class="bi bi-printer"></i> Hóa đơn</a>
              <a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= url('transactions/invoice_receipt.php?id=' . (int)$r['maphieuban'] . '&type=sale') ?>">Phiếu thu</a>
              <a class="btn btn-sm btn-outline-secondary" href="<?= url('transactions/transfer.php') ?>" title="Tiến độ rút hồ sơ / sang tên"><i class="bi bi-file-earmark-check"></i></a>
              <?php if (can('cpb.tao')): ?><a class="btn btn-sm btn-outline-secondary" href="<?= url('finance/expenses.php?maphieuban=' . (int)$r['maphieuban'] . '#add-expense') ?>" title="Kê khai chi phí bán xe này"><i class="bi bi-receipt"></i></a><?php endif; ?>
            <?php else: ?>
              <span class="text-muted small">—</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($rows)): ?>
        <tr><td colspan="9"><div class="empty-state"><div class="empty-icon mx-auto"><i class="bi bi-receipt-cutoff"></i></div>Chưa có phiếu giao dịch phù hợp.</div></td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= render_pagination($pg) ?>
</section>

<!-- Modal 1: Nhận đặt cọc -->
<?php if (can('gd.coc')): ?>
<div class="modal fade" id="modalDeposit" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <form method="post" action="<?= url('transactions/save_deposit.php') ?>" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-bookmark-plus text-primary me-2"></i>Tạo phiếu nhận đặt cọc</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-6">
            <div class="d-flex justify-content-between align-items-center mb-1">
              <label class="form-label mb-0">Khách hàng *</label>
              <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold" id="btnToggleNewCust">+ Khách mới nhanh</button>
            </div>
            <input type="hidden" name="khach_moi" id="isNewCustInput" value="0">
            <div id="existingCustBox">
              <select class="form-select" name="makhachhang" id="depCustSelect" required>
                <option value="">-- Chọn khách hàng --</option>
                <?php foreach ($customers as $c): ?><option value="<?= (int)$c['makhachhang'] ?>" <?= $selectedCustId === (int)$c['makhachhang'] ? 'selected' : '' ?>><?= e($c['hoten'] . ' · ' . $c['sodienthoai']) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div id="newCustBox" class="d-none">
              <div class="row g-2">
                <div class="col-7"><input class="form-control" name="khach_hoten" id="newCustName" maxlength="100" placeholder="Họ tên khách *"></div>
                <div class="col-5"><input class="form-control" name="khach_sdt" id="newCustPhone" maxlength="15" placeholder="SĐT (09...) *"></div>
                <div class="col-12"><input class="form-control form-control-sm" name="khach_diachi" maxlength="200" placeholder="Địa chỉ (tùy chọn)"></div>
              </div>
            </div>
          </div>
          <div class="col-md-6">
            <label class="form-label">Xe sẵn sàng bán *</label>
            <select class="form-select" name="maxe" id="depCarSelect" required>
              <option value="">-- Chọn xe --</option>
              <?php foreach ($carsReady as $x): ?><option value="<?= (int)$x['maxe'] ?>" data-price="<?= (float)$x['giaban_dukien'] ?>" <?= $selectedCarId === (int)$x['maxe'] ? 'selected' : '' ?>><?= e($x['hangxe'] . ' ' . $x['dongxe'] . ' (' . $x['bienso'] . ') · ' . money($x['giaban_dukien'])) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6"><label class="form-label">Giá bán thỏa thuận (đ)</label><input class="form-control" name="giaban_chot" id="depPriceInput" data-money placeholder="Bỏ trống = lấy giá niêm yết"></div>
          <div class="col-md-6"><label class="form-label">Số tiền khách cọc (đ) *</label><input class="form-control" name="tiencoc_ban" data-money required placeholder="VD: 50.000.000"></div>
          <div class="col-md-6"><label class="form-label">Nhận cọc qua</label><select class="form-select" name="hinhthuc_coc"><option value="bank">Chuyển khoản</option><option value="cash">Tiền mặt</option></select></div>
          <div class="col-md-6"><label class="form-label">Dự kiến thanh toán phần còn lại</label><select class="form-select" name="hinhthucthanhtoan"><option value="bank">Chuyển khoản</option><option value="cash">Tiền mặt</option><option value="loan">Vay trả góp ngân hàng</option></select></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Đóng</button>
        <button class="btn btn-primary"><i class="bi bi-check2 me-1"></i>Lưu phiếu đặt cọc</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- Modal 2: Xác nhận bán xe -->
<?php if (can('gd.ban')): ?>
<div class="modal fade" id="modalSale" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <form method="post" action="<?= url('transactions/save_sale.php') ?>" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-cart-check text-success me-2"></i>Xác nhận bán &amp; bàn giao xe</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label">Phiếu đang đặt cọc *</label>
            <select class="form-select" name="maphieuban" id="saleOrderSelect" required>
              <option value="">-- Chọn phiếu cọc --</option>
              <?php foreach ($depositedRows as $p): ?><option value="<?= (int)$p['maphieuban'] ?>" data-price="<?= (float)$p['giaban_chot'] ?>" data-pay="<?= e($p['hinhthucthanhtoan']) ?>"><?= e(doc_code('PB', $p['maphieuban']) . ' · ' . $p['hangxe'] . ' ' . $p['dongxe'] . ' (' . $p['bienso'] . ') · KH: ' . $p['tenkhach'] . ' · đã cọc ' . money($p['tiencoc_ban'])) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6"><label class="form-label">Giá bán chốt cuối (đ) *</label><input class="form-control" name="giaban_chot" id="salePriceInput" data-money required placeholder="VD: 780.000.000"></div>
          <div class="col-md-6">
            <label class="form-label">Hình thức thanh toán</label>
            <select class="form-select" name="hinhthucthanhtoan" id="salePayMethod">
              <option value="bank">Chuyển khoản</option>
              <option value="cash">Tiền mặt</option>
              <option value="loan">Trả góp qua ngân hàng</option>
            </select>
          </div>

          <!-- Khối thông tin vay ngân hàng: chỉ hiện khi chọn Trả góp -->
          <div class="col-12 d-none" id="loanFieldsBox">
            <div class="p-3 rounded-4 border" style="background:var(--primary-soft)">
              <div class="fw-bold mb-2"><i class="bi bi-bank me-1 text-primary"></i>Thông tin giải ngân ngân hàng <span class="help-tip" title="Phần ngân hàng giải ngân sẽ tự động chuyển sang mục Công nợ phải thu để kế toán đối soát khi tiền về.">?</span></div>
              <div class="row g-3">
                <div class="col-md-6"><label class="form-label">Trạng thái duyệt vay</label><select class="form-select" name="trangthaivay" id="saleLoanStatus"><option value="APPROVED">Ngân hàng đã duyệt cho vay</option><option value="PENDING">Đang chờ duyệt</option><option value="REJECTED">Từ chối</option></select></div>
                <div class="col-md-6"><label class="form-label">Ngân hàng cho vay *</label><input class="form-control" name="ngan_hang" maxlength="150" list="banks" placeholder="VD: Vietcombank, VPBank..."><datalist id="banks"><?php foreach ($banks as $b): ?><option value="<?= e($b) ?>"><?php endforeach; ?></datalist></div>
                <div class="col-md-4"><label class="form-label">Số tiền ngân hàng giải ngân *</label><input class="form-control" name="tien_vay" data-money placeholder="VD: 450.000.000"></div>
                <div class="col-md-4"><label class="form-label">Hạn giải ngân dự kiến *</label><input class="form-control" name="han_giai_ngan" type="date" min="<?= e(date('Y-m-d')) ?>" value="<?= e(date('Y-m-d', strtotime('+7 days'))) ?>"></div>
                <div class="col-md-4"><label class="form-label">Khách trả phần đối ứng qua</label><select class="form-select" name="hinhthuc_thu"><option value="bank">Chuyển khoản</option><option value="cash">Tiền mặt</option></select></div>
              </div>
            </div>
          </div>

          <div class="col-12"><label class="form-label">Biên bản bàn giao kèm xe</label><input class="form-control" name="noidungbangiao" placeholder="VD: Đủ 2 chìa khóa, đăng kiểm gốc, bảo hiểm thân vỏ..."></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Đóng</button>
        <button class="btn btn-success"><i class="bi bi-check2-circle me-1"></i>Xác nhận chốt bán</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- Modal 3: Hủy đặt cọc -->
<?php if (can('gd.huy')): ?>
<div class="modal fade" id="modalCancel" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= url('transactions/cancel_deposit.php') ?>" class="modal-content" onsubmit="return confirm('Xác nhận hủy phiếu đặt cọc này?');">
      <?= csrf_field() ?>
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-x-octagon text-danger me-2"></i>Hủy phiếu đặt cọc <span class="help-tip" title="Xe sẽ tự động chuyển về trạng thái Sẵn sàng bán. Nếu chọn Hoàn cọc, hệ thống ghi phiếu chi trả lại khách.">?</span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label">Phiếu đang cọc *</label>
            <select class="form-select" name="maphieuban" id="cancelOrderSelect" required>
              <option value="">-- Chọn phiếu --</option>
              <?php foreach ($depositedRows as $d): ?><option value="<?= (int)$d['maphieuban'] ?>"><?= e(doc_code('PB', $d['maphieuban']) . ' · ' . $d['hangxe'] . ' ' . $d['dongxe'] . ' (' . $d['bienso'] . ') · cọc ' . money($d['tiencoc_ban'])) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-12"><label class="form-label">Phương án xử lý tiền cọc *</label><select class="form-select" name="xuly_coc" required><option value="REFUND">Hoàn lại tiền cọc cho khách</option><option value="FORFEIT">Giữ lại tiền cọc (khách bỏ cọc)</option></select></div>
          <div class="col-12"><label class="form-label">Lý do hủy *</label><input class="form-control" name="lydohuy" required minlength="5" maxlength="255" placeholder="VD: Khách đổi sang xe khác / không vay được ngân hàng"></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Đóng</button>
        <button class="btn btn-danger">Xác nhận hủy cọc</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var paySel = document.getElementById('salePayMethod');
  var loanBox = document.getElementById('loanFieldsBox');
  function toggleLoan() {
    if (!paySel || !loanBox) return;
    loanBox.classList.toggle('d-none', paySel.value !== 'loan');
  }
  if (paySel) { paySel.addEventListener('change', toggleLoan); toggleLoan(); }

  // Chọn phiếu cọc trong Modal Bán -> tự điền giá đã thỏa thuận & hình thức thanh toán
  var saleSel = document.getElementById('saleOrderSelect');
  var salePrice = document.getElementById('salePriceInput');
  function syncSaleOrder() {
    if (!saleSel || !salePrice) return;
    var opt = saleSel.options[saleSel.selectedIndex];
    if (opt && opt.dataset.price) {
      salePrice.value = opt.dataset.price;
      if (window.tdcFormatMoneyInput) window.tdcFormatMoneyInput(salePrice);
    }
    if (opt && opt.dataset.pay && paySel) {
      paySel.value = opt.dataset.pay;
      toggleLoan();
    }
  }
  if (saleSel) saleSel.addEventListener('change', syncSaleOrder);

  // Nút "Chốt bán" trên từng dòng bảng
  document.querySelectorAll('[data-open-sale]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (saleSel) { saleSel.value = btn.dataset.openSale; syncSaleOrder(); }
      new bootstrap.Modal(document.getElementById('modalSale')).show();
    });
  });

  // Nút "Hủy cọc" trên từng dòng bảng
  var cancelSel = document.getElementById('cancelOrderSelect');
  document.querySelectorAll('[data-open-cancel]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (cancelSel) cancelSel.value = btn.dataset.openCancel;
      new bootstrap.Modal(document.getElementById('modalCancel')).show();
    });
  });

  // Bật/tắt nhập nhanh khách mới ngay trong Modal Nhận đặt cọc
  var btnNewCust = document.getElementById('btnToggleNewCust');
  var isNewCust = document.getElementById('isNewCustInput');
  var exCustBox = document.getElementById('existingCustBox');
  var nwCustBox = document.getElementById('newCustBox');
  var depCustSel = document.getElementById('depCustSelect');
  var nwCustName = document.getElementById('newCustName');
  var nwCustPhone = document.getElementById('newCustPhone');
  if (btnNewCust && isNewCust) {
    btnNewCust.addEventListener('click', function () {
      var on = isNewCust.value !== '1';
      isNewCust.value = on ? '1' : '0';
      exCustBox.classList.toggle('d-none', on);
      nwCustBox.classList.toggle('d-none', !on);
      if (depCustSel) depCustSel.required = !on;
      if (nwCustName) nwCustName.required = on;
      if (nwCustPhone) nwCustPhone.required = on;
      btnNewCust.textContent = on ? '← Chọn khách đã có' : '+ Khách mới nhanh';
      if (on && nwCustName) nwCustName.focus();
    });
  }

  // Khi đổi xe trong Modal Nhận cọc -> tự điền giá niêm yết
  var depCar = document.getElementById('depCarSelect');
  var depPrice = document.getElementById('depPriceInput');
  function syncDepCarPrice() {
    if (!depCar || !depPrice) return;
    var opt = depCar.options[depCar.selectedIndex];
    if (opt && opt.dataset.price && Number(opt.dataset.price) > 0) {
      depPrice.value = opt.dataset.price;
      if (window.tdcFormatMoneyInput) window.tdcFormatMoneyInput(depPrice);
    }
  }
  if (depCar) depCar.addEventListener('change', syncDepCarPrice);

  // Tự mở Modal Nhận đặt cọc khi chuyển từ trang Chi tiết xe / Khách hàng sang (#deposit-form, ?maxe=... hoặc ?makhachhang=...)
  var depModalEl = document.getElementById('modalDeposit');
  if (depModalEl && (location.hash === '#deposit-form' || <?= ($selectedCarId > 0 || $selectedCustId > 0) ? 'true' : 'false' ?>)) {
    syncDepCarPrice();
    new bootstrap.Modal(depModalEl).show();
  }
});
</script>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
