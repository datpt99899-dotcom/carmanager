<?php
// 009: đổi các giá trị trạng thái/vai trò nhập tay hoặc từ bản cũ (vd "Sẵn sàng bán", "ready ") về đúng MÃ ứng dụng dùng,
// và tạo hồ sơ nhân viên còn thiếu cho tài khoản. Chỉ đổi giá trị nhận ra chắc chắn; phần còn lại xem bằng tools/kiemtra_du_lieu.php.
return ['up' => function (PDO $pdo): array {
  require_once __DIR__ . '/../../config/legacy.php';
  $log = [];
  foreach (legacy_fix($pdo) as $x) if ($x['so_dong'] > 0) $log[] = "Chuẩn hóa {$x['cot']}: '{$x['tu']}' → '{$x['thanh']}' ({$x['so_dong']} dòng)";
  $n = $pdo->exec("INSERT INTO nhanvien (hoten, chucvu, mataikhoan) SELECT t.tendangnhap, t.phanquyen, t.mataikhoan FROM taikhoan t WHERE NOT EXISTS (SELECT 1 FROM nhanvien n WHERE n.mataikhoan = t.mataikhoan)");
  if ($n) $log[] = "Đã tạo $n hồ sơ nhân viên còn thiếu.";
  // Giấy tờ bắt buộc: bản đợt 4 đầu tiên bật sẵn CA_VET,DANG_KIEM làm xe không lên bán được khi chỉ có một người thao tác.
  // Nếu giá trị vẫn là mặc định chưa ai sửa thì đưa về "tắt"; chủ showroom bật lại ở menu Chính sách khi cần.
  $n = $pdo->prepare("UPDATE chinhsach_hieuluc SET gia_tri = '', ghichu = ? WHERE ma = 'GIAY_TO_BAT_BUOC' AND gia_tri = 'CA_VET,DANG_KIEM' AND hieuluc_tu = '2020-01-01'");
  $n->execute(['Mặc định TẮT: nhập mã giấy tờ bắt buộc (VD: CA_VET,DANG_KIEM) ở menu Chính sách để bật.']);
  if ($n->rowCount()) $log[] = 'Chính sách giấy tờ bắt buộc: đưa về mặc định TẮT (trước đó là mặc định bật chưa ai chỉnh). Bật lại ở menu Chính sách khi cần.';
  if (!$log) $log[] = 'Dữ liệu trạng thái đã chuẩn, không cần đổi.';
  return $log;
}];
