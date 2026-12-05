<?php
// 010: (1) công nợ phải trả cho GARA từ phiếu spa (ghi nợ khi nghiệm thu); (2) ngày nhập kho lại sau đảo đơn để tính tuổi tồn đúng.
return ['up' => function (PDO $pdo): array {
  $log = [];
  if (t_add_col($pdo, 'congno', 'maphieuspa', 'INT NULL')) $log[] = 'Thêm cột congno.maphieuspa (công nợ phải trả gara theo phiếu spa).';
  if (!t_index_exists($pdo, 'congno', 'uq_cn_phieuspa')) $pdo->exec('ALTER TABLE congno ADD UNIQUE KEY uq_cn_phieuspa (maphieuspa, loai)');
  $fk = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'congno' AND CONSTRAINT_NAME = 'fk_cn_phieuspa'")->fetchColumn();
  if (!(int)$fk) $pdo->exec('ALTER TABLE congno ADD CONSTRAINT fk_cn_phieuspa FOREIGN KEY (maphieuspa) REFERENCES phieuspa(maphieuspa) ON UPDATE CASCADE ON DELETE RESTRICT');
  if (t_add_col($pdo, 'xe', 'ngay_nhap_lai', 'DATE NULL')) {
    $n = $pdo->exec("UPDATE xe x JOIN (SELECT p.maxe, MAX(DATE(d.ngay_duyet)) AS ngay FROM dao_don_ban d JOIN phieuban p ON p.maphieuban = d.maphieuban WHERE d.trangthai = 'DA_DUYET' GROUP BY p.maxe) t ON t.maxe = x.maxe
                     SET x.ngay_nhap_lai = t.ngay WHERE x.trangthai IN ('NEW','SPA','READY','DEPOSITED')");
    $log[] = 'Thêm cột xe.ngay_nhap_lai' . ($n ? " và đặt ngày nhập lại cho $n xe đã bị đảo đơn." : '.');
  }
  return $log ?: ['Đã đủ cột/khóa, không cần đổi.'];
}];
