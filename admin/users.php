<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_perm('user.quanly');

$rows = $pdo->query("SELECT t.mataikhoan, t.tendangnhap, t.phanquyen, t.trangthai, t.doimatkhau_batbuoc, t.dangnhap_cuoi,
                            (t.khoa_den IS NOT NULL AND t.khoa_den > NOW()) AS dang_khoa_tam, n.hoten
                     FROM taikhoan t LEFT JOIN nhanvien n ON n.mataikhoan = t.mataikhoan ORDER BY t.mataikhoan")->fetchAll();
$reveal = $_SESSION['_reveal'] ?? null;
unset($_SESSION['_reveal']);
$me = (int)$_SESSION['user']['id'];
$title = 'Nhân sự & phân quyền';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <h1 class="page-title">Nhân sự &amp; phân quyền</h1>
  <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalCreateUser"><i class="bi bi-person-plus"></i>Tạo tài khoản</button>
</div>

<?php if ($reveal): ?>
<div class="alert alert-warning py-2">
  <b>Mật khẩu tạm cho <?= e($reveal['user']) ?>:</b> <code class="fs-6"><?= e($reveal['pw']) ?></code>
  <span class="small ms-2">(Chỉ hiện một lần — nhân viên sẽ tự đổi mật khẩu ngay lần đăng nhập đầu tiên.)</span>
</div>
<?php endif; ?>

<section class="panel p-0 overflow-hidden">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Họ tên nhân sự</th><th>Tên đăng nhập</th><th style="width:240px">Vai trò</th><th>Trạng thái</th><th>Đăng nhập cuối</th><th class="text-end">Bảo mật</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): $self = ((int)$r['mataikhoan'] === $me); ?>
        <tr>
          <td><b><?= e($r['hoten'] ?: $r['tendangnhap']) ?></b><?= $self ? ' <span class="doc-code py-0 px-1 ms-1">Bạn</span>' : '' ?></td>
          <td class="text-muted"><?= e($r['tendangnhap']) ?></td>
          <td>
            <form method="post" action="<?= url('admin/user_action.php') ?>" class="d-flex gap-1">
              <?= csrf_field() ?><input type="hidden" name="action" value="set_role"><input type="hidden" name="id" value="<?= (int)$r['mataikhoan'] ?>">
              <select name="role" class="form-select form-select-sm" <?= $self ? 'disabled' : '' ?>>
                <?php foreach (all_roles() as $ro): ?><option value="<?= e($ro) ?>" <?= $ro === $r['phanquyen'] ? 'selected' : '' ?>><?= e(role_label($ro)) ?></option><?php endforeach; ?>
              </select>
              <?php if (!$self): ?><button class="btn btn-sm btn-outline-secondary">Lưu</button><?php endif; ?>
            </form>
          </td>
          <td>
            <?php if ((int)$r['trangthai'] === 0): ?><span class="status-badge status-cancel">Đã khóa</span>
            <?php elseif ((int)$r['dang_khoa_tam'] === 1): ?><span class="status-badge status-spa">Khóa tạm</span>
            <?php else: ?><span class="status-badge status-ready">Hoạt động</span><?php endif; ?>
            <?php if ((int)$r['doimatkhau_batbuoc'] === 1): ?><span class="small text-muted ms-1">· chờ đổi MK</span><?php endif; ?>
          </td>
          <td class="small text-muted"><?= $r['dangnhap_cuoi'] ? e(date('d/m/Y H:i', strtotime($r['dangnhap_cuoi']))) : '—' ?></td>
          <td class="text-end text-nowrap">
            <form method="post" action="<?= url('admin/user_action.php') ?>" class="d-inline" onsubmit="return confirm('Cấp lại mật khẩu tạm cho nhân sự này?');">
              <?= csrf_field() ?><input type="hidden" name="action" value="reset_pw"><input type="hidden" name="id" value="<?= (int)$r['mataikhoan'] ?>">
              <button class="btn btn-sm btn-outline-primary">Cấp lại MK</button>
            </form>
            <?php if (!$self): ?>
            <form method="post" action="<?= url('admin/user_action.php') ?>" class="d-inline">
              <?= csrf_field() ?><input type="hidden" name="action" value="toggle_lock"><input type="hidden" name="id" value="<?= (int)$r['mataikhoan'] ?>">
              <button class="btn btn-sm <?= (int)$r['trangthai'] === 0 ? 'btn-outline-success' : 'btn-outline-danger' ?>"><?= (int)$r['trangthai'] === 0 ? 'Mở khóa' : 'Khóa' ?></button>
            </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<div class="modal fade" id="modalCreateUser" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= url('admin/user_action.php') ?>" class="modal-content">
      <?= csrf_field() ?><input type="hidden" name="action" value="create">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-person-plus text-primary me-2"></i>Cấp tài khoản nhân sự mới</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-12"><label class="form-label">Họ và tên nhân viên *</label><input name="hoten" class="form-control" required maxlength="100" placeholder="VD: Nguyễn Minh Tuấn"></div>
          <div class="col-md-6"><label class="form-label">Tên đăng nhập *</label><input name="username" class="form-control" required pattern="[A-Za-z0-9._\-]{3,50}" placeholder="VD: tuan.sales"></div>
          <div class="col-md-6">
            <label class="form-label">Bộ phận / Vai trò *</label>
            <select name="role" class="form-select">
              <?php foreach (all_roles() as $r): ?><option value="<?= e($r) ?>"><?= e(role_label($r)) ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Đóng</button>
        <button class="btn btn-primary">Tạo &amp; sinh mật khẩu tạm</button>
      </div>
    </form>
  </div>
</div>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
