<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
secure_session_start();
if (isset($_SESSION['user'])) { redirect('index.php'); }

const LOGIN_MAX_FAILS = 5;     // sai liên tiếp tối đa theo tài khoản
const LOGIN_LOCK_MINUTES = 15; // thời gian khóa tạm
const LOGIN_IP_MAX_FAILS = 20; // sai tối đa theo IP trong 15 phút (chống dò mật khẩu hàng loạt)

$error = '';
$info = flash_get('info');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  require_post(); // CSRF cho cả form đăng nhập
  $username = mb_substr(trim((string)($_POST['username'] ?? '')), 0, 50);
  $password = mb_substr((string)($_POST['password'] ?? ''), 0, 128);
  $GENERIC = 'Sai tài khoản hoặc mật khẩu, hoặc tài khoản đang tạm khóa.'; // không cho biết tài khoản có tồn tại hay không
  $dummy = '$2y$10$bdWgtZpez5.wUxr/xqZZuOYzQPC2xofQ1RbN26q7S6umkPTfa4PYC'; // hash hợp lệ để password_verify tốn thời gian như thật

  $ipNow = client_ip();
  $ipBlocked = false;
  if ($ipNow !== '') {
    $stIp = $pdo->prepare("SELECT COUNT(*) FROM nhatky_hethong WHERE hanhdong = 'DANG_NHAP_THAT_BAI' AND ip = ? AND thoigian >= DATE_SUB(NOW(), INTERVAL " . LOGIN_LOCK_MINUTES . " MINUTE)");
    $stIp->execute([$ipNow]);
    if ((int)$stIp->fetchColumn() >= LOGIN_IP_MAX_FAILS) {
      $ipBlocked = true;
      password_verify($password, $dummy);
      audit_log_safe('CHAN_IP_DANG_NHAP', 'taikhoan', null, ['username' => $username, 'ip' => $ipNow]);
      $error = 'Địa chỉ mạng này nhập sai quá nhiều lần. Vui lòng thử lại sau ' . LOGIN_LOCK_MINUTES . ' phút.';
    }
  }

  if (!$ipBlocked) {
  $pdo->beginTransaction();
  try {
    $stmt = $pdo->prepare('SELECT mataikhoan, tendangnhap, matkhau, phanquyen, trangthai, so_lan_sai, doimatkhau_batbuoc, (khoa_den IS NOT NULL AND khoa_den > NOW()) AS dang_khoa FROM taikhoan WHERE tendangnhap = ? LIMIT 1 FOR UPDATE');
    $stmt->execute([$username]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user || (int)$user['trangthai'] === 0 || (int)$user['dang_khoa'] === 1) {
      password_verify($password, $dummy); // giữ thời gian phản hồi như nhau
      audit_log($pdo, 'DANG_NHAP_THAT_BAI', 'taikhoan', $user ? (int)$user['mataikhoan'] : null, ['username' => $username, 'ly_do' => !$user ? 'KHONG_TON_TAI' : ((int)$user['trangthai'] === 0 ? 'TAI_KHOAN_KHOA' : 'KHOA_TAM')]);
      $error = $GENERIC;
    } elseif (!password_verify($password, $user['matkhau'])) {
      $fails = (int)$user['so_lan_sai'] + 1;
      if ($fails >= LOGIN_MAX_FAILS) {
        $pdo->prepare('UPDATE taikhoan SET so_lan_sai = 0, khoa_den = DATE_ADD(NOW(), INTERVAL ' . LOGIN_LOCK_MINUTES . ' MINUTE) WHERE mataikhoan = ?')->execute([$user['mataikhoan']]);
        audit_log($pdo, 'KHOA_TAM_TAI_KHOAN', 'taikhoan', (int)$user['mataikhoan'], ['phut' => LOGIN_LOCK_MINUTES]);
      } else {
        $pdo->prepare('UPDATE taikhoan SET so_lan_sai = ? WHERE mataikhoan = ?')->execute([$fails, $user['mataikhoan']]);
      }
      audit_log($pdo, 'DANG_NHAP_THAT_BAI', 'taikhoan', (int)$user['mataikhoan'], ['username' => $username, 'ly_do' => 'SAI_MAT_KHAU', 'so_lan_sai' => $fails]);
      $error = $GENERIC;
    } else {
      $pdo->prepare('UPDATE taikhoan SET so_lan_sai = 0, khoa_den = NULL, dangnhap_cuoi = NOW() WHERE mataikhoan = ?')->execute([$user['mataikhoan']]);
      session_regenerate_id(true); // chống cố định phiên
      $_SESSION = [];
      $_SESSION['user'] = ['id' => (int)$user['mataikhoan'], 'username' => $user['tendangnhap'], 'role' => $user['phanquyen']];
      $_SESSION['last_activity'] = time();
      csrf_token();
      audit_log($pdo, 'DANG_NHAP_THANH_CONG', 'taikhoan', (int)$user['mataikhoan']);
      $go = ((int)$user['doimatkhau_batbuoc'] === 1) ? 'auth/change_password.php' : 'index.php';
    }
    $pdo->commit();
  } catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('login: ' . $e->getMessage());
    $error = 'Hệ thống đang bận, vui lòng thử lại.';
  }
  }
  if ($error === '' && isset($go)) { redirect($go); }
}
?>
<!doctype html>
<html lang="vi" data-bs-theme="light">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Đăng nhập · Thủ Đô Car Manager</title>
<script>try{var t=localStorage.getItem('tdc-theme');if(t==='light'||t==='dark')document.documentElement.setAttribute('data-bs-theme',t);}catch(e){}</script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="<?= url('assets/style.css') ?>?v=9" rel="stylesheet">
</head>
<body class="auth-body">
<div class="login-shell">
  <div class="login-card">
    <div class="login-cover">
      <div>
        <div class="login-brand">
          <span class="logo-badge"><img src="<?= url('assets/img/logo-thudocar.png') ?>" alt="Thủ Đô Car"></span>
          <span><b>Thủ Đô Car</b><small>Showroom Manager</small></span>
        </div>
        <h1>Hệ thống quản lý <span>showroom ô tô cũ</span> toàn diện</h1>
        <p>Theo dõi xe, thu mua, khách hàng, giao dịch và tài chính trên một hệ thống thống nhất.</p>
      </div>
      <div>
        <div class="login-bullet"><i class="bi bi-check2-circle"></i><span>Theo dõi trạng thái xe theo thời gian thực</span></div>
        <div class="login-bullet"><i class="bi bi-check2-circle"></i><span>Thu mua, đặt cọc và bán xe ngay trên hệ thống</span></div>
        <div class="login-bullet"><i class="bi bi-check2-circle"></i><span>Báo cáo doanh số, giá vốn và lợi nhuận theo tháng</span></div>
        <div class="login-bullet"><i class="bi bi-shield-lock-fill"></i><span>Phân quyền theo vai trò, nhật ký thao tác đầy đủ</span></div>
      </div>
    </div>
    <div class="login-panel">
      <div class="mb-4"><h3 class="mb-2">Đăng nhập</h3><p class="text-muted mb-0">Nhập tài khoản để vào hệ thống.</p></div>
      <?php if ($info): ?><div class="alert alert-info"><?= e($info) ?></div><?php endif; ?>
      <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
      <form method="post" class="p-0"><?= csrf_field() ?>
        <div class="mb-3"><label class="form-label">Tài khoản</label><input name="username" class="form-control" required autofocus autocomplete="username" value="<?= e($_POST['username'] ?? '') ?>"></div>
        <div class="mb-3"><label class="form-label">Mật khẩu</label><div class="input-group"><input type="password" id="loginPassword" name="password" class="form-control" required autocomplete="current-password"><button class="btn btn-outline-secondary" type="button" data-password-toggle="loginPassword" aria-label="Hiện/ẩn mật khẩu"><i class="bi bi-eye"></i></button></div></div>
        <button class="btn btn-primary btn-lg w-100 mt-2">Đăng nhập <i class="bi bi-arrow-right"></i></button>
        <div class="mt-3 text-center small text-muted">Cần tài khoản? Liên hệ quản trị viên để được cấp.</div>
      </form>
    </div>
  </div>
</div>
<script>
document.querySelectorAll('[data-password-toggle]').forEach(function(btn){
  btn.addEventListener('click', function(){
    var t = document.getElementById(this.dataset.passwordToggle); if(!t) return;
    t.type = t.type === 'password' ? 'text' : 'password';
    this.innerHTML = t.type === 'password' ? '<i class="bi bi-eye"></i>' : '<i class="bi bi-eye-slash"></i>';
  });
});
</script>
</body>
</html>
