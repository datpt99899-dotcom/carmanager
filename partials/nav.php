<?php
// Thanh bên (sidebar) — gom thành 4 nhóm nghiệp vụ trực quan theo quyền của nhân viên.
$__path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
$__in = fn(string $seg) => strpos($__path, '/' . $seg . '/') !== false;
$__isHome = !preg_match('#/(cars|customers|transactions|spa|reports|purchases|finance|admin|auth|inventory)/#', $__path);
$__fin = can('congno.xem') || can('cpb.xem') || can('tc.xem') || can('bc.xem');
$__logged = (bool)current_user();
?>
<aside class="sidebar" id="sidebar" aria-label="Menu chính">
  <a class="sb-brand" href="<?= url('index.php') ?>">
    <span class="logo-badge"><img src="<?= url('assets/img/logo-thudocar.png') ?>" alt="Thủ Đô Car"></span>
    <span class="sb-brand-text"><b>Thủ Đô Car</b><small>Showroom Manager</small></span>
  </a>

  <div class="sb-label pt-1">Kinh doanh</div>
  <ul class="sb-menu">
    <li><a class="sb-link <?= $__isHome ? 'is-active' : '' ?>" href="<?= url('index.php') ?>" title="Tổng quan"><i class="bi bi-grid-1x2-fill"></i><span>Tổng quan</span></a></li>
    <?php if (can('xe.xem')): ?>
      <li><a class="sb-link <?= $__in('cars') ? 'is-active' : '' ?>" href="<?= url('cars/index.php') ?>" title="Kho xe"><i class="bi bi-car-front-fill"></i><span>Kho xe</span></a></li>
      <li><a class="sb-link <?= $__in('inventory') ? 'is-active' : '' ?>" href="<?= url('inventory/index.php') ?>" title="Tồn kho & tuổi tồn"><i class="bi bi-boxes"></i><span>Tồn kho</span></a></li>
    <?php endif; ?>
    <?php if (can('kh.xem')): ?><li><a class="sb-link <?= $__in('customers') ? 'is-active' : '' ?>" href="<?= url('customers/index.php') ?>" title="Khách hàng"><i class="bi bi-people-fill"></i><span>Khách hàng</span></a></li><?php endif; ?>
    <?php if (can('gd.xem')): ?><li><a class="sb-link <?= $__in('transactions') ? 'is-active' : '' ?>" href="<?= url('transactions/index.php') ?>" title="Giao dịch bán xe"><i class="bi bi-cart-check-fill"></i><span>Giao dịch bán</span></a></li><?php endif; ?>
  </ul>

  <?php if (can('mua.xem') || can('spa.xem')): ?>
  <div class="sb-label">Nhập &amp; kỹ thuật</div>
  <ul class="sb-menu">
    <?php if (can('mua.xem')): ?><li><a class="sb-link <?= $__in('purchases') ? 'is-active' : '' ?>" href="<?= url('purchases/index.php') ?>" title="Thu mua xe"><i class="bi bi-clipboard-check-fill"></i><span>Thu mua xe</span></a></li><?php endif; ?>
    <?php if (can('spa.xem')): ?><li><a class="sb-link <?= $__in('spa') ? 'is-active' : '' ?>" href="<?= url('spa/index.php') ?>" title="Spa & sửa chữa"><i class="bi bi-brush-fill"></i><span>Spa &amp; sửa chữa</span></a></li><?php endif; ?>
  </ul>
  <?php endif; ?>

  <?php if ($__fin): ?>
  <div class="sb-label">Tài chính</div>
  <ul class="sb-menu">
    <?php if (can('congno.xem')): ?><li><a class="sb-link <?= strpos($__path, 'debts.php') !== false ? 'is-active' : '' ?>" href="<?= url('finance/debts.php') ?>" title="Công nợ"><i class="bi bi-cash-coin"></i><span>Công nợ</span></a></li><?php endif; ?>
    <?php if (can('cpb.xem')): ?><li><a class="sb-link <?= strpos($__path, 'expenses.php') !== false ? 'is-active' : '' ?>" href="<?= url('finance/expenses.php') ?>" title="Chi phí bán hàng"><i class="bi bi-receipt"></i><span>Chi phí bán</span></a></li><?php endif; ?>
    <?php if (can('tc.xem')): ?><li><a class="sb-link <?= strpos($__path, 'ledger.php') !== false ? 'is-active' : '' ?>" href="<?= url('finance/ledger.php') ?>" title="Sổ thu chi"><i class="bi bi-journal-bookmark-fill"></i><span>Sổ thu chi</span></a></li><?php endif; ?>
    <?php if (can('bc.xem')): ?><li><a class="sb-link <?= $__in('reports') ? 'is-active' : '' ?>" href="<?= url('reports/index.php') ?>" title="Báo cáo lãi / lỗ"><i class="bi bi-bar-chart-line-fill"></i><span>Báo cáo lãi / lỗ</span></a></li><?php endif; ?>
  </ul>
  <?php endif; ?>

  <?php if ($__logged): ?>
  <div class="sb-label">Hệ thống</div>
  <ul class="sb-menu">
    <?php if (can('user.quanly')): ?><li><a class="sb-link <?= strpos($__path, 'users.php') !== false ? 'is-active' : '' ?>" href="<?= url('admin/users.php') ?>" title="Nhân sự & quyền"><i class="bi bi-person-gear"></i><span>Nhân sự &amp; quyền</span></a></li><?php endif; ?>
    <?php if (can('nhatky.xem')): ?><li><a class="sb-link <?= strpos($__path, 'audit.php') !== false ? 'is-active' : '' ?>" href="<?= url('admin/audit.php') ?>" title="Nhật ký hoạt động"><i class="bi bi-journal-text"></i><span>Nhật ký</span></a></li><?php endif; ?>
    <li><a class="sb-link <?= (strpos($__path, 'caidat.php') !== false || strpos($__path, 'chinhsach.php') !== false || strpos($__path, 'catalog.php') !== false) ? 'is-active' : '' ?>" href="<?= url('admin/caidat.php') ?>" title="Cài đặt"><i class="bi bi-gear-fill"></i><span>Cài đặt</span></a></li>
  </ul>
  <?php endif; ?>
</aside>
<div class="sidebar-backdrop" id="sbBackdrop"></div>
