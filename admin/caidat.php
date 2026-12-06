<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';

$title = 'Cài đặt';
$tiles = [
    ['k-blue', 'bi-sliders', 'Chính sách', 'Hạn mức duyệt, thời hạn cọc, tách nhiệm vụ', url('admin/chinhsach.php'), can('chinhsach.xem')],
    ['k-cyan', 'bi-car-front-fill', 'Danh mục hãng & dòng xe', 'Chuẩn hóa danh sách hãng xe, dòng xe gợi ý', url('admin/catalog.php'), can('danhmuc.sua')],
    ['k-violet', 'bi-person-gear', 'Người dùng & phân quyền', 'Tạo tài khoản, đổi vai trò, khóa/mở khóa', url('admin/users.php'), can('user.quanly')],
    ['k-amber', 'bi-journal-text', 'Nhật ký hệ thống', 'Truy vết mọi thao tác quan trọng', url('admin/audit.php'), can('nhatky.xem')],
    ['k-green', 'bi-key-fill', 'Đổi mật khẩu', 'Cập nhật mật khẩu đăng nhập của bạn', url('auth/change_password.php'), true],
];
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div><h1 class="page-title">Cài đặt</h1><p class="page-subtitle">Quản lý chính sách, tài khoản và giao diện làm việc.</p></div>
</div>
<div class="set-grid mb-4">
  <?php foreach ($tiles as $t): if (!$t[5]) continue; ?>
    <a class="set-tile <?= e($t[0]) ?>" href="<?= e($t[4]) ?>"><i class="bi <?= e($t[1]) ?>"></i><b><?= e($t[2]) ?></b><small><?= e($t[3]) ?></small></a>
  <?php endforeach; ?>
</div>
<section class="panel" style="max-width:560px">
  <h3 class="panel-title"><i class="bi bi-palette-fill text-primary"></i>Giao diện</h3>
  <p class="text-muted small">Chọn chế độ hiển thị. Lựa chọn được ghi nhớ trên trình duyệt này.</p>
  <div class="theme-switch">
    <button type="button" data-theme-set="dark"><i class="bi bi-moon-stars-fill me-1"></i>Tối</button>
    <button type="button" data-theme-set="light"><i class="bi bi-sun-fill me-1"></i>Sáng</button>
  </div>
</section>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
