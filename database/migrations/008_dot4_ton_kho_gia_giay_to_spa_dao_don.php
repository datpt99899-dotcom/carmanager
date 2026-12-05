<?php
// 008 (đợt 4): giá sàn + lịch sử giá, giấy tờ xe (chặn lên bán khi thiếu), spa có duyệt/nghiệm thu tách nhiệm vụ,
//      đảo đơn bán có duyệt (UC-07), chính sách mới (ngưỡng tồn lâu, giấy tờ bắt buộc, hạn mức spa).
return ['up' => function (PDO $pdo): array {
  $log = [];

  // ---- Giá sàn trên hồ sơ xe (giá niêm yết = giaban_dukien đã có) ----
  t_add_col($pdo, 'xe', 'giasan', 'DECIMAL(15,2) NULL');

  // ---- Lịch sử giá: mỗi lần đổi lưu giá cũ/mới, hiệu lực, người đề xuất/duyệt, lý do (FR-14) ----
  $pdo->exec("CREATE TABLE IF NOT EXISTS lichsu_gia_xe (
    malichsu INT AUTO_INCREMENT PRIMARY KEY,
    maxe INT NOT NULL,
    loai_gia VARCHAR(10) NOT NULL,
    gia_cu DECIMAL(15,2) NULL,
    gia_moi DECIMAL(15,2) NULL,
    hieuluc_tu DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    nguoi_dexuat INT NULL,
    nguoi_duyet INT NULL,
    lydo VARCHAR(255) NULL,
    KEY ix_lsgia_xe (maxe, hieuluc_tu),
    CONSTRAINT fk_lsgia_xe FOREIGN KEY (maxe) REFERENCES xe(maxe) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_lsgia_nv1 FOREIGN KEY (nguoi_dexuat) REFERENCES nhanvien(manhanvien) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_lsgia_nv2 FOREIGN KEY (nguoi_duyet) REFERENCES nhanvien(manhanvien) ON UPDATE CASCADE ON DELETE SET NULL
  ) ENGINE=InnoDB");
  if ((int)$pdo->query('SELECT COUNT(*) FROM lichsu_gia_xe')->fetchColumn() === 0) {
    $n = $pdo->exec("INSERT INTO lichsu_gia_xe (maxe, loai_gia, gia_cu, gia_moi, lydo)
                     SELECT maxe, 'NIEM_YET', NULL, giaban_dukien, 'Số liệu ban đầu khi nâng cấp' FROM xe WHERE giaban_dukien IS NOT NULL AND giaban_dukien > 0");
    if ($n) $log[] = "Đã lập mốc lịch sử giá ban đầu cho $n xe đang có giá niêm yết.";
  }

  // ---- Giấy tờ xe (FR-26): lưu số tham chiếu ĐÃ CHE BỚT, không lưu số đầy đủ ----
  $pdo->exec("CREATE TABLE IF NOT EXISTS giayto_xe (
    magiayto INT AUTO_INCREMENT PRIMARY KEY,
    maxe INT NOT NULL,
    loai VARCHAR(20) NOT NULL,
    so_tham_chieu VARCHAR(40) NULL,
    ngaycap DATE NULL,
    ngayhethan DATE NULL,
    trangthai_xacminh VARCHAR(15) NOT NULL DEFAULT 'CHUA_KIEM_TRA',
    ghichu VARCHAR(255) NULL,
    nguoitao INT NOT NULL,
    nguoixacminh INT NULL,
    ngayxacminh DATETIME NULL,
    ngaytao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_giayto_xe_loai (maxe, loai),
    CONSTRAINT fk_giayto_xe FOREIGN KEY (maxe) REFERENCES xe(maxe) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_giayto_nv FOREIGN KEY (nguoitao) REFERENCES nhanvien(manhanvien) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_giayto_nvxm FOREIGN KEY (nguoixacminh) REFERENCES nhanvien(manhanvien) ON UPDATE CASCADE ON DELETE SET NULL
  ) ENGINE=InnoDB");

  // ---- Phiếu spa: người lập / người cập nhật tiến độ / người nghiệm thu / duyệt dự toán (R-SoD-01, TC-06, TC-22) ----
  foreach ([
    'nguoi_lap' => 'INT NULL',                 // người lập phiếu (không đổi sau khi tạo)
    'nguoi_capnhat_cuoi' => 'INT NULL',        // người lưu/cập nhật tiến độ gần nhất
    'nguoi_nghiemthu' => 'INT NULL',
    'ngay_nghiemthu' => 'DATETIME NULL',
    'duyet_trangthai' => "VARCHAR(12) NOT NULL DEFAULT 'KHONG_CAN'",   // KHONG_CAN | CHO_DUYET | DA_DUYET | TU_CHOI
    'tongchiphi_trinh' => 'DECIMAL(15,2) NULL',   // số tiền được trình duyệt
    'tongchiphi_duyet' => 'DECIMAL(15,2) NULL',   // số tiền đã được duyệt
    'nguoi_trinh' => 'INT NULL',
    'nguoi_duyet' => 'INT NULL',
    'ngay_duyet' => 'DATETIME NULL',
    'ghichu_duyet' => 'VARCHAR(255) NULL',
  ] as $c => $def) t_add_col($pdo, 'phieuspa', $c, $def);
  $pdo->exec('UPDATE phieuspa SET nguoi_lap = manhanvien WHERE nguoi_lap IS NULL');
  $pdo->exec('UPDATE phieuspa SET nguoi_capnhat_cuoi = manhanvien WHERE nguoi_capnhat_cuoi IS NULL');
  $pdo->exec("UPDATE phieuspa SET nguoi_nghiemthu = manhanvien, ngay_nghiemthu = ngayhoantat WHERE trangthai = 'DONE' AND nguoi_nghiemthu IS NULL");

  // ---- Đảo đơn bán đã hoàn tất (UC-07): quản lý đề xuất, chủ showroom duyệt ----
  $pdo->exec("CREATE TABLE IF NOT EXISTS dao_don_ban (
    madao INT AUTO_INCREMENT PRIMARY KEY,
    maphieuban INT NOT NULL,
    lydo VARCHAR(255) NOT NULL,
    trangthai VARCHAR(12) NOT NULL DEFAULT 'CHO_DUYET',
    nguoi_dexuat INT NOT NULL,
    ngay_dexuat DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    nguoi_duyet INT NULL,
    ngay_duyet DATETIME NULL,
    ghichu_duyet VARCHAR(255) NULL,
    sotien_hoan DECIMAL(15,2) NULL,
    khoa_cho_duyet INT GENERATED ALWAYS AS (CASE WHEN trangthai = 'CHO_DUYET' THEN maphieuban ELSE NULL END) VIRTUAL,
    UNIQUE KEY uq_dao_cho_duyet (khoa_cho_duyet),
    KEY ix_dao_trangthai (trangthai),
    CONSTRAINT fk_dao_phieuban FOREIGN KEY (maphieuban) REFERENCES phieuban(maphieuban) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_dao_nv1 FOREIGN KEY (nguoi_dexuat) REFERENCES nhanvien(manhanvien) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_dao_nv2 FOREIGN KEY (nguoi_duyet) REFERENCES nhanvien(manhanvien) ON UPDATE CASCADE ON DELETE SET NULL
  ) ENGINE=InnoDB");

  // ---- Chính sách mới (đặt ở CSDL, sửa ở menu Chính sách) ----
  $has = $pdo->prepare('SELECT COUNT(*) FROM chinhsach_hieuluc WHERE ma = ?');
  $ins = $pdo->prepare('INSERT INTO chinhsach_hieuluc (ma, gia_tri, la_tam, hieuluc_tu, ghichu) VALUES (?,?,?,?,?)');
  foreach ([
    ['NGUONG_TON_LAU', '60', 1, 'SỐ TẠM: xe tồn quá số ngày này bị cảnh báo "tồn lâu" (thiết kế v3 mục 19: ngưỡng do nghiệp vụ quyết).'],
    ['GIAY_TO_BAT_BUOC', '', 0, 'Mã giấy tờ bắt buộc phải ĐÃ XÁC MINH trước khi đưa xe lên bán (VD: CA_VET,DANG_KIEM). Mặc định để TRỐNG = chưa bắt buộc; bật ở menu Chính sách khi showroom đã có người nhập và người xác minh khác nhau.'],
    ['HAN_MUC_SPA_TU_DUYET', '5000000', 1, 'SỐ TẠM: dự toán spa tới mức này (đ) không cần duyệt; vượt mức phải được duyệt trước khi thực hiện.'],
    ['NGUONG_VUOT_DU_TOAN_SPA', '10', 1, 'SỐ TẠM: chi phí thực tế vượt dự toán đã duyệt quá tỷ lệ % này thì phải duyệt bổ sung trước khi nghiệm thu.'],
  ] as [$ma, $v, $tam, $gc]) {
    $has->execute([$ma]);
    if (!(int)$has->fetchColumn()) $ins->execute([$ma, $v, $tam, '2020-01-01', $gc]);
  }
  $log[] = 'Đã nạp chính sách đợt 4: ngưỡng tồn lâu 60 ngày, giấy tờ bắt buộc (mặc định TẮT), hạn mức spa tự duyệt 5 triệu, ngưỡng vượt dự toán 10% (các số có đánh dấu TẠM cần chủ showroom xác nhận).';
  $log[] = 'LƯU Ý: xe ĐÃ ở trạng thái "Sẵn sàng bán" từ trước không bị ảnh hưởng; quy tắc giấy tờ (khi được bật) áp dụng khi đưa xe lên bán từ nay về sau.';
  return $log;
}];
