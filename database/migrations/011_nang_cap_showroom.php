<?php
// 011: Nâng cấp nhóm ưu tiên cao cho showroom ô tô cũ:
// (1) Album nhiều ảnh xe (hinhanh_xe); (2) Danh mục hãng/dòng xe & thông số xe cũ (phien_ban, hop_so, nhien_lieu, so_doi_chu);
// (3) CRM nhẹ (nhân viên phụ trách, nhu cầu ngân sách, lịch hẹn xem xe/lái thử); (4) Theo dõi rút hồ sơ & sang tên sau bán.
return ['up' => function (PDO $pdo): array {
  $log = [];

  // 1) Danh mục hãng xe & dòng xe
  $pdo->exec("CREATE TABLE IF NOT EXISTS hang_xe (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ten VARCHAR(60) NOT NULL UNIQUE,
    dang_dung TINYINT NOT NULL DEFAULT 1
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $pdo->exec("CREATE TABLE IF NOT EXISTS dong_xe (
    id INT AUTO_INCREMENT PRIMARY KEY,
    hang_id INT NOT NULL,
    ten VARCHAR(80) NOT NULL,
    dang_dung TINYINT NOT NULL DEFAULT 1,
    UNIQUE KEY uq_dong_hang_ten (hang_id, ten),
    CONSTRAINT fk_dong_hang FOREIGN KEY (hang_id) REFERENCES hang_xe(id) ON UPDATE CASCADE ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

  if ((int)$pdo->query('SELECT COUNT(*) FROM hang_xe')->fetchColumn() === 0) {
    $seed = [
      'Toyota'        => ['Vios', 'Camry', 'Corolla Cross', 'Fortuner', 'Innova', 'Veloz Cross', 'Raize'],
      'Hyundai'       => ['Accent', 'Elantra', 'Tucson', 'Santa Fe', 'Creta', 'Grand i10'],
      'Kia'           => ['Morning', 'K3', 'Seltos', 'Sonet', 'Sportage', 'Carnival', 'Sorento'],
      'Mazda'         => ['Mazda 2', 'Mazda 3', 'Mazda 6', 'CX-5', 'CX-8', 'CX-30'],
      'Honda'         => ['City', 'Civic', 'CR-V', 'HR-V', 'BR-V'],
      'Ford'          => ['Ranger', 'Everest', 'Territory', 'Explorer', 'EcoSport'],
      'Mitsubishi'    => ['Xpander', 'Outlander', 'Pajero Sport', 'Triton', 'Attrage'],
      'Mercedes-Benz' => ['C200', 'C300', 'E200', 'E300', 'GLC 200', 'GLC 300', 'S450'],
      'BMW'           => ['320i', '330i', '520i', '530i', 'X3', 'X5'],
      'Lexus'         => ['ES250', 'NX350', 'RX350', 'LX570'],
      'VinFast'       => ['VF 3', 'VF 5', 'VF 6', 'VF 7', 'VF 8', 'VF 9', 'Lux A2.0', 'Lux SA2.0'],
    ];
    $insH = $pdo->prepare('INSERT IGNORE INTO hang_xe (ten) VALUES (?)');
    $selH = $pdo->prepare('SELECT id FROM hang_xe WHERE ten = ?');
    $insD = $pdo->prepare('INSERT IGNORE INTO dong_xe (hang_id, ten) VALUES (?, ?)');
    foreach ($seed as $hang => $dongs) {
      $insH->execute([$hang]);
      $selH->execute([$hang]);
      $hid = (int)$selH->fetchColumn();
      if ($hid > 0) foreach ($dongs as $d) $insD->execute([$hid, $d]);
    }
    $log[] = 'Khởi tạo danh mục hãng xe và dòng xe phổ biến tại Việt Nam.';
  }

  // 2) Thông số mở rộng của xe cũ
  if (t_add_col($pdo, 'xe', 'phien_ban', 'VARCHAR(80) NULL')) $log[] = 'Thêm cột xe.phien_ban.';
  if (t_add_col($pdo, 'xe', 'hop_so', 'VARCHAR(30) NULL')) $log[] = 'Thêm cột xe.hop_so.';
  if (t_add_col($pdo, 'xe', 'nhien_lieu', 'VARCHAR(30) NULL')) $log[] = 'Thêm cột xe.nhien_lieu.';
  if (t_add_col($pdo, 'xe', 'so_doi_chu', 'TINYINT UNSIGNED NULL')) $log[] = 'Thêm cột xe.so_doi_chu.';
  if (t_add_col($pdo, 'xe', 'hang_id', 'INT NULL')) $log[] = 'Thêm cột xe.hang_id.';
  if (t_add_col($pdo, 'xe', 'dong_id', 'INT NULL')) $log[] = 'Thêm cột xe.dong_id.';

  // 3) Album nhiều ảnh xe
  $pdo->exec("CREATE TABLE IF NOT EXISTS hinhanh_xe (
    id INT AUTO_INCREMENT PRIMARY KEY,
    maxe INT NOT NULL,
    duong_dan VARCHAR(255) NOT NULL,
    nhom_anh VARCHAR(30) NOT NULL DEFAULT 'NGOAI_THAT',
    thu_tu INT NOT NULL DEFAULT 0,
    la_anh_chinh TINYINT NOT NULL DEFAULT 0,
    ngaytao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_hax_xe (maxe, la_anh_chinh, thu_tu),
    CONSTRAINT fk_hax_xe FOREIGN KEY (maxe) REFERENCES xe(maxe) ON UPDATE CASCADE ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $log[] = 'Đảm bảo bảng hinhanh_xe (album nhiều ảnh xe).';

  // 4) CRM khách hàng & lịch hẹn xem xe / lái thử
  if (t_add_col($pdo, 'khachhang', 'nhanvien_phutrach', 'INT NULL')) $log[] = 'Thêm cột khachhang.nhanvien_phutrach.';
  if (t_add_col($pdo, 'khachhang', 'hang_quantam', 'VARCHAR(60) NULL')) $log[] = 'Thêm cột khachhang.hang_quantam.';
  if (t_add_col($pdo, 'khachhang', 'ngansach_tu', 'DECIMAL(15,2) NULL')) $log[] = 'Thêm cột khachhang.ngansach_tu.';
  if (t_add_col($pdo, 'khachhang', 'ngansach_den', 'DECIMAL(15,2) NULL')) $log[] = 'Thêm cột khachhang.ngansach_den.';

  $pdo->exec("CREATE TABLE IF NOT EXISTS lichhen_khach (
    id INT AUTO_INCREMENT PRIMARY KEY,
    makhachhang INT NOT NULL,
    maxe INT NULL,
    manhanvien INT NOT NULL,
    loai VARCHAR(20) NOT NULL DEFAULT 'XEM_XE',
    thoigian_hen DATETIME NOT NULL,
    trangthai VARCHAR(20) NOT NULL DEFAULT 'CHO_HEN',
    ghichu VARCHAR(500) NULL,
    ngaytao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_lh_kh (makhachhang, thoigian_hen),
    KEY idx_lh_tg (trangthai, thoigian_hen),
    CONSTRAINT fk_lh_kh FOREIGN KEY (makhachhang) REFERENCES khachhang(makhachhang) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_lh_xe FOREIGN KEY (maxe) REFERENCES xe(maxe) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_lh_nv FOREIGN KEY (manhanvien) REFERENCES nhanvien(manhanvien) ON UPDATE CASCADE ON DELETE RESTRICT
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $log[] = 'Đảm bảo bảng lichhen_khach (lịch hẹn xem xe/lái thử & tư vấn).';

  // 5) Theo dõi tiến độ rút hồ sơ & sang tên sau bán
  $pdo->exec("CREATE TABLE IF NOT EXISTS sangten_hoso (
    id INT AUTO_INCREMENT PRIMARY KEY,
    maphieuban INT NOT NULL,
    buoc_hientai VARCHAR(25) NOT NULL DEFAULT 'CHO_RUT_HOSO',
    han_dukien DATE NULL,
    ghichu VARCHAR(500) NULL,
    nguoi_capnhat INT NULL,
    capnhat_luc DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_st_phieuban (maphieuban),
    CONSTRAINT fk_st_phieuban FOREIGN KEY (maphieuban) REFERENCES phieuban(maphieuban) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_st_nv FOREIGN KEY (nguoi_capnhat) REFERENCES nhanvien(manhanvien) ON UPDATE CASCADE ON DELETE SET NULL
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $log[] = 'Đảm bảo bảng sangten_hoso (theo dõi rút hồ sơ & sang tên).';

  return $log ?: ['Đã đủ bảng/cột nâng cấp showroom.'];
}];
