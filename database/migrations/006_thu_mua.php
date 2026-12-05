<?php
// 006: Quy trình thu mua trên nền bảng phieunhap sẵn có (phieunhap = đề xuất mua):
//      đề xuất → kiểm định → dự toán (phiên bản) → trình duyệt → duyệt → chi cọc → hoàn tất mua.
return ['up' => function (PDO $pdo): array {
  $log = [];

  // ---- Chính sách có hiệu lực theo thời gian (không đặt ngưỡng cứng trong mã) ----
  $pdo->exec("CREATE TABLE IF NOT EXISTS chinhsach_hieuluc (
    machinhsach INT AUTO_INCREMENT PRIMARY KEY,
    ma VARCHAR(40) NOT NULL,
    gia_tri VARCHAR(100) NOT NULL,
    la_tam TINYINT NOT NULL DEFAULT 0,
    hieuluc_tu DATE NOT NULL,
    hieuluc_den DATE NULL,
    ghichu VARCHAR(255) NULL,
    nguoitao INT NULL,
    ngaytao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_chinhsach (ma, hieuluc_tu)
  ) ENGINE=InnoDB");
  if ((int)$pdo->query('SELECT COUNT(*) FROM chinhsach_hieuluc')->fetchColumn() === 0) {
    $ins = $pdo->prepare('INSERT INTO chinhsach_hieuluc (ma, gia_tri, la_tam, hieuluc_tu, ghichu) VALUES (?,?,?,?,?)');
    foreach ([
      ['HAN_HIEU_LUC_DE_XUAT_MUA', '7', 0, 'Số ngày một đề xuất mua đã duyệt còn hiệu lực (thiết kế v3, D-07)'],
      ['MAKER_CHECKER', '1', 0, '1 = người duyệt phải khác người lập đề xuất; 0 = cho phép tự duyệt'],
      ['HAN_MUC_DUYET_MUA', '300000000', 1, 'SỐ TẠM: Quản lý tự duyệt đến mức này (đ); vượt mức cần Tổng Giám đốc. Hãy đặt số thật.'],
    ] as [$ma, $v, $tam, $gc]) $ins->execute([$ma, $v, $tam, '2020-01-01', $gc]);
    $log[] = 'Đã nạp chính sách mặc định (hạn mức duyệt 300 triệu là SỐ TẠM, hãy đặt số thật ở menu Chính sách).';
  }

  // ---- phieunhap trở thành "đề xuất mua" ----
  foreach ([
    'giachao' => 'DECIMAL(15,2) NULL',          // giá chủ xe chào
    'ghichu' => 'TEXT NULL',
    'nguoiduyet' => 'INT NULL',
    'ngayduyet' => 'DATETIME NULL',
    'lydo_duyet' => 'VARCHAR(255) NULL',
    'han_hieu_luc' => 'DATE NULL',
    'ngaytrinh' => 'DATETIME NULL',
    'ngayhoantat' => 'DATETIME NULL',
    'nguoihoantat' => 'INT NULL',
    'ngaytao' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
  ] as $c => $def) t_add_col($pdo, 'phieunhap', $c, $def);
  // Bản nháp chưa có giá chốt / giấy tờ / ngày nhập => nới các cột NOT NULL của bản cũ.
  $pdo->exec('ALTER TABLE phieunhap MODIFY giamua_chot DECIMAL(15,2) NOT NULL DEFAULT 0, MODIFY hinhthucgiayto VARCHAR(30) NULL, MODIFY ngaynhap DATE NULL');
  if (!t_index_exists($pdo, 'phieunhap', 'ix_phieunhap_maxe')) $pdo->exec('ALTER TABLE phieunhap ADD KEY ix_phieunhap_maxe (maxe)');
  foreach (t_unique_indexes_on($pdo, 'phieunhap', 'maxe') as $idx) $pdo->exec("ALTER TABLE phieunhap DROP INDEX `$idx`");
  if (!t_col_exists($pdo, 'phieunhap', 'khoa_xe_dangxuly')) {
    // Mỗi xe chỉ có tối đa một đề xuất ĐANG XỬ LÝ; các đề xuất đã kết thúc không chặn đề xuất mới (mở lại).
    $pdo->exec("ALTER TABLE phieunhap ADD COLUMN khoa_xe_dangxuly INT
                GENERATED ALWAYS AS (CASE WHEN trangthai IN ('NHAP','CHO_DUYET','CAN_BO_SUNG','DA_DUYET') THEN maxe ELSE NULL END) VIRTUAL");
    $pdo->exec('ALTER TABLE phieunhap ADD UNIQUE KEY uq_phieunhap_xe_dangxuly (khoa_xe_dangxuly)');
  }
  // Phiếu nhập cũ (chưa từng có giao diện) coi như đã hoàn tất mua.
  $n = $pdo->exec("UPDATE phieunhap SET trangthai = 'HOAN_TAT', ngayhoantat = COALESCE(ngayhoantat, ngaytao)
                   WHERE trangthai NOT IN ('NHAP','CHO_DUYET','CAN_BO_SUNG','DA_DUYET','TU_CHOI','HET_HAN','DA_HUY','HOAN_TAT')");
  if ($n) $log[] = "Đã chuyển $n phiếu nhập cũ sang trạng thái HOAN_TAT.";
  foreach (['nguoiduyet' => 'fk_phieunhap_nguoiduyet', 'nguoihoantat' => 'fk_phieunhap_nguoihoantat'] as $col => $fk) {
    $has = $pdo->prepare('SELECT COUNT(*) FROM information_schema.table_constraints WHERE table_schema = DATABASE() AND table_name = ? AND constraint_name = ?');
    $has->execute(['phieunhap', $fk]);
    if (!(int)$has->fetchColumn()) $pdo->exec("ALTER TABLE phieunhap ADD CONSTRAINT $fk FOREIGN KEY ($col) REFERENCES nhanvien(manhanvien) ON UPDATE CASCADE ON DELETE SET NULL");
  }

  // ---- Phiên bản dự toán: bất biến sau khi trình duyệt ----
  $pdo->exec("CREATE TABLE IF NOT EXISTS phienban_dexuat (
    maphienban INT AUTO_INCREMENT PRIMARY KEY,
    maphieunhap INT NOT NULL,
    sophienban INT NOT NULL,
    gia_dexuat_mua DECIMAL(15,2) NOT NULL,
    gia_ban_kyvong DECIMAL(15,2) NOT NULL,
    chiphi_sau_mua DECIMAL(15,2) NOT NULL DEFAULT 0,
    chiphi_ban DECIMAL(15,2) NOT NULL DEFAULT 0,
    chiphi_von_thue DECIMAL(15,2) NOT NULL DEFAULT 0,
    loinhuan_muctieu DECIMAL(15,2) NOT NULL DEFAULT 0,
    gia_mua_toida DECIMAL(15,2) NOT NULL,
    dakhoa TINYINT NOT NULL DEFAULT 0,
    ghichu VARCHAR(255) NULL,
    nguoitao INT NOT NULL,
    ngaytao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_phienban (maphieunhap, sophienban),
    CONSTRAINT fk_pbdx_phieunhap FOREIGN KEY (maphieunhap) REFERENCES phieunhap(maphieunhap) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_pbdx_nguoitao FOREIGN KEY (nguoitao) REFERENCES nhanvien(manhanvien) ON UPDATE CASCADE ON DELETE RESTRICT
  ) ENGINE=InnoDB");

  // ---- Kiểm định kỹ thuật ----
  $pdo->exec("CREATE TABLE IF NOT EXISTS kiemdinh_xe (
    makiemdinh INT AUTO_INCREMENT PRIMARY KEY,
    maxe INT NOT NULL,
    maphieunhap INT NULL,
    nguoikiemdinh INT NOT NULL,
    ngaykiemdinh DATE NOT NULL,
    ketqua VARCHAR(20) NOT NULL,
    co_loi_nghiem_trong TINYINT NOT NULL DEFAULT 0,
    ghichu TEXT NULL,
    ngaytao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_kd_phieunhap (maphieunhap),
    CONSTRAINT fk_kd_xe FOREIGN KEY (maxe) REFERENCES xe(maxe) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_kd_phieunhap FOREIGN KEY (maphieunhap) REFERENCES phieunhap(maphieunhap) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_kd_nguoi FOREIGN KEY (nguoikiemdinh) REFERENCES nhanvien(manhanvien) ON UPDATE CASCADE ON DELETE RESTRICT
  ) ENGINE=InnoDB");
  $pdo->exec("CREATE TABLE IF NOT EXISTS hangmuc_kiemdinh (
    mahangmuc INT AUTO_INCREMENT PRIMARY KEY,
    makiemdinh INT NOT NULL,
    nhom VARCHAR(50) NOT NULL,
    ten_hangmuc VARCHAR(100) NOT NULL,
    tinhtrang VARCHAR(100) NULL,
    mucdo VARCHAR(15) NOT NULL DEFAULT 'BINH_THUONG',
    chiphi_dukien DECIMAL(15,2) NOT NULL DEFAULT 0,
    CONSTRAINT fk_hmkd_kiemdinh FOREIGN KEY (makiemdinh) REFERENCES kiemdinh_xe(makiemdinh) ON UPDATE CASCADE ON DELETE CASCADE
  ) ENGINE=InnoDB");
  $log[] = 'Đã thêm bảng phienban_dexuat, kiemdinh_xe, hangmuc_kiemdinh, chinhsach_hieuluc và nâng cấp phieunhap.';
  return $log;
}];
