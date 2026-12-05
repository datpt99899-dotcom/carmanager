<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';

$uid = (int)$_SESSION['user']['id'];
$forced = (int)$pdo->query("SELECT doimatkhau_batbuoc FROM taikhoan WHERE mataikhoan = $uid")->fetchColumn() === 1;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  require_post();
  $cur = (string)($_POST['mk_hientai'] ?? '');
  $new = (string)($_POST['mk_moi'] ?? '');
  $new2 = (string)($_POST['mk_moi2'] ?? '');
  $row = $pdo->prepare('SELECT matkhau, tendangnhap FROM taikhoan WHERE mataikhoan = ?'); $row->execute([$uid]); $acc = $row->fetch();
  if (!password_verify($cur, $acc['matkhau'])) $errors[] = 'Mật khẩu hiện tại không đúng.';
  if ($new !== $new2) $errors[] = 'Nhập lại mật khẩu mới không khớp.';
  if ($new === $cur) $errors[] = 'Mật khẩu mới phải khác mật khẩu hiện tại.';
  $errors = array_merge($errors, password_errors($new, $acc['tendangnhap']));
  if (!$errors) {
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE taikhoan SET matkhau = ?, doimatkhau_batbuoc = 0, so_lan_sai = 0, khoa_den = NULL WHERE mataikhoan = ?')
        ->execute([password_hash($new, PASSWORD_BCRYPT), $uid]);
    audit_log($pdo, 'DOI_MAT_KHAU', 'taikhoan', $uid, ['bat_buoc' => $forced]);
    $pdo->commit();
    session_regenerate_id(true);
    flash_set('success', 'Đã đổi mật khẩu.');
    redirect('index.php');
  }
}
$title = 'Đổi mật khẩu';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head"><div><h1 class="page-title">Đổi mật khẩu</h1>
  <p class="page-subtitle"><?= $forced ? 'Tài khoản của bạn đang dùng mật khẩu tạm hoặc mật khẩu mặc định. Hãy đặt mật khẩu mới để tiếp tục.' : 'Nên dùng mật khẩu dài, không trùng với nơi khác.' ?></p></div></div>
<form method="post" class="card form-card" style="max-width:520px">
  <?= csrf_field() ?>
  <?php foreach ($errors as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
  <div class="mb-3"><label class="form-label">Mật khẩu hiện tại</label><input type="password" name="mk_hientai" class="form-control" required autocomplete="current-password"></div>
  <div class="mb-3"><label class="form-label">Mật khẩu mới (tối thiểu 10 ký tự)</label><input type="password" name="mk_moi" class="form-control" required minlength="10" autocomplete="new-password"></div>
  <div class="mb-3"><label class="form-label">Nhập lại mật khẩu mới</label><input type="password" name="mk_moi2" class="form-control" required minlength="10" autocomplete="new-password"></div>
  <button class="btn btn-primary">Lưu mật khẩu mới</button>
</form>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
