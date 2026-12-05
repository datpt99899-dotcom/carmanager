<?php
// Thanh bên (sidebar) — hiển thị mục theo quyền của vai trò hiện tại.
$__path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
$__in = fn(string $seg) => strpos($__path, '/' . $seg . '/') !== false;
$__isHome = !preg_match('#/(cars|customers|transactions|spa|reports|purchases|finance|admin|auth|inventory)/#', $__path);
$__fin = can('congno.xem') || can('cpb.xem') || can('tc.xem');
$__finActive = $__in('finance');
$__logged = (bool)current_user();
?>
<aside class="sidebar" id="sidebar" aria-label="Menu chính">
  <a class="sb-brand" href="<?= url('index.php') ?>">
    <span class="logo-badge"><img src="<?= url('assets/img/logo-thudocar.png') ?>" alt="Thủ Đô Car"></span>
    <span class="sb-brand-text"><b>Thủ Đô Car</b><small>Showroom Manager</small></span>
  </a>
  <ul class="sb-menu">
    <li><a class="sb-link <?= $__isHome ? 'is-active' : '' ?>" href="<?= url('index.php') ?>"><i class="bi bi-grid-1x2-fill"></i>Tổng quan</a></li>
    <?php if (can('xe.xem')): ?><li><a class="sb-link <?= $__in('cars') ? 'is-active' : '' ?>" href="<?= url('cars/index.php') ?>"><i class="bi bi-car-front-fill"></i>Kho xe</a></li><?php endif; ?>
    <?php if (can('xe.xem')): ?><li><a class="sb-link <?= $__in('inventory') ? 'is-active' : '' ?>" href="<?= url('inventory/index.php') ?>"><i class="bi bi-boxes"></i>Tồn kho</a></li><?php endif; ?>
    <?php if (can('mua.xem')): ?><li><a class="sb-link <?= $__in('purchases') ? 'is-active' : '' ?>" href="<?= url('purchases/index.php') ?>"><i class="bi bi-clipboard-check-fill"></i>Thu mua</a></li><?php endif; ?>
    <?php if (can('kh.xem')): ?><li><a class="sb-link <?= $__in('customers') ? 'is-active' : '' ?>" href="<?= url('customers/index.php') ?>"><i class="bi bi-people-fill"></i>Khách hàng</a></li><?php endif; ?>
    <?php if (can('gd.xem')): ?><li><a class="sb-link <?= ($__in('transactions') && strpos($__path, 'reversals.php') === false) ? 'is-active' : '' ?>" href="<?= url('transactions/index.php') ?>"><i class="bi bi-cart-check-fill"></i>Bán hàng</a></li><?php endif; ?>
    <?php if (can('dao.xem')): ?><li><a class="sb-link <?= strpos($__path, 'reversals.php') !== false ? 'is-active' : '' ?>" href="<?= url('transactions/reversals.php') ?>"><i class="bi bi-arrow-counterclockwise"></i>Đảo đơn bán</a></li><?php endif; ?>
    <?php if (can('spa.xem')): ?><li><a class="sb-link <?= $__in('spa') ? 'is-active' : '' ?>" href="<?= url('spa/index.php') ?>"><i class="bi bi-brush-fill"></i>Spa &amp; sửa chữa</a></li><?php endif; ?>
    <?php if ($__fin): ?>
    <li>
      <a class="sb-link <?= $__finActive ? 'is-active' : '' ?>" data-bs-toggle="collapse" href="#sbFinance" role="button" aria-expanded="<?= $__finActive ? 'true' : 'false' ?>"><i class="bi bi-wallet2"></i>Tài chính<i class="bi bi-chevron-right chev"></i></a>
      <div class="collapse <?= $__finActive ? 'show' : '' ?>" id="sbFinance">
        <ul class="sb-sub">
          <?php if (can('congno.xem')): ?><li><a class="<?= strpos($__path, 'debts.php') !== false ? 'is-active' : '' ?>" href="<?= url('finance/debts.php') ?>">Công nợ</a></li><?php endif; ?>
          <?php if (can('cpb.xem')): ?><li><a class="<?= strpos($__path, 'expenses.php') !== false ? 'is-active' : '' ?>" href="<?= url('finance/expenses.php') ?>">Chi phí bán hàng</a></li><?php endif; ?>
          <?php if (can('tc.xem')): ?><li><a class="<?= strpos($__path, 'ledger.php') !== false ? 'is-active' : '' ?>" href="<?= url('finance/ledger.php') ?>">Sổ giao dịch</a></li><?php endif; ?>
        </ul>
      </div>
    </li>
    <?php endif; ?>
    <?php if (can('bc.xem')): ?><li><a class="sb-link <?= $__in('reports') ? 'is-active' : '' ?>" href="<?= url('reports/index.php') ?>"><i class="bi bi-bar-chart-line-fill"></i>Báo cáo</a></li><?php endif; ?>
  </ul>
  <?php if ($__logged): ?>
  <div class="sb-label">Hệ thống</div>
  <ul class="sb-menu">
    <?php if (can('user.quanly')): ?><li><a class="sb-link <?= strpos($__path, 'users.php') !== false ? 'is-active' : '' ?>" href="<?= url('admin/users.php') ?>"><i class="bi bi-person-gear"></i>Người &amp; phân quyền</a></li><?php endif; ?>
    <?php if (can('nhatky.xem')): ?><li><a class="sb-link <?= strpos($__path, 'audit.php') !== false ? 'is-active' : '' ?>" href="<?= url('admin/audit.php') ?>"><i class="bi bi-journal-text"></i>Nhật ký hệ thống</a></li><?php endif; ?>
    <li><a class="sb-link <?= (strpos($__path, 'caidat.php') !== false || strpos($__path, 'chinhsach.php') !== false) ? 'is-active' : '' ?>" href="<?= url('admin/caidat.php') ?>"><i class="bi bi-gear-fill"></i>Cài đặt</a></li>
  </ul>
  <?php endif; ?>
  <div class="sb-foot">
    <div class="sb-help"><b><i class="bi bi-telephone-fill me-1"></i>Hotline <?= e(showroom_info()['phone']) ?></b><?= e(showroom_info()['address']) ?></div>
  </div>
</aside>
<div class="sidebar-backdrop" id="sbBackdrop"></div>
