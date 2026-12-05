<?php
// 001: Dựng cấu trúc gốc nếu CSDL trống; nếu đã có dữ liệu cũ thì chỉ vá lỗi mà không đụng dữ liệu.
return ['up' => function (PDO $pdo): array {
  $log = [];
  if (!t_table_exists($pdo, 'taikhoan')) {
    t_run_sql_file($pdo, __DIR__ . '/../baseline.sql');
    return ['CSDL trống: đã tạo 12 bảng gốc.'];
  }
  // Lỗi cũ: schema.sql gốc thiếu phieuban.ngayban nhưng save_sale.php/báo cáo đều dùng.
  if (t_add_col($pdo, 'phieuban', 'ngayban', 'DATETIME NULL AFTER ngaytao')) {
    $n = $pdo->exec("UPDATE phieuban SET ngayban = ngaytao WHERE trangthai_giaodich = 'SOLD' AND ngayban IS NULL");
    $log[] = "Đã thêm phieuban.ngayban; điền ngày bán = ngày tạo cho $n phiếu đã bán (không có dữ liệu gốc).";
  }
  // Lỗi cũ: tài khoản đăng ký công khai không có hồ sơ nhân viên => giao dịch bị bỏ qua im lặng.
  $n = $pdo->exec("INSERT INTO nhanvien (hoten, chucvu, mataikhoan)
                   SELECT t.tendangnhap, 'Nhân viên', t.mataikhoan FROM taikhoan t
                   WHERE NOT EXISTS (SELECT 1 FROM nhanvien n WHERE n.mataikhoan = t.mataikhoan)");
  if ($n) $log[] = "Đã tạo hồ sơ nhân viên còn thiếu cho $n tài khoản.";
  return $log ?: ['Không cần vá gì thêm.'];
}];
