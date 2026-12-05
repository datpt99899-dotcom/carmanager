<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_perm('user.quanly');

$rows = $pdo->query("SELECT t.mataikhoan, t.tendangnhap, t.phanquyen, t.trangthai, t.doimatkhau_batbuoc, t.dangnhap_cuoi,
                            (t.khoa_den IS NOT NULL AND t.khoa_den > NOW()) AS dang_khoa_tam, n.hoten
                     FROM taikhoan t LEFT JOIN nhanvien n ON n.mataikhoan = t.mataikhoan ORDER BY t.mataikhoan")->fetchAll();
$reveal = $_SESSION['_reveal'] ?? null; unset($_SESSION['_reveal']); // mật khẩu tạm chỉ hiện một lần
$me = (int)$_SESSION['user']['id'];
$title = 'Quản lý người dùng';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head"><div><h1 class="page-title">Quản lý người dùng</h1>
  <p class="page-subtitle">Cấp tài khoản, gán vai trò, khóa/mở khóa và cấp lại mật khẩu. Mọi thao tác đều được ghi nhật ký.</p></div></div>

<?php if ($reveal): ?>
<div class="alert alert-warning">
  <b>Mật khẩu tạm cho <?= e($reveal['user']) ?>:</b> <code style="font-size:1.1rem"><?= e($reveal['pw']) ?></code><br>
  <small>Chỉ hiển thị một lần. Hãy gửi cho người dùng; hệ thống sẽ bắt họ đổi mật khẩu khi đăng nhập lần đầu.</small>
</div>
<?php endif; ?>

<div class="card form-card mb-4">
  <h5 class="mb-3">Tạo tài khoản mới</h5>
  <form method="post" action="<?= url('admin/user_action.php') ?>" class="row g-3">
    <?= csrf_field() ?><input type="hidden" name="action" value="create">
    <div class="col-md-3"><label class="form-label">Tên đăng nhập</label><input name="username" class="form-control" required pattern="[A-Za-z0-9._\-]{3,50}" title="3-50 ký tự: chữ, số, . _ -"></div>
    <div class="col-md-4"><label class="form-label">Họ tên</label><input name="hoten" class="form-control" required maxlength="100"></div>
    <div class="col-md-3"><label class="form-label">Vai trò</label>
      <select name="role" class="form-select"><?php foreach (all_roles() as $r): ?><option value="<?= e($r) ?>"><?= e(role_label($r)) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2 d-grid align-self-end"><button class="btn btn-primary">Tạo</button></div>
  </form>
</div>

<div class="table-responsive"><table class="table align-middle">
  <thead><tr><th>Tài khoản</th><th>Họ tên</th><th>Vai trò</th><th>Trạng thái</th><th>Đăng nhập cuối</th><th class="text-end">Thao tác</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): $self = ((int)$r['mataikhoan'] === $me); ?>
    <tr>
      <td><b><?= e($r['tendangnhap']) ?></b><?= $self ? ' <span class="badge text-bg-light">bạn</span>' : '' ?></td>
      <td><?= e($r['hoten'] ?? '') ?></td>
      <td>
        <form method="post" action="<?= url('admin/user_action.php') ?>" class="d-flex gap-2">
          <?= csrf_field() ?><input type="hidden" name="action" value="set_role"><input type="hidden" name="id" value="<?= (int)$r['mataikhoan'] ?>">
          <select name="role" class="form-select form-select-sm" <?= $self ? 'disabled' : '' ?>>
            <?php foreach (all_roles() as $ro): ?><option value="<?= e($ro) ?>" <?= $ro === $r['phanquyen'] ? 'selected' : '' ?>><?= e(role_label($ro)) ?></option><?php endforeach; ?>
          </select>
          <?php if (!$self): ?><button class="btn btn-sm btn-outline-secondary">Lưu</button><?php endif; ?>
        </form>
      </td>
      <td>
        <?php if ((int)$r['trangthai'] === 0): ?><span class="status-badge status-cancel">Đã khóa</span>
        <?php elseif ((int)$r['dang_khoa_tam'] === 1): ?><span class="status-badge status-spa">Khóa tạm (sai MK)</span>
        <?php else: ?><span class="status-badge status-ready">Hoạt động</span><?php endif; ?>
        <?php if ((int)$r['doimatkhau_batbuoc'] === 1): ?><div class="small text-muted">chờ đổi mật khẩu</div><?php endif; ?>
      </td>
      <td class="small"><?= $r['dangnhap_cuoi'] ? e(date('d/m/Y H:i', strtotime($r['dangnhap_cuoi']))) : '—' ?></td>
      <td class="text-end text-nowrap">
        <form method="post" action="<?= url('admin/user_action.php') ?>" class="d-inline" onsubmit="return confirm('Cấp lại mật khẩu tạm cho tài khoản này?');">
          <?= csrf_field() ?><input type="hidden" name="action" value="reset_pw"><input type="hidden" name="id" value="<?= (int)$r['mataikhoan'] ?>">
          <button class="btn btn-sm btn-outline-primary">Cấp lại MK</button></form>
        <?php if (!$self): ?>
        <form method="post" action="<?= url('admin/user_action.php') ?>" class="d-inline">
          <?= csrf_field() ?><input type="hidden" name="action" value="toggle_lock"><input type="hidden" name="id" value="<?= (int)$r['mataikhoan'] ?>">
          <button class="btn btn-sm <?= (int)$r['trangthai'] === 0 ? 'btn-outline-success' : 'btn-outline-danger' ?>"><?= (int)$r['trangthai'] === 0 ? 'Mở khóa' : 'Khóa' ?></button></form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
<p class="small text-muted">Vai trò <b>Nhân viên</b> = chưa có quyền nghiệp vụ nào. Bảng quyền chi tiết nằm ở <code>config/permissions.php</code>.</p>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
