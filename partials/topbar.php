<?php
require_once __DIR__ . '/../config/showroom_plus.php';
$__u = current_user();
$__name = current_display_name();
$__att = $__u && isset($pdo) && $pdo instanceof PDO ? attention_counts($pdo) : [
  'mua_cho_duyet'=>0,'mua_can_xuly'=>0,'mua_cho_kiemdinh'=>0,'no_qua_han'=>0,'cpb_cho_xn'=>0,
  'spa_dang_lam'=>0,'spa_cho_duyet'=>0,'dao_cho_duyet'=>0,'ton_lau'=>0,'giayto_cho_xm'=>0,'sangten_chua_xong'=>0
];
$__expDocs = ($__u && isset($pdo) && $pdo instanceof PDO && can('giayto.xem') && can('xe.xem')) ? count(docs_expiring_rows($pdo, 30)) : 0;
$__upAppt = ($__u && isset($pdo) && $pdo instanceof PDO && can('kh.xem')) ? count(crm_upcoming_appointments($pdo, 3, 50)) : 0;
$__notifs = [];
if ($__att['mua_cho_duyet'] > 0)    $__notifs[] = ['bi-clipboard-check', $__att['mua_cho_duyet'] . ' đề xuất thu mua chờ duyệt', 'purchases/index.php?status=CHO_DUYET'];
if ($__att['mua_cho_kiemdinh'] > 0) $__notifs[] = ['bi-wrench-adjustable', $__att['mua_cho_kiemdinh'] . ' xe đề xuất chờ kiểm định kỹ thuật', 'purchases/index.php?status=NHAP'];
if ($__att['mua_can_xuly'] > 0)     $__notifs[] = ['bi-box-arrow-in-down', $__att['mua_can_xuly'] . ' đề xuất mua đã duyệt / cần bổ sung', 'purchases/index.php?status=DA_DUYET'];
if ($__att['no_qua_han'] > 0)       $__notifs[] = ['bi-exclamation-triangle', $__att['no_qua_han'] . ' khoản công nợ quá hạn', 'finance/debts.php'];
if ($__att['cpb_cho_xn'] > 0)       $__notifs[] = ['bi-receipt', $__att['cpb_cho_xn'] . ' chi phí bán hàng chờ xác nhận', 'finance/expenses.php?status=CHO_XAC_NHAN'];
if ($__att['spa_cho_duyet'] > 0)    $__notifs[] = ['bi-shield-check', $__att['spa_cho_duyet'] . ' dự toán spa chờ duyệt', 'spa/index.php'];
if ($__att['dao_cho_duyet'] > 0)    $__notifs[] = ['bi-arrow-counterclockwise', $__att['dao_cho_duyet'] . ' đề xuất đảo đơn chờ duyệt', 'transactions/reversals.php'];
if ($__att['giayto_cho_xm'] > 0)    $__notifs[] = ['bi-folder-check', $__att['giayto_cho_xm'] . ' xe có giấy tờ chờ xác minh', 'cars/index.php?status=STOCK_PREP'];
if ($__upAppt > 0)                  $__notifs[] = ['bi-calendar-event', $__upAppt . ' lịch hẹn khách sắp tới', 'customers/index.php?filter=hen'];
if ($__att['sangten_chua_xong'] > 0)$__notifs[] = ['bi-file-earmark-check', $__att['sangten_chua_xong'] . ' hồ sơ sang tên đang xử lý', 'transactions/transfer.php?chuaxong=1'];
if ($__att['ton_lau'] > 0)          $__notifs[] = ['bi-hourglass-split', $__att['ton_lau'] . ' xe tồn lâu', 'inventory/index.php?tonlau=1'];
if ($__expDocs > 0)                 $__notifs[] = ['bi-shield-exclamation', $__expDocs . ' giấy tờ sắp hết hạn / quá hạn', 'inventory/index.php'];
if ($__att['spa_dang_lam'] > 0)     $__notifs[] = ['bi-brush', $__att['spa_dang_lam'] . ' phiếu spa đang mở', 'spa/index.php'];
$__nCount = count($__notifs);
$__searchCars = can('xe.xem');
?>
<header class="topbar">
  <button class="tb-burger" type="button" id="sbToggle" aria-label="Mở menu"><i class="bi bi-list"></i></button>
  <button class="tb-icon d-none d-lg-inline-flex" type="button" id="sbMiniToggle" title="Thu gọn / Mở rộng menu bên trái"><i class="bi bi-layout-sidebar-inset"></i></button>
  <?php if ($__searchCars || can('kh.xem')): ?>
  <form action="<?= url($__searchCars ? 'cars/index.php' : 'customers/index.php') ?>" method="get" class="tb-search">
    <i class="bi bi-search"></i>
    <input type="text" name="kw" placeholder="<?= $__searchCars ? 'Tìm xe theo hãng, dòng, biển số…' : 'Tìm khách hàng theo tên, SĐT, CCCD…' ?>" autocomplete="off">
  </form>
  <?php endif; ?>
  <div class="tb-actions">
    <button class="tb-icon" type="button" id="themeToggle" title="Đổi giao diện sáng/tối" aria-label="Đổi giao diện"><i class="bi bi-moon-stars-fill"></i></button>
    <?php if ($__u): ?>
    <div class="dropdown">
      <button class="tb-icon" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Thông báo"><i class="bi bi-bell-fill"></i><?php if ($__nCount > 0): ?><span class="tb-badge"><?= (int)$__nCount ?></span><?php endif; ?></button>
      <div class="dropdown-menu dropdown-menu-end notif-menu">
        <div class="notif-head">Cần xử lý</div>
        <?php if (!$__notifs): ?><div class="dropdown-item-text text-muted small px-3 pb-2">Không có việc nào đang chờ.</div><?php endif; ?>
        <?php foreach ($__notifs as $n): ?>
          <a class="dropdown-item notif-item" href="<?= url($n[2]) ?>"><span class="ni-ic"><i class="bi <?= e($n[0]) ?>"></i></span><span class="ni-t"><?= e($n[1]) ?></span></a>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="dropdown">
      <div class="tb-user" data-bs-toggle="dropdown" aria-expanded="false" role="button" tabindex="0">
        <span class="avatar"><?= e(mb_substr($__name, 0, 1) ?: '?') ?></span>
        <span class="tb-user-text"><b><?= e($__name) ?></b><small><?= e(role_label(current_role())) ?></small></span>
        <i class="bi bi-chevron-down small text-muted"></i>
      </div>
      <ul class="dropdown-menu dropdown-menu-end">
        <li><a class="dropdown-item" href="<?= url('auth/change_password.php') ?>"><i class="bi bi-key me-2"></i>Đổi mật khẩu</a></li>
        <li><a class="dropdown-item" href="<?= url('admin/caidat.php') ?>"><i class="bi bi-gear me-2"></i>Cài đặt</a></li>
        <li><hr class="dropdown-divider"></li>
        <li><a class="dropdown-item" href="<?= url('auth/logout.php') ?>"><i class="bi bi-box-arrow-right me-2"></i>Đăng xuất</a></li>
      </ul>
    </div>
    <?php else: ?>
      <a class="btn btn-primary" href="<?= url('auth/login.php') ?>">Đăng nhập</a>
    <?php endif; ?>
  </div>
</header>
