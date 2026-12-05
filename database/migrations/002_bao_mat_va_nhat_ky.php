<?php
// 002: Chống dò mật khẩu, bắt đổi mật khẩu yếu, nhật ký hệ thống chỉ-thêm.
return ['up' => function (PDO $pdo): array {
  $log = [];
  t_add_col($pdo, 'taikhoan', 'so_lan_sai', 'SMALLINT NOT NULL DEFAULT 0');
  t_add_col($pdo, 'taikhoan', 'khoa_den', 'DATETIME NULL');
  t_add_col($pdo, 'taikhoan', 'doimatkhau_batbuoc', 'TINYINT NOT NULL DEFAULT 0');
  t_add_col($pdo, 'taikhoan', 'dangnhap_cuoi', 'DATETIME NULL');

  $pdo->exec("CREATE TABLE IF NOT EXISTS nhatky_hethong (
    manhatky BIGINT AUTO_INCREMENT PRIMARY KEY,
    thoigian DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    mataikhoan INT NULL,
    hanhdong VARCHAR(40) NOT NULL,
    doituong VARCHAR(30) NULL,
    madoituong INT NULL,
    chitiet TEXT NULL,
    ip VARCHAR(45) NULL,
    KEY ix_nk_thoigian (thoigian),
    KEY ix_nk_hanhdong (hanhdong),
    KEY ix_nk_doituong (doituong, madoituong)
  ) ENGINE=InnoDB");
  foreach (['UPDATE', 'DELETE'] as $op) {
    $tr = 'tr_nhatky_chan_' . strtolower($op);
    try {
      $pdo->exec("DROP TRIGGER IF EXISTS $tr");
      $pdo->exec("CREATE TRIGGER $tr BEFORE $op ON nhatky_hethong FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'nhatky_hethong chi duoc them'");
    } catch (Throwable $e) {
      $log[] = "CẢNH BÁO: không tạo được trigger chặn $op trên nhatky_hethong (" . $e->getMessage() . "). Nhật ký vẫn hoạt động nhưng chưa được DB bảo vệ.";
    }
  }
  // Mật khẩu yếu/mặc định đã biết (README cũ công bố admin/123456) => bắt đổi ở lần đăng nhập tới.
  $weak = ['123456', 'admin', 'admin123', 'password', '12345678', '111111'];
  $n = 0;
  foreach ($pdo->query('SELECT mataikhoan, matkhau FROM taikhoan')->fetchAll() as $r) {
    foreach ($weak as $w) {
      if (password_verify($w, $r['matkhau'])) {
        $pdo->prepare('UPDATE taikhoan SET doimatkhau_batbuoc = 1 WHERE mataikhoan = ?')->execute([$r['mataikhoan']]);
        $n++; break;
      }
    }
  }
  if ($n) $log[] = "$n tài khoản đang dùng mật khẩu mặc định/yếu đã bị đặt cờ bắt buộc đổi mật khẩu.";
  return array_merge($log, ['Đã thêm cột bảo mật cho taikhoan và bảng nhatky_hethong.']);
}];
