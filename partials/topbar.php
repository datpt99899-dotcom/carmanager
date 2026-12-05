<?php
$__u = current_user();
$__name = $__u['username'] ?? '';
$__att = $__u && isset($pdo) && $pdo instanceof PDO ? attention_counts($pdo) : ['mua_cho_duyet'=>0,'no_qua_han'=>0,'cpb_cho_xn'=>0,'spa_dang_lam'=>0,'spa_cho_duyet'=>0,'dao_cho_duyet'=>0,'ton_lau'=>0];
$__notifs = [];
if ($__att['mua_cho_duyet'] > 0) $__notifs[] = ['bi-clipboard-check', $__att['mua_cho_duyet'] . ' đề xuất thu mua chờ duyệt', 'purchases/index.php'];
if ($__att['no_qua_han'] > 0)    $__notifs[] = ['bi-exclamation-triangle', $__att['no_qua_han'] . ' khoản công nợ quá hạn', 'finance/debts.php'];
if ($__att['cpb_cho_xn'] > 0)    $__notifs[] = ['bi-receipt', $__att['cpb_cho_xn'] . ' chi phí bán hàng chờ xác nhận', 'finance/expenses.php'];
if ($__att['spa_cho_duyet'] > 0) $__notifs[] = ['bi-shield-check', $__att['spa_cho_duyet'] . ' dự toán spa chờ duyệt', 'spa/index.php'];
if ($__att['dao_cho_duyet'] > 0) $__notifs[] = ['bi-arrow-counterclockwise', $__att['dao_cho_duyet'] . ' đề xuất đảo đơn chờ duyệt', 'transactions/reversals.php'];
if ($__att['ton_lau'] > 0)       $__notifs[] = ['bi-hourglass-split', $__att['ton_lau'] . ' xe tồn lâu', 'inventory/index.php?tonlau=1'];
if ($__att['spa_dang_lam'] > 0)  $__notifs[] = ['bi-brush', $__att['spa_dang_lam'] . ' phiếu spa đang thực hiện', 'spa/index.php'];
$__nCount = $__att['mua_cho_duyet'] + $__att['no_qua_han'] + $__att['cpb_cho_xn'] + $__att['spa_cho_duyet'] + $__att['dao_cho_duyet'] + $__att['ton_lau'];
?>
<header class="topbar">
  <button class="tb-burger" type="button" id="sbToggle" aria-label="Mở menu"><i class="bi bi-list"></i></button>
  <form action="<?= url('cars/index.php') ?>" method="get" class="tb-search">
    <i class="bi bi-search"></i>
    <input type="text" name="kw" placeholder="Tìm xe theo hãng, dòng, biển số…" autocomplete="off">
  </form>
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
