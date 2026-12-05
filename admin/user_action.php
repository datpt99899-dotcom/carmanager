<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_perm('user.quanly');
require_post();

$action = (string)($_POST['action'] ?? '');
$id = (int)($_POST['id'] ?? 0);
$me = (int)$_SESSION['user']['id'];

function temp_password(): string { return substr(bin2hex(random_bytes(8)), 0, 12); }
function active_admin_count(PDO $pdo, int $except = 0): int {
  $s = $pdo->prepare("SELECT COUNT(*) FROM taikhoan WHERE phanquyen='admin' AND trangthai=1 AND mataikhoan <> ?");
  $s->execute([$except]); return (int)$s->fetchColumn();
}

$pdo->beginTransaction();
try {
  if ($action === 'create') {
    $username = trim((string)($_POST['username'] ?? ''));
    $hoten = trim((string)($_POST['hoten'] ?? ''));
    $role = (string)($_POST['role'] ?? '');
    if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) throw new RuntimeException('Tên đăng nhập phải 3-50 ký tự gồm chữ, số, dấu . _ -');
    if ($hoten === '' || mb_strlen($hoten) > 100) throw new RuntimeException('Họ tên là bắt buộc (tối đa 100 ký tự).');
    if (!in_array($role, all_roles(), true)) throw new RuntimeException('Vai trò không hợp lệ.');
    $ex = $pdo->prepare('SELECT 1 FROM taikhoan WHERE tendangnhap = ?'); $ex->execute([$username]);
    if ($ex->fetchColumn()) throw new RuntimeException('Tên đăng nhập đã tồn tại.');
    $pw = temp_password();
    $pdo->prepare('INSERT INTO taikhoan (tendangnhap, matkhau, phanquyen, trangthai, doimatkhau_batbuoc) VALUES (?,?,?,1,1)')
        ->execute([$username, password_hash($pw, PASSWORD_BCRYPT), $role]);
    $newId = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO nhanvien (hoten, chucvu, mataikhoan) VALUES (?,?,?)")->execute([$hoten, role_label($role), $newId]);
    audit_log($pdo, 'TAO_TAI_KHOAN', 'taikhoan', $newId, ['username' => $username, 'role' => $role]);
    $_SESSION['_reveal'] = ['user' => $username, 'pw' => $pw];
    flash_set('success', 'Đã tạo tài khoản ' . $username . '.');

  } else {
    $st = $pdo->prepare('SELECT * FROM taikhoan WHERE mataikhoan = ? FOR UPDATE'); $st->execute([$id]); $acc = $st->fetch();
    if (!$acc) throw new RuntimeException('Không tìm thấy tài khoản.');

    if ($action === 'set_role') {
      $role = (string)($_POST['role'] ?? '');
      if (!in_array($role, all_roles(), true)) throw new RuntimeException('Vai trò không hợp lệ.');
      if ($id === $me) throw new RuntimeException('Không thể tự đổi vai trò của chính mình.');
      if ($acc['phanquyen'] === 'admin' && $role !== 'admin' && (int)$acc['trangthai'] === 1 && active_admin_count($pdo, $id) === 0) {
        throw new RuntimeException('Phải còn ít nhất một quản trị viên đang hoạt động.');
      }
      $pdo->prepare('UPDATE taikhoan SET phanquyen = ? WHERE mataikhoan = ?')->execute([$role, $id]);
      audit_log($pdo, 'DOI_VAI_TRO', 'taikhoan', $id, ['tu' => $acc['phanquyen'], 'den' => $role]);
      flash_set('success', 'Đã đổi vai trò của ' . $acc['tendangnhap'] . '.');

    } elseif ($action === 'toggle_lock') {
      if ($id === $me) throw new RuntimeException('Không thể tự khóa chính mình.');
      $lock = (int)$acc['trangthai'] === 1;
      if ($lock && $acc['phanquyen'] === 'admin' && active_admin_count($pdo, $id) === 0) throw new RuntimeException('Phải còn ít nhất một quản trị viên đang hoạt động.');
      $pdo->prepare('UPDATE taikhoan SET trangthai = ?, so_lan_sai = 0, khoa_den = NULL WHERE mataikhoan = ?')->execute([$lock ? 0 : 1, $id]);
      audit_log($pdo, $lock ? 'KHOA_TAI_KHOAN' : 'MO_KHOA_TAI_KHOAN', 'taikhoan', $id, ['username' => $acc['tendangnhap']]);
      flash_set('success', ($lock ? 'Đã khóa ' : 'Đã mở khóa ') . $acc['tendangnhap'] . '.');

    } elseif ($action === 'reset_pw') {
      $pw = temp_password();
      $pdo->prepare('UPDATE taikhoan SET matkhau = ?, doimatkhau_batbuoc = 1, so_lan_sai = 0, khoa_den = NULL WHERE mataikhoan = ?')
          ->execute([password_hash($pw, PASSWORD_BCRYPT), $id]);
      audit_log($pdo, 'CAP_LAI_MAT_KHAU', 'taikhoan', $id, ['username' => $acc['tendangnhap']]);
      $_SESSION['_reveal'] = ['user' => $acc['tendangnhap'], 'pw' => $pw];
      flash_set('success', 'Đã cấp lại mật khẩu cho ' . $acc['tendangnhap'] . '.');

    } else {
      throw new RuntimeException('Thao tác không hợp lệ.');
    }
  }
  $pdo->commit();
} catch (RuntimeException $e) {
  $pdo->rollBack();
  flash_set('error', $e->getMessage());
} catch (Throwable $e) {
  $pdo->rollBack();
  error_log('user_action: ' . $e->getMessage());
  flash_set('error', 'Không thực hiện được thao tác. Vui lòng thử lại.');
}
redirect('admin/users.php');
