<?php
// 007: Tài chính – công nợ phải thu (ngân hàng giải ngân) / phải trả (mua chịu), chi phí bán hàng có xác nhận,
//      hình thức nhận tiền cọc tách khỏi hình thức thanh toán dự kiến, sổ giao dịch chỉ-thêm (đảo bút toán thay vì sửa/xóa).
return ['up' => function (PDO $pdo): array {
  $log = [];

  // Hình thức NHẬN TIỀN CỌC (cash/bank) khác với hình thức thanh toán dự kiến cho phần còn lại (cash/bank/loan).
  if (t_add_col($pdo, 'phieuban', 'hinhthuc_coc', "VARCHAR(10) NOT NULL DEFAULT 'cash'")) {
    $pdo->exec("UPDATE phieuban p JOIN giaodichtaichinh g ON g.maphieuban = p.maphieuban AND g.loai_nghiepvu = 'COC_BAN'
                SET p.hinhthuc_coc = g.hinhthucthanhtoan WHERE g.hinhthucthanhtoan IN ('cash','bank')");
    $n = (int)$pdo->query("SELECT COUNT(*) FROM giaodichtaichinh WHERE loai_nghiepvu = 'COC_BAN' AND hinhthucthanhtoan NOT IN ('cash','bank')")->fetchColumn();
    if ($n) $log[] = "DỮ LIỆU CŨ: $n dòng thu tiền cọc bị ghi hình thức \"Trả góp\" (lỗi bản cũ). Đã coi hình thức nhận cọc là tiền mặt; không sửa dòng sổ cũ.";
  }

  $pdo->exec("CREATE TABLE IF NOT EXISTS chiphi_ban (
    machiphi INT AUTO_INCREMENT PRIMARY KEY,
    maphieuban INT NOT NULL,
    loai VARCHAR(15) NOT NULL,
    sotien DECIMAL(15,2) NOT NULL,
    ghichu VARCHAR(255) NULL,
    manhanvien INT NOT NULL,
    trangthai VARCHAR(15) NOT NULL DEFAULT 'CHO_XAC_NHAN',
    nguoixacnhan INT NULL,
    ngayxacnhan DATETIME NULL,
    hinhthuc VARCHAR(10) NULL,
    lydo VARCHAR(255) NULL,
    ngaytao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_cpb_phieuban (maphieuban),
    KEY ix_cpb_trangthai (trangthai),
    CONSTRAINT fk_cpb_phieuban FOREIGN KEY (maphieuban) REFERENCES phieuban(maphieuban) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_cpb_nv FOREIGN KEY (manhanvien) REFERENCES nhanvien(manhanvien) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_cpb_nguoixn FOREIGN KEY (nguoixacnhan) REFERENCES nhanvien(manhanvien) ON UPDATE CASCADE ON DELETE SET NULL
  ) ENGINE=InnoDB");

  $pdo->exec("CREATE TABLE IF NOT EXISTS congno (
    macongno INT AUTO_INCREMENT PRIMARY KEY,
    loai VARCHAR(10) NOT NULL,
    doituong VARCHAR(12) NOT NULL,
    madoitac INT NULL,
    ten_doituong VARCHAR(150) NOT NULL,
    maphieuban INT NULL,
    maphieunhap INT NULL,
    sotien_goc DECIMAL(15,2) NOT NULL,
    da_thanh_toan DECIMAL(15,2) NOT NULL DEFAULT 0,
    han_thanhtoan DATE NOT NULL,
    trangthai VARCHAR(15) NOT NULL DEFAULT 'MO',
    ghichu VARCHAR(255) NULL,
    manhanvien INT NOT NULL,
    ngaytao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_cn_phieuban (maphieuban, loai),
    UNIQUE KEY uq_cn_phieunhap (maphieunhap, loai),
    KEY ix_cn_loai_tt (loai, trangthai),
    CONSTRAINT fk_cn_doitac FOREIGN KEY (madoitac) REFERENCES doitac(madoitac) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_cn_phieuban FOREIGN KEY (maphieuban) REFERENCES phieuban(maphieuban) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_cn_phieunhap FOREIGN KEY (maphieunhap) REFERENCES phieunhap(maphieunhap) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_cn_nv FOREIGN KEY (manhanvien) REFERENCES nhanvien(manhanvien) ON UPDATE CASCADE ON DELETE RESTRICT
  ) ENGINE=InnoDB");

  // Sổ giao dịch: liên kết tới công nợ / chi phí và dòng bị đảo; mỗi dòng chỉ đảo được MỘT lần (ràng buộc duy nhất).
  t_add_col($pdo, 'giaodichtaichinh', 'macongno', 'INT NULL');
  t_add_col($pdo, 'giaodichtaichinh', 'machiphiban', 'INT NULL');
  t_add_col($pdo, 'giaodichtaichinh', 'dao_cua', 'INT NULL');
  foreach ([['fk_gd_congno', 'macongno', 'congno(macongno)'], ['fk_gd_chiphiban', 'machiphiban', 'chiphi_ban(machiphi)'], ['fk_gd_dao', 'dao_cua', 'giaodichtaichinh(magiaodich)']] as [$fk, $col, $ref]) {
    $has = $pdo->prepare('SELECT COUNT(*) FROM information_schema.table_constraints WHERE table_schema = DATABASE() AND table_name = ? AND constraint_name = ?');
    $has->execute(['giaodichtaichinh', $fk]);
    if (!(int)$has->fetchColumn()) $pdo->exec("ALTER TABLE giaodichtaichinh ADD CONSTRAINT $fk FOREIGN KEY ($col) REFERENCES $ref ON UPDATE CASCADE ON DELETE RESTRICT");
  }
  if (!t_index_exists($pdo, 'giaodichtaichinh', 'uq_gd_dao')) $pdo->exec('ALTER TABLE giaodichtaichinh ADD UNIQUE KEY uq_gd_dao (dao_cua)');

  // Sổ giao dịch chỉ thêm: DB chặn sửa/xóa (sai sót được sửa bằng bút toán đảo).
  foreach (['UPDATE', 'DELETE'] as $op) {
    $tr = 'tr_gd_chan_' . strtolower($op);
    try {
      $pdo->exec("DROP TRIGGER IF EXISTS $tr");
      $pdo->exec("CREATE TRIGGER $tr BEFORE $op ON giaodichtaichinh FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'giaodichtaichinh chi duoc them (dung but toan dao)'");
    } catch (Throwable $e) {
      $log[] = "CẢNH BÁO: không tạo được trigger chặn $op trên giaodichtaichinh (" . $e->getMessage() . "). Sổ vẫn chỉ-thêm ở mức ứng dụng.";
    }
  }
  $log[] = 'Đã thêm bảng congno, chiphi_ban; sổ giao dịch giờ chỉ-thêm (đảo bút toán để sửa sai).';
  return $log;
}];
