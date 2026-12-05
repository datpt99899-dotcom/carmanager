-- ============================================================================
-- CẤU TRÚC ĐẦY ĐỦ (đã nâng cấp) – dùng để CÀI MỚI hoàn toàn bằng phpMyAdmin (tab Nhập/Import).
-- Được sinh tự động từ chuỗi migration (database/migrations) nên luôn khớp với mã nguồn.
-- Nếu bạn ĐÃ CÓ dữ liệu cũ: đừng nhập file này, hãy chạy:  php tools/migrate.php
-- Sau khi nhập, tạo tài khoản quản trị đầu tiên bằng:       php tools/install.php
-- ============================================================================
CREATE DATABASE IF NOT EXISTS car_showroom CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE car_showroom;
SET FOREIGN_KEY_CHECKS = 0; -- các bảng tham chiếu lẫn nhau nên tạm tắt kiểm tra khóa ngoại khi nhập
SET NAMES utf8mb4;


/*!50503 SET NAMES utf8mb4 */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `bangiaoxe` (
  `mabanggiao` int NOT NULL AUTO_INCREMENT,
  `maphieuban` int NOT NULL,
  `ngaybangiao` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `noidungbangiao` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `ghichu` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`mabanggiao`),
  UNIQUE KEY `maphieuban` (`maphieuban`),
  CONSTRAINT `fk_bangiaoxe_phieuban` FOREIGN KEY (`maphieuban`) REFERENCES `phieuban` (`maphieuban`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `chinhsach_hieuluc` (
  `machinhsach` int NOT NULL AUTO_INCREMENT,
  `ma` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `gia_tri` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `la_tam` tinyint NOT NULL DEFAULT '0',
  `hieuluc_tu` date NOT NULL,
  `hieuluc_den` date DEFAULT NULL,
  `ghichu` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nguoitao` int DEFAULT NULL,
  `ngaytao` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`machinhsach`),
  UNIQUE KEY `uq_chinhsach` (`ma`,`hieuluc_tu`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `chiphi_ban` (
  `machiphi` int NOT NULL AUTO_INCREMENT,
  `maphieuban` int NOT NULL,
  `loai` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sotien` decimal(15,2) NOT NULL,
  `ghichu` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `manhanvien` int NOT NULL,
  `trangthai` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'CHO_XAC_NHAN',
  `nguoixacnhan` int DEFAULT NULL,
  `ngayxacnhan` datetime DEFAULT NULL,
  `hinhthuc` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `lydo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ngaytao` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`machiphi`),
  KEY `ix_cpb_phieuban` (`maphieuban`),
  KEY `ix_cpb_trangthai` (`trangthai`),
  KEY `fk_cpb_nv` (`manhanvien`),
  KEY `fk_cpb_nguoixn` (`nguoixacnhan`),
  CONSTRAINT `fk_cpb_nguoixn` FOREIGN KEY (`nguoixacnhan`) REFERENCES `nhanvien` (`manhanvien`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_cpb_nv` FOREIGN KEY (`manhanvien`) REFERENCES `nhanvien` (`manhanvien`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_cpb_phieuban` FOREIGN KEY (`maphieuban`) REFERENCES `phieuban` (`maphieuban`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `chitietspa` (
  `machitietspa` int NOT NULL AUTO_INCREMENT,
  `maphieuspa` int NOT NULL,
  `hangmuc_congviec` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `chiphi_thucte` decimal(15,2) NOT NULL DEFAULT '0.00',
  `ghichu` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`machitietspa`),
  KEY `fk_chitietspa_phieuspa` (`maphieuspa`),
  CONSTRAINT `fk_chitietspa_phieuspa` FOREIGN KEY (`maphieuspa`) REFERENCES `phieuspa` (`maphieuspa`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `congno` (
  `macongno` int NOT NULL AUTO_INCREMENT,
  `loai` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `doituong` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL,
  `madoitac` int DEFAULT NULL,
  `ten_doituong` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `maphieuban` int DEFAULT NULL,
  `maphieunhap` int DEFAULT NULL,
  `sotien_goc` decimal(15,2) NOT NULL,
  `da_thanh_toan` decimal(15,2) NOT NULL DEFAULT '0.00',
  `han_thanhtoan` date NOT NULL,
  `trangthai` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'MO',
  `ghichu` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `manhanvien` int NOT NULL,
  `ngaytao` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`macongno`),
  UNIQUE KEY `uq_cn_phieuban` (`maphieuban`,`loai`),
  UNIQUE KEY `uq_cn_phieunhap` (`maphieunhap`,`loai`),
  KEY `ix_cn_loai_tt` (`loai`,`trangthai`),
  KEY `fk_cn_doitac` (`madoitac`),
  KEY `fk_cn_nv` (`manhanvien`),
  CONSTRAINT `fk_cn_doitac` FOREIGN KEY (`madoitac`) REFERENCES `doitac` (`madoitac`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_cn_nv` FOREIGN KEY (`manhanvien`) REFERENCES `nhanvien` (`manhanvien`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_cn_phieuban` FOREIGN KEY (`maphieuban`) REFERENCES `phieuban` (`maphieuban`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_cn_phieunhap` FOREIGN KEY (`maphieunhap`) REFERENCES `phieunhap` (`maphieunhap`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `doitac` (
  `madoitac` int NOT NULL AUTO_INCREMENT,
  `tendoitac` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `loai_doitac` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sodienthoai` varchar(15) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `diachi` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sotk_nganhang` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ghichu` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`madoitac`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `giaodichtaichinh` (
  `magiaodich` int NOT NULL AUTO_INCREMENT,
  `loaiphieu` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `loai_nghiepvu` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sotien` decimal(15,2) NOT NULL,
  `noidung` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `hinhthucthanhtoan` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ngaygiaodich` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `manhanvien` int NOT NULL,
  `maphieunhap` int DEFAULT NULL,
  `maphieuban` int DEFAULT NULL,
  `maphieuspa` int DEFAULT NULL,
  `macongno` int DEFAULT NULL,
  `machiphiban` int DEFAULT NULL,
  `dao_cua` int DEFAULT NULL,
  PRIMARY KEY (`magiaodich`),
  UNIQUE KEY `uq_gd_dao` (`dao_cua`),
  KEY `fk_gd_nhanvien` (`manhanvien`),
  KEY `fk_gd_phieunhap` (`maphieunhap`),
  KEY `fk_gd_phieuban` (`maphieuban`),
  KEY `fk_gd_phieuspa` (`maphieuspa`),
  KEY `ix_gd_loai` (`loai_nghiepvu`),
  KEY `fk_gd_congno` (`macongno`),
  KEY `fk_gd_chiphiban` (`machiphiban`),
  CONSTRAINT `fk_gd_chiphiban` FOREIGN KEY (`machiphiban`) REFERENCES `chiphi_ban` (`machiphi`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_gd_congno` FOREIGN KEY (`macongno`) REFERENCES `congno` (`macongno`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_gd_dao` FOREIGN KEY (`dao_cua`) REFERENCES `giaodichtaichinh` (`magiaodich`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_gd_nhanvien` FOREIGN KEY (`manhanvien`) REFERENCES `nhanvien` (`manhanvien`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_gd_phieuban` FOREIGN KEY (`maphieuban`) REFERENCES `phieuban` (`maphieuban`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_gd_phieunhap` FOREIGN KEY (`maphieunhap`) REFERENCES `phieunhap` (`maphieunhap`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_gd_phieuspa` FOREIGN KEY (`maphieuspa`) REFERENCES `phieuspa` (`maphieuspa`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50003 TRIGGER `tr_gd_chan_update` BEFORE UPDATE ON `giaodichtaichinh` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'giaodichtaichinh chi duoc them (dung but toan dao)' */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50003 TRIGGER `tr_gd_chan_delete` BEFORE DELETE ON `giaodichtaichinh` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'giaodichtaichinh chi duoc them (dung but toan dao)' */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `hangmuc_kiemdinh` (
  `mahangmuc` int NOT NULL AUTO_INCREMENT,
  `makiemdinh` int NOT NULL,
  `nhom` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ten_hangmuc` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tinhtrang` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mucdo` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'BINH_THUONG',
  `chiphi_dukien` decimal(15,2) NOT NULL DEFAULT '0.00',
  PRIMARY KEY (`mahangmuc`),
  KEY `fk_hmkd_kiemdinh` (`makiemdinh`),
  CONSTRAINT `fk_hmkd_kiemdinh` FOREIGN KEY (`makiemdinh`) REFERENCES `kiemdinh_xe` (`makiemdinh`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `khachhang` (
  `makhachhang` int NOT NULL AUTO_INCREMENT,
  `hoten` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `socccd` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sodienthoai` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `diachi` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nguonkhach` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nhucau` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ghichu` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`makhachhang`),
  UNIQUE KEY `socccd` (`socccd`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `kiemdinh_xe` (
  `makiemdinh` int NOT NULL AUTO_INCREMENT,
  `maxe` int NOT NULL,
  `maphieunhap` int DEFAULT NULL,
  `nguoikiemdinh` int NOT NULL,
  `ngaykiemdinh` date NOT NULL,
  `ketqua` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `co_loi_nghiem_trong` tinyint NOT NULL DEFAULT '0',
  `ghichu` text COLLATE utf8mb4_unicode_ci,
  `ngaytao` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`makiemdinh`),
  KEY `ix_kd_phieunhap` (`maphieunhap`),
  KEY `fk_kd_xe` (`maxe`),
  KEY `fk_kd_nguoi` (`nguoikiemdinh`),
  CONSTRAINT `fk_kd_nguoi` FOREIGN KEY (`nguoikiemdinh`) REFERENCES `nhanvien` (`manhanvien`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_kd_phieunhap` FOREIGN KEY (`maphieunhap`) REFERENCES `phieunhap` (`maphieunhap`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_kd_xe` FOREIGN KEY (`maxe`) REFERENCES `xe` (`maxe`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `nhanvien` (
  `manhanvien` int NOT NULL AUTO_INCREMENT,
  `hoten` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ngaysinh` date DEFAULT NULL,
  `gioitinh` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sodienthoai` varchar(15) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `diachi` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `chucvu` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mataikhoan` int NOT NULL,
  PRIMARY KEY (`manhanvien`),
  UNIQUE KEY `mataikhoan` (`mataikhoan`),
  CONSTRAINT `fk_nhanvien_taikhoan` FOREIGN KEY (`mataikhoan`) REFERENCES `taikhoan` (`mataikhoan`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `nhatky_hethong` (
  `manhatky` bigint NOT NULL AUTO_INCREMENT,
  `thoigian` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `mataikhoan` int DEFAULT NULL,
  `hanhdong` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `doituong` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `madoituong` int DEFAULT NULL,
  `chitiet` text COLLATE utf8mb4_unicode_ci,
  `ip` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`manhatky`),
  KEY `ix_nk_thoigian` (`thoigian`),
  KEY `ix_nk_hanhdong` (`hanhdong`),
  KEY `ix_nk_doituong` (`doituong`,`madoituong`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50003 TRIGGER `tr_nhatky_chan_update` BEFORE UPDATE ON `nhatky_hethong` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'nhatky_hethong chi duoc them' */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50003 TRIGGER `tr_nhatky_chan_delete` BEFORE DELETE ON `nhatky_hethong` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'nhatky_hethong chi duoc them' */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `phienban_dexuat` (
  `maphienban` int NOT NULL AUTO_INCREMENT,
  `maphieunhap` int NOT NULL,
  `sophienban` int NOT NULL,
  `gia_dexuat_mua` decimal(15,2) NOT NULL,
  `gia_ban_kyvong` decimal(15,2) NOT NULL,
  `chiphi_sau_mua` decimal(15,2) NOT NULL DEFAULT '0.00',
  `chiphi_ban` decimal(15,2) NOT NULL DEFAULT '0.00',
  `chiphi_von_thue` decimal(15,2) NOT NULL DEFAULT '0.00',
  `loinhuan_muctieu` decimal(15,2) NOT NULL DEFAULT '0.00',
  `gia_mua_toida` decimal(15,2) NOT NULL,
  `dakhoa` tinyint NOT NULL DEFAULT '0',
  `ghichu` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nguoitao` int NOT NULL,
  `ngaytao` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`maphienban`),
  UNIQUE KEY `uq_phienban` (`maphieunhap`,`sophienban`),
  KEY `fk_pbdx_nguoitao` (`nguoitao`),
  CONSTRAINT `fk_pbdx_nguoitao` FOREIGN KEY (`nguoitao`) REFERENCES `nhanvien` (`manhanvien`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_pbdx_phieunhap` FOREIGN KEY (`maphieunhap`) REFERENCES `phieunhap` (`maphieunhap`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `phieuban` (
  `maphieuban` int NOT NULL AUTO_INCREMENT,
  `maxe` int NOT NULL,
  `makhachhang` int NOT NULL,
  `manhanvien` int NOT NULL,
  `giaban_chot` decimal(15,2) NOT NULL,
  `tiencoc_ban` decimal(15,2) NOT NULL DEFAULT '0.00',
  `hinhthucthanhtoan` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nganhang_hotro` int DEFAULT NULL,
  `trangthaivay` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ngaytao` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ngayban` datetime DEFAULT NULL,
  `trangthai_giaodich` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ngayhuy` datetime DEFAULT NULL,
  `lydohuy` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `xuly_coc` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nguoihuy` int DEFAULT NULL,
  `khoa_xe_hieu_luc` int GENERATED ALWAYS AS ((case when (`trangthai_giaodich` in (_utf8mb4'DEPOSITED',_utf8mb4'SOLD')) then `maxe` else NULL end)) VIRTUAL,
  `giavon_chot` decimal(15,2) DEFAULT NULL,
  `hinhthuc_coc` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'cash',
  PRIMARY KEY (`maphieuban`),
  UNIQUE KEY `uq_phieuban_xe_hieu_luc` (`khoa_xe_hieu_luc`),
  KEY `fk_phieuban_khachhang` (`makhachhang`),
  KEY `fk_phieuban_nhanvien` (`manhanvien`),
  KEY `fk_phieuban_nganhang` (`nganhang_hotro`),
  KEY `ix_phieuban_maxe` (`maxe`),
  CONSTRAINT `fk_phieuban_khachhang` FOREIGN KEY (`makhachhang`) REFERENCES `khachhang` (`makhachhang`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_phieuban_nganhang` FOREIGN KEY (`nganhang_hotro`) REFERENCES `doitac` (`madoitac`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_phieuban_nhanvien` FOREIGN KEY (`manhanvien`) REFERENCES `nhanvien` (`manhanvien`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_phieuban_xe` FOREIGN KEY (`maxe`) REFERENCES `xe` (`maxe`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `phieunhap` (
  `maphieunhap` int NOT NULL AUTO_INCREMENT,
  `maxe` int NOT NULL,
  `manhanvien` int NOT NULL,
  `madoitac` int DEFAULT NULL,
  `tenchuxe` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sdt_chuxe` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `giamua_chot` decimal(15,2) NOT NULL DEFAULT '0.00',
  `tiencoc_mua` decimal(15,2) NOT NULL DEFAULT '0.00',
  `hinhthucgiayto` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ngaycongchung` date DEFAULT NULL,
  `ngaynhap` date DEFAULT NULL,
  `trangthai` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `giachao` decimal(15,2) DEFAULT NULL,
  `ghichu` text COLLATE utf8mb4_unicode_ci,
  `nguoiduyet` int DEFAULT NULL,
  `ngayduyet` datetime DEFAULT NULL,
  `lydo_duyet` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `han_hieu_luc` date DEFAULT NULL,
  `ngaytrinh` datetime DEFAULT NULL,
  `ngayhoantat` datetime DEFAULT NULL,
  `nguoihoantat` int DEFAULT NULL,
  `ngaytao` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `khoa_xe_dangxuly` int GENERATED ALWAYS AS ((case when (`trangthai` in (_utf8mb4'NHAP',_utf8mb4'CHO_DUYET',_utf8mb4'CAN_BO_SUNG',_utf8mb4'DA_DUYET')) then `maxe` else NULL end)) VIRTUAL,
  PRIMARY KEY (`maphieunhap`),
  UNIQUE KEY `uq_phieunhap_xe_dangxuly` (`khoa_xe_dangxuly`),
  KEY `fk_phieunhap_nhanvien` (`manhanvien`),
  KEY `fk_phieunhap_doitac` (`madoitac`),
  KEY `ix_phieunhap_maxe` (`maxe`),
  KEY `fk_phieunhap_nguoiduyet` (`nguoiduyet`),
  KEY `fk_phieunhap_nguoihoantat` (`nguoihoantat`),
  CONSTRAINT `fk_phieunhap_doitac` FOREIGN KEY (`madoitac`) REFERENCES `doitac` (`madoitac`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_phieunhap_nguoiduyet` FOREIGN KEY (`nguoiduyet`) REFERENCES `nhanvien` (`manhanvien`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_phieunhap_nguoihoantat` FOREIGN KEY (`nguoihoantat`) REFERENCES `nhanvien` (`manhanvien`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_phieunhap_nhanvien` FOREIGN KEY (`manhanvien`) REFERENCES `nhanvien` (`manhanvien`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_phieunhap_xe` FOREIGN KEY (`maxe`) REFERENCES `xe` (`maxe`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `phieuspa` (
  `maphieuspa` int NOT NULL AUTO_INCREMENT,
  `maxe` int NOT NULL,
  `madoitac` int NOT NULL,
  `manhanvien` int NOT NULL,
  `ngaybatdau` date NOT NULL,
  `ngayketthuc_dukien` date DEFAULT NULL,
  `tongchiphi_dukien` decimal(15,2) DEFAULT NULL,
  `trangthai` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ghichu` text COLLATE utf8mb4_unicode_ci,
  `ngayhoantat` datetime DEFAULT NULL,
  PRIMARY KEY (`maphieuspa`),
  KEY `fk_phieuspa_xe` (`maxe`),
  KEY `fk_phieuspa_doitac` (`madoitac`),
  KEY `fk_phieuspa_nhanvien` (`manhanvien`),
  CONSTRAINT `fk_phieuspa_doitac` FOREIGN KEY (`madoitac`) REFERENCES `doitac` (`madoitac`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_phieuspa_nhanvien` FOREIGN KEY (`manhanvien`) REFERENCES `nhanvien` (`manhanvien`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_phieuspa_xe` FOREIGN KEY (`maxe`) REFERENCES `xe` (`maxe`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `schema_migrations` (
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `applied_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `taikhoan` (
  `mataikhoan` int NOT NULL AUTO_INCREMENT,
  `tendangnhap` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `matkhau` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phanquyen` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `trangthai` tinyint NOT NULL DEFAULT '1',
  `ngaytao` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `so_lan_sai` smallint NOT NULL DEFAULT '0',
  `khoa_den` datetime DEFAULT NULL,
  `doimatkhau_batbuoc` tinyint NOT NULL DEFAULT '0',
  `dangnhap_cuoi` datetime DEFAULT NULL,
  PRIMARY KEY (`mataikhoan`),
  UNIQUE KEY `tendangnhap` (`tendangnhap`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `trangthaixe_log` (
  `malog` int NOT NULL AUTO_INCREMENT,
  `maxe` int NOT NULL,
  `trangthai_cu` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `trangthai_moi` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `manhanvien` int NOT NULL,
  `thoigianthaydoi` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ghichu` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`malog`),
  KEY `fk_log_xe` (`maxe`),
  KEY `fk_log_nhanvien` (`manhanvien`),
  CONSTRAINT `fk_log_nhanvien` FOREIGN KEY (`manhanvien`) REFERENCES `nhanvien` (`manhanvien`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_log_xe` FOREIGN KEY (`maxe`) REFERENCES `xe` (`maxe`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xe` (
  `maxe` int NOT NULL AUTO_INCREMENT,
  `bienso` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sokhung` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `somay` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `hangxe` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `dongxe` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `namsanxuat` year NOT NULL,
  `odo` int NOT NULL DEFAULT '0',
  `mausac` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `xuatxu` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tinhtrang_phaply` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `trangthai` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'NEW',
  `giamua_vao` decimal(15,2) NOT NULL DEFAULT '0.00',
  `tongchiphi_spa` decimal(15,2) NOT NULL DEFAULT '0.00',
  `giavon` decimal(15,2) NOT NULL DEFAULT '0.00',
  `giaban_dukien` decimal(15,2) DEFAULT NULL,
  `mota` text COLLATE utf8mb4_unicode_ci,
  `hinhanh` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ngaynhap` date DEFAULT NULL,
  PRIMARY KEY (`maxe`),
  UNIQUE KEY `bienso` (`bienso`),
  UNIQUE KEY `sokhung` (`sokhung`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



-- Chính sách mặc định (hạn mức duyệt 300 triệu là SỐ TẠM: hãy đặt số thật ở menu Quản trị > Chính sách).
INSERT INTO chinhsach_hieuluc (ma, gia_tri, la_tam, hieuluc_tu, ghichu) VALUES ('HAN_HIEU_LUC_DE_XUAT_MUA', '7', 0, '2020-01-01', 'Số ngày một đề xuất mua đã duyệt còn hiệu lực (thiết kế v3, D-07)');
INSERT INTO chinhsach_hieuluc (ma, gia_tri, la_tam, hieuluc_tu, ghichu) VALUES ('MAKER_CHECKER', '1', 0, '2020-01-01', '1 = người duyệt phải khác người lập đề xuất; 0 = cho phép tự duyệt');
INSERT INTO chinhsach_hieuluc (ma, gia_tri, la_tam, hieuluc_tu, ghichu) VALUES ('HAN_MUC_DUYET_MUA', '300000000', 1, '2020-01-01', 'SỐ TẠM: Quản lý tự duyệt đến mức này (đ); vượt mức cần Tổng Giám đốc. Hãy đặt số thật.');
-- Ghi nhận các migration đã nằm sẵn trong cấu trúc trên, để tools/migrate.php không chạy lại.
INSERT INTO schema_migrations (name) VALUES ('001_nen_tang_va_sua_loi_schema');
INSERT INTO schema_migrations (name) VALUES ('002_bao_mat_va_nhat_ky');
INSERT INTO schema_migrations (name) VALUES ('003_tai_chinh_coc_ban_huy');
INSERT INTO schema_migrations (name) VALUES ('004_spa_gia_von');
INSERT INTO schema_migrations (name) VALUES ('005_gia_von_chot_khi_ban');
INSERT INTO schema_migrations (name) VALUES ('006_thu_mua');
INSERT INTO schema_migrations (name) VALUES ('007_tai_chinh_cong_no');

SET FOREIGN_KEY_CHECKS = 1;
