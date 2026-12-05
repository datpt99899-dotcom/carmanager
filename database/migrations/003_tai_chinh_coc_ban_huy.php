<?php
// 003: Sổ giao dịch có loại nghiệp vụ rõ ràng; phiếu bán hỗ trợ hủy cọc; một xe có thể có nhiều phiếu theo thời gian.
return ['up' => function (PDO $pdo): array {
  $log = [];
  // Lỗi cũ: hóa đơn tìm giao dịch bằng so khớp chuỗi tiếng Việt trong 'noidung' => rất dễ vỡ.
  if (t_add_col($pdo, 'giaodichtaichinh', 'loai_nghiepvu', 'VARCHAR(20) NULL AFTER loaiphieu')) {
    $pdo->exec("UPDATE giaodichtaichinh SET loai_nghiepvu = 'COC_BAN' WHERE noidung = 'Thu tiền cọc bán xe'");
    $pdo->exec("UPDATE giaodichtaichinh SET loai_nghiepvu = 'THU_BAN_CU' WHERE noidung = 'Thu tiền bán xe'");
    $pdo->exec("UPDATE giaodichtaichinh SET loai_nghiepvu = 'CHI_SPA_CU' WHERE noidung = 'Chi phí Spa xe'");
    $pdo->exec("UPDATE giaodichtaichinh SET loai_nghiepvu = 'KHAC' WHERE loai_nghiepvu IS NULL");
    $pdo->exec('ALTER TABLE giaodichtaichinh ADD KEY ix_gd_loai (loai_nghiepvu)');
  }
  // Lỗi cũ: bán xe ghi THU = TOÀN BỘ giá bán dù đã THU cọc trước đó => cọc bị tính hai lần trong sổ.
  $r = $pdo->query("SELECT COUNT(*) c, COALESCE(SUM(p.tiencoc_ban),0) s
                    FROM giaodichtaichinh g JOIN phieuban p ON p.maphieuban = g.maphieuban
                    WHERE g.loai_nghiepvu = 'THU_BAN_CU'
                      AND EXISTS (SELECT 1 FROM giaodichtaichinh c WHERE c.maphieuban = g.maphieuban AND c.loai_nghiepvu = 'COC_BAN')")->fetch();
  if ((int)$r['c'] > 0) {
    $log[] = "DỮ LIỆU CŨ: {$r['c']} dòng THU bán xe đã gồm cả tiền cọc => sổ giao dịch thu thừa tổng cộng " . number_format((float)$r['s'], 0, ',', '.') . ' đ. Đã đánh dấu loai_nghiepvu=THU_BAN_CU (không sửa số cũ); nhờ kế toán xác nhận.';
  }

  t_add_col($pdo, 'phieuban', 'ngayhuy', 'DATETIME NULL');
  t_add_col($pdo, 'phieuban', 'lydohuy', 'VARCHAR(255) NULL');
  t_add_col($pdo, 'phieuban', 'xuly_coc', 'VARCHAR(10) NULL');
  t_add_col($pdo, 'phieuban', 'nguoihuy', 'INT NULL');

  // Lỗi cũ: UNIQUE(maxe) => mỗi xe chỉ được có đúng một phiếu bán suốt đời, không thể hủy cọc rồi bán lại.
  // Thay bằng: chỉ một phiếu ĐANG HIỆU LỰC (DEPOSITED/SOLD) trên mỗi xe.
  if (!t_col_exists($pdo, 'phieuban', 'khoa_xe_hieu_luc')) {
    $pdo->exec("ALTER TABLE phieuban ADD COLUMN khoa_xe_hieu_luc INT
                GENERATED ALWAYS AS (CASE WHEN trangthai_giaodich IN ('DEPOSITED','SOLD') THEN maxe ELSE NULL END) VIRTUAL");
  }
  if (!t_index_exists($pdo, 'phieuban', 'ix_phieuban_maxe')) {
    $pdo->exec('ALTER TABLE phieuban ADD KEY ix_phieuban_maxe (maxe)'); // FK cần chỉ mục này trước khi bỏ UNIQUE
  }
  foreach (t_unique_indexes_on($pdo, 'phieuban', 'maxe') as $idx) {
    $pdo->exec("ALTER TABLE phieuban DROP INDEX `$idx`");
  }
  if (!t_index_exists($pdo, 'phieuban', 'uq_phieuban_xe_hieu_luc')) {
    $pdo->exec('ALTER TABLE phieuban ADD UNIQUE KEY uq_phieuban_xe_hieu_luc (khoa_xe_hieu_luc)');
  }
  $log[] = 'Đã cho phép hủy cọc và bán lại xe: ràng buộc UNIQUE chuyển sang "một phiếu hiệu lực trên mỗi xe".';
  return $log;
}];
