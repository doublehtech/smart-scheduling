-- Smart Scheduling – dữ liệu demo ngày 17/12/2026
-- Cấu trúc bảng. XÓA và tạo lại toàn bộ bảng trong database đang chọn.
-- Mật khẩu mọi tài khoản: Password@123
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
SET UNIQUE_CHECKS = 0;

DROP TABLE IF EXISTS `bang_luongs`;
CREATE TABLE `bang_luongs` (
  `bang_luong_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `nhan_vien_id` bigint unsigned NOT NULL,
  `tu_ngay` date NOT NULL,
  `den_ngay` date NOT NULL,
  `tong_gio_lam` decimal(8,2) NOT NULL DEFAULT '0.00',
  `muc_luong_gio` decimal(12,2) NOT NULL,
  `luong_thuong` decimal(14,2) NOT NULL DEFAULT '0.00',
  `gio_le` decimal(8,2) NOT NULL DEFAULT '0.00',
  `tien_le` decimal(14,2) NOT NULL DEFAULT '0.00',
  `thuong_ca_mo` decimal(14,2) NOT NULL DEFAULT '0.00',
  `tong_tien` decimal(14,2) NOT NULL DEFAULT '0.00',
  `trang_thai` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nguoi_chot_id` bigint unsigned DEFAULT NULL,
  `thoi_gian_chot` datetime DEFAULT NULL,
  `ky_luong` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `snapshot_data` longtext COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`bang_luong_id`),
  KEY `bang_luongs_ky_luong_index` (`ky_luong`),
  KEY `fk_bang_luongs_nhan_vien_id` (`nhan_vien_id`),
  KEY `fk_bang_luongs_nguoi_chot_id` (`nguoi_chot_id`),
  CONSTRAINT `fk_bang_luongs_nguoi_chot_id` FOREIGN KEY (`nguoi_chot_id`) REFERENCES `tai_khoans` (`tai_khoan_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_bang_luongs_nhan_vien_id` FOREIGN KEY (`nhan_vien_id`) REFERENCES `nhan_viens` (`nhan_vien_id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `ca_maus`;
CREATE TABLE `ca_maus` (
  `ca_mau_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `ten_ca` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `gio_bat_dau` time NOT NULL,
  `gio_ket_thuc` time NOT NULL,
  `he_so_luong` decimal(3,2) NOT NULL DEFAULT '1.00',
  `trang_thai` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`ca_mau_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `ca_trongs`;
CREATE TABLE `ca_trongs` (
  `ca_trong_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `phan_cong_ca_id` bigint unsigned DEFAULT NULL,
  `lich_id` bigint unsigned DEFAULT NULL,
  `ca_mau_id` bigint unsigned DEFAULT NULL,
  `ngay_lam` date DEFAULT NULL,
  `role_tag_id` bigint unsigned DEFAULT NULL,
  `so_luong_can` int NOT NULL DEFAULT '1',
  `so_luong_da_nhan` int NOT NULL DEFAULT '0',
  `tien_thuong` decimal(12,2) NOT NULL DEFAULT '0.00',
  `nguon_goc` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'MANUAL',
  `yeu_cau_nghi_id` bigint unsigned DEFAULT NULL,
  `han_dang_ky` datetime DEFAULT NULL,
  `mo_ta` text COLLATE utf8mb4_unicode_ci,
  `trang_thai` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `version` int unsigned NOT NULL DEFAULT '1',
  `dong_luc` datetime DEFAULT NULL,
  `ly_do_dong` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nguoi_mo_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`ca_trong_id`),
  KEY `fk_ca_trongs_phan_cong_ca_id` (`phan_cong_ca_id`),
  KEY `fk_ca_trongs_lich_id` (`lich_id`),
  KEY `fk_ca_trongs_ca_mau_id` (`ca_mau_id`),
  KEY `fk_ca_trongs_role_tag_id` (`role_tag_id`),
  KEY `fk_ca_trongs_yeu_cau_nghi_id` (`yeu_cau_nghi_id`),
  KEY `fk_ca_trongs_nguoi_mo_id` (`nguoi_mo_id`),
  CONSTRAINT `fk_ca_trongs_ca_mau_id` FOREIGN KEY (`ca_mau_id`) REFERENCES `ca_maus` (`ca_mau_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_ca_trongs_lich_id` FOREIGN KEY (`lich_id`) REFERENCES `lich_lam_viecs` (`lich_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_ca_trongs_nguoi_mo_id` FOREIGN KEY (`nguoi_mo_id`) REFERENCES `tai_khoans` (`tai_khoan_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_ca_trongs_phan_cong_ca_id` FOREIGN KEY (`phan_cong_ca_id`) REFERENCES `phan_cong_cas` (`phan_cong_ca_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_ca_trongs_role_tag_id` FOREIGN KEY (`role_tag_id`) REFERENCES `role_tags` (`role_tag_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_ca_trongs_yeu_cau_nghi_id` FOREIGN KEY (`yeu_cau_nghi_id`) REFERENCES `yeu_cau_nghis` (`yeu_cau_nghi_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `cache`;
CREATE TABLE `cache` (
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` int NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `cache_locks`;
CREATE TABLE `cache_locks` (
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `owner` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` int NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_locks_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `cham_cong_dieu_chinhs`;
CREATE TABLE `cham_cong_dieu_chinhs` (
  `dieu_chinh_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `cham_cong_id` bigint unsigned DEFAULT NULL,
  `phan_cong_ca_id` bigint unsigned NOT NULL,
  `nguoi_chinh_id` bigint unsigned NOT NULL,
  `gio_vao_cu` datetime DEFAULT NULL,
  `gio_ra_cu` datetime DEFAULT NULL,
  `gio_vao_moi` datetime DEFAULT NULL,
  `gio_ra_moi` datetime DEFAULT NULL,
  `ly_do` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `thoi_diem_chinh` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`dieu_chinh_id`),
  KEY `cham_cong_dieu_chinhs_cham_cong_id_index` (`cham_cong_id`),
  KEY `cham_cong_dieu_chinhs_phan_cong_ca_id_index` (`phan_cong_ca_id`),
  KEY `cham_cong_dieu_chinhs_nguoi_chinh_id_index` (`nguoi_chinh_id`),
  CONSTRAINT `fk_cham_cong_dieu_chinhs_cham_cong_id` FOREIGN KEY (`cham_cong_id`) REFERENCES `cham_congs` (`cham_cong_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_cham_cong_dieu_chinhs_nguoi_chinh_id` FOREIGN KEY (`nguoi_chinh_id`) REFERENCES `tai_khoans` (`tai_khoan_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_cham_cong_dieu_chinhs_phan_cong_ca_id` FOREIGN KEY (`phan_cong_ca_id`) REFERENCES `phan_cong_cas` (`phan_cong_ca_id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `cham_congs`;
CREATE TABLE `cham_congs` (
  `cham_cong_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `phan_cong_ca_id` bigint unsigned NOT NULL,
  `gio_vao` datetime DEFAULT NULL,
  `gio_ra` datetime DEFAULT NULL,
  `vi_tri_vao` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `vi_tri_ra` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `anh_vao` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `khoang_cach_vao` int unsigned DEFAULT NULL,
  `khoang_cach_ra` int unsigned DEFAULT NULL,
  `do_chinh_xac_vao` double DEFAULT NULL,
  `do_chinh_xac_ra` double DEFAULT NULL,
  `device_id_vao` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `device_id_ra` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `trang_thai` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `gian_lan` tinyint(1) NOT NULL DEFAULT '0',
  `ly_do_gian_lan` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nguoi_danh_dau_gian_lan_id` bigint unsigned DEFAULT NULL,
  `thoi_gian_danh_dau_gian_lan` datetime DEFAULT NULL,
  `gio_vao_goc` datetime DEFAULT NULL,
  `gio_ra_goc` datetime DEFAULT NULL,
  `trang_thai_goc` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`cham_cong_id`),
  UNIQUE KEY `cham_congs_phan_cong_ca_id_unique` (`phan_cong_ca_id`),
  KEY `fk_cham_congs_nguoi_danh_dau_gian_lan_id` (`nguoi_danh_dau_gian_lan_id`),
  CONSTRAINT `fk_cham_congs_nguoi_danh_dau_gian_lan_id` FOREIGN KEY (`nguoi_danh_dau_gian_lan_id`) REFERENCES `tai_khoans` (`tai_khoan_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_cham_congs_phan_cong_ca_id` FOREIGN KEY (`phan_cong_ca_id`) REFERENCES `phan_cong_cas` (`phan_cong_ca_id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `dang_ky_ca_kha_dungs`;
CREATE TABLE `dang_ky_ca_kha_dungs` (
  `dang_ky_kha_dung_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tuan_dang_ky_id` bigint unsigned NOT NULL,
  `ca_mau_id` bigint unsigned NOT NULL,
  `thu_trong_tuan` tinyint unsigned NOT NULL,
  `trang_thai` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`dang_ky_kha_dung_id`),
  KEY `fk_dang_ky_ca_kha_dungs_tuan_dang_ky_id` (`tuan_dang_ky_id`),
  KEY `fk_dang_ky_ca_kha_dungs_ca_mau_id` (`ca_mau_id`),
  CONSTRAINT `fk_dang_ky_ca_kha_dungs_ca_mau_id` FOREIGN KEY (`ca_mau_id`) REFERENCES `ca_maus` (`ca_mau_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_dang_ky_ca_kha_dungs_tuan_dang_ky_id` FOREIGN KEY (`tuan_dang_ky_id`) REFERENCES `tuan_dang_kis` (`tuan_dang_ky_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `dang_ky_ca_trongs`;
CREATE TABLE `dang_ky_ca_trongs` (
  `dang_ky_ca_trong_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `ca_trong_id` bigint unsigned NOT NULL,
  `nhan_vien_id` bigint unsigned NOT NULL,
  `thoi_gian_dang_ky` datetime NOT NULL,
  `trang_thai` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ghi_chu` text COLLATE utf8mb4_unicode_ci,
  `ly_do_tu_choi` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`dang_ky_ca_trong_id`),
  KEY `fk_dang_ky_ca_trongs_ca_trong_id` (`ca_trong_id`),
  KEY `fk_dang_ky_ca_trongs_nhan_vien_id` (`nhan_vien_id`),
  CONSTRAINT `fk_dang_ky_ca_trongs_ca_trong_id` FOREIGN KEY (`ca_trong_id`) REFERENCES `ca_trongs` (`ca_trong_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_dang_ky_ca_trongs_nhan_vien_id` FOREIGN KEY (`nhan_vien_id`) REFERENCES `nhan_viens` (`nhan_vien_id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `failed_jobs`;
CREATE TABLE `failed_jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `connection` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `queue` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `exception` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `giai_trinh_cham_congs`;
CREATE TABLE `giai_trinh_cham_congs` (
  `giai_trinh_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `phan_cong_ca_id` bigint unsigned NOT NULL,
  `nhan_vien_id` bigint unsigned NOT NULL,
  `loai` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'missing_checkout',
  `gio_vao_de_xuat` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gio_ra_de_xuat` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ly_do` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `trang_thai` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'PENDING',
  `ly_do_tu_choi` text COLLATE utf8mb4_unicode_ci,
  `ghi_chu_quan_ly` text COLLATE utf8mb4_unicode_ci,
  `nguoi_duyet_id` bigint unsigned DEFAULT NULL,
  `thoi_gian_duyet` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`giai_trinh_id`),
  KEY `giai_trinh_cham_congs_phan_cong_ca_id_index` (`phan_cong_ca_id`),
  KEY `giai_trinh_cham_congs_nhan_vien_id_index` (`nhan_vien_id`),
  KEY `fk_giai_trinh_cham_congs_nguoi_duyet_id` (`nguoi_duyet_id`),
  CONSTRAINT `fk_giai_trinh_cham_congs_nguoi_duyet_id` FOREIGN KEY (`nguoi_duyet_id`) REFERENCES `tai_khoans` (`tai_khoan_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_giai_trinh_cham_congs_nhan_vien_id` FOREIGN KEY (`nhan_vien_id`) REFERENCES `nhan_viens` (`nhan_vien_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_giai_trinh_cham_congs_phan_cong_ca_id` FOREIGN KEY (`phan_cong_ca_id`) REFERENCES `phan_cong_cas` (`phan_cong_ca_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `job_batches`;
CREATE TABLE `job_batches` (
  `id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `total_jobs` int NOT NULL,
  `pending_jobs` int NOT NULL,
  `failed_jobs` int NOT NULL,
  `failed_job_ids` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `options` mediumtext COLLATE utf8mb4_unicode_ci,
  `cancelled_at` int DEFAULT NULL,
  `created_at` int NOT NULL,
  `finished_at` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `jobs`;
CREATE TABLE `jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `attempts` tinyint unsigned NOT NULL,
  `reserved_at` int unsigned DEFAULT NULL,
  `available_at` int unsigned NOT NULL,
  `created_at` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `lich_lam_viecs`;
CREATE TABLE `lich_lam_viecs` (
  `lich_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tu_ngay` date NOT NULL,
  `den_ngay` date NOT NULL,
  `phien_ban` int unsigned NOT NULL DEFAULT '1',
  `trang_thai` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tao_boi` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`lich_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `migrations`;
CREATE TABLE `migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `batch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `nhan_viens`;
CREATE TABLE `nhan_viens` (
  `nhan_vien_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `hinh_anh` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `role_tag_id` bigint unsigned NOT NULL,
  `tai_khoan_id` bigint unsigned DEFAULT NULL,
  `ho_ten` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `so_dien_thoai` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dia_chi` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ngay_sinh` date DEFAULT NULL,
  `loai_hop_dong` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `muc_luong_gio` decimal(12,2) NOT NULL,
  `trang_thai` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`nhan_vien_id`),
  UNIQUE KEY `nhan_viens_tai_khoan_id_unique` (`tai_khoan_id`),
  KEY `fk_nhan_viens_role_tag_id` (`role_tag_id`),
  CONSTRAINT `fk_nhan_viens_role_tag_id` FOREIGN KEY (`role_tag_id`) REFERENCES `role_tags` (`role_tag_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_nhan_viens_tai_khoan_id` FOREIGN KEY (`tai_khoan_id`) REFERENCES `tai_khoans` (`tai_khoan_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `nhu_cau_cas`;
CREATE TABLE `nhu_cau_cas` (
  `nhu_cau_ca_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `ca_mau_id` bigint unsigned NOT NULL,
  `ngay_lam` date NOT NULL,
  `so_luong_can` int unsigned NOT NULL,
  `role_tag_id` bigint unsigned NOT NULL,
  `ghi_chu` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`nhu_cau_ca_id`),
  KEY `fk_nhu_cau_cas_ca_mau_id` (`ca_mau_id`),
  KEY `fk_nhu_cau_cas_role_tag_id` (`role_tag_id`),
  CONSTRAINT `fk_nhu_cau_cas_ca_mau_id` FOREIGN KEY (`ca_mau_id`) REFERENCES `ca_maus` (`ca_mau_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_nhu_cau_cas_role_tag_id` FOREIGN KEY (`role_tag_id`) REFERENCES `role_tags` (`role_tag_id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `password_reset_tokens`;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `personal_access_tokens`;
CREATE TABLE `personal_access_tokens` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tokenable_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tokenable_id` bigint unsigned NOT NULL,
  `name` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `abilities` text COLLATE utf8mb4_unicode_ci,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `personal_access_tokens_token_unique` (`token`),
  KEY `personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`,`tokenable_id`),
  KEY `personal_access_tokens_expires_at_index` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `phan_cong_cas`;
CREATE TABLE `phan_cong_cas` (
  `phan_cong_ca_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `lich_id` bigint unsigned NOT NULL,
  `nhu_cau_ca_id` bigint unsigned DEFAULT NULL,
  `nhan_vien_id` bigint unsigned NOT NULL,
  `ca_mau_id` bigint unsigned NOT NULL,
  `ngay_lam` date NOT NULL,
  `trang_thai` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `xac_nhan` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`phan_cong_ca_id`),
  KEY `idx_pcc_nhanvien_ngaylam` (`nhan_vien_id`,`ngay_lam`),
  KEY `fk_phan_cong_cas_lich_id` (`lich_id`),
  KEY `fk_phan_cong_cas_nhu_cau_ca_id` (`nhu_cau_ca_id`),
  KEY `fk_phan_cong_cas_ca_mau_id` (`ca_mau_id`),
  CONSTRAINT `fk_phan_cong_cas_ca_mau_id` FOREIGN KEY (`ca_mau_id`) REFERENCES `ca_maus` (`ca_mau_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_phan_cong_cas_lich_id` FOREIGN KEY (`lich_id`) REFERENCES `lich_lam_viecs` (`lich_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_phan_cong_cas_nhan_vien_id` FOREIGN KEY (`nhan_vien_id`) REFERENCES `nhan_viens` (`nhan_vien_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_phan_cong_cas_nhu_cau_ca_id` FOREIGN KEY (`nhu_cau_ca_id`) REFERENCES `nhu_cau_cas` (`nhu_cau_ca_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `rang_buoc`;
CREATE TABLE `rang_buoc` (
  `id_rang_buoc` bigint unsigned NOT NULL AUTO_INCREMENT,
  `ma_rang_buoc` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ten_rang_buoc` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `loai_rang_buoc` enum('HARD','SOFT') COLLATE utf8mb4_unicode_ci NOT NULL,
  `gia_tri` json NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id_rang_buoc`),
  UNIQUE KEY `rang_buoc_ma_rang_buoc_unique` (`ma_rang_buoc`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `role_tags`;
CREATE TABLE `role_tags` (
  `role_tag_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `ten_role` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mo_ta` text COLLATE utf8mb4_unicode_ci,
  `trang_thai` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`role_tag_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sessions`;
CREATE TABLE `sessions` (
  `id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_ci,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_activity` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `tai_khoans`;
CREATE TABLE `tai_khoans` (
  `tai_khoan_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mat_khau` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `vai_tro` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `trang_thai` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `must_change_password` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `tat_email_loai` json DEFAULT NULL,
  PRIMARY KEY (`tai_khoan_id`),
  UNIQUE KEY `tai_khoans_email_unique` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `thong_baos`;
CREATE TABLE `thong_baos` (
  `thong_bao_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tai_khoan_id` bigint unsigned NOT NULL,
  `tieu_de` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `noi_dung` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `loai` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'system',
  `duong_dan` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `da_doc` tinyint(1) NOT NULL DEFAULT '0',
  `doc_luc` datetime DEFAULT NULL,
  `da_gui_mail` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `khoa_nhac` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`thong_bao_id`),
  KEY `thong_baos_tai_khoan_id_da_doc_index` (`tai_khoan_id`,`da_doc`),
  KEY `thong_baos_tai_khoan_id_index` (`tai_khoan_id`),
  KEY `thong_baos_tai_khoan_id_khoa_nhac_index` (`tai_khoan_id`,`khoa_nhac`),
  CONSTRAINT `fk_thong_baos_tai_khoan_id` FOREIGN KEY (`tai_khoan_id`) REFERENCES `tai_khoans` (`tai_khoan_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `tuan_dang_kis`;
CREATE TABLE `tuan_dang_kis` (
  `tuan_dang_ky_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `nhan_vien_id` bigint unsigned NOT NULL,
  `tu_ngay` date NOT NULL,
  `den_ngay` date NOT NULL,
  `trang_thai` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `thoi_gian_gui` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`tuan_dang_ky_id`),
  KEY `fk_tuan_dang_kis_nhan_vien_id` (`nhan_vien_id`),
  CONSTRAINT `fk_tuan_dang_kis_nhan_vien_id` FOREIGN KEY (`nhan_vien_id`) REFERENCES `nhan_viens` (`nhan_vien_id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `remember_token` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `yeu_cau_doi_cas`;
CREATE TABLE `yeu_cau_doi_cas` (
  `doi_ca_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `nguoi_gui_id` bigint unsigned NOT NULL,
  `nguoi_nhan_id` bigint unsigned NOT NULL,
  `ca_gui_id` bigint unsigned DEFAULT NULL,
  `ca_nhan_id` bigint unsigned DEFAULT NULL,
  `ly_do` text COLLATE utf8mb4_unicode_ci,
  `trang_thai` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `thoi_gian_phan_hoi` text COLLATE utf8mb4_unicode_ci,
  `nguoi_duyet_id` bigint unsigned DEFAULT NULL,
  `thoi_gian_duyet` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`doi_ca_id`),
  KEY `fk_yeu_cau_doi_cas_nguoi_gui_id` (`nguoi_gui_id`),
  KEY `fk_yeu_cau_doi_cas_nguoi_nhan_id` (`nguoi_nhan_id`),
  KEY `fk_yeu_cau_doi_cas_ca_gui_id` (`ca_gui_id`),
  KEY `fk_yeu_cau_doi_cas_ca_nhan_id` (`ca_nhan_id`),
  KEY `fk_yeu_cau_doi_cas_nguoi_duyet_id` (`nguoi_duyet_id`),
  CONSTRAINT `fk_yeu_cau_doi_cas_ca_gui_id` FOREIGN KEY (`ca_gui_id`) REFERENCES `phan_cong_cas` (`phan_cong_ca_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_yeu_cau_doi_cas_ca_nhan_id` FOREIGN KEY (`ca_nhan_id`) REFERENCES `phan_cong_cas` (`phan_cong_ca_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_yeu_cau_doi_cas_nguoi_duyet_id` FOREIGN KEY (`nguoi_duyet_id`) REFERENCES `tai_khoans` (`tai_khoan_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_yeu_cau_doi_cas_nguoi_gui_id` FOREIGN KEY (`nguoi_gui_id`) REFERENCES `nhan_viens` (`nhan_vien_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_yeu_cau_doi_cas_nguoi_nhan_id` FOREIGN KEY (`nguoi_nhan_id`) REFERENCES `nhan_viens` (`nhan_vien_id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `yeu_cau_nghis`;
CREATE TABLE `yeu_cau_nghis` (
  `yeu_cau_nghi_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `nhan_vien_id` bigint unsigned NOT NULL,
  `tu_ngay` date NOT NULL,
  `den_ngay` date NOT NULL,
  `ly_do` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `trang_thai` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nguoi_duyet_id` bigint unsigned DEFAULT NULL,
  `thoi_gian_duyet` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`yeu_cau_nghi_id`),
  KEY `idx_ycn_nhanvien_status` (`nhan_vien_id`,`trang_thai`),
  KEY `idx_ycn_dates` (`tu_ngay`,`den_ngay`),
  KEY `idx_ycn_trangthai` (`trang_thai`),
  KEY `fk_yeu_cau_nghis_nguoi_duyet_id` (`nguoi_duyet_id`),
  CONSTRAINT `fk_yeu_cau_nghis_nguoi_duyet_id` FOREIGN KEY (`nguoi_duyet_id`) REFERENCES `tai_khoans` (`tai_khoan_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_yeu_cau_nghis_nhan_vien_id` FOREIGN KEY (`nhan_vien_id`) REFERENCES `nhan_viens` (`nhan_vien_id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `migrations` VALUES
(1,'0001_01_01_000000_create_users_table',1),
(2,'0001_01_01_000001_create_cache_table',1),
(3,'0001_01_01_000002_create_jobs_table',1),
(4,'2026_09_20_105318_create_personal_access_tokens_table',1),
(5,'2026_10_13_140456_create_tai_khoans_table',1),
(6,'2026_10_13_140508_create_nhan_viens_table',1),
(7,'2026_10_13_140537_create_nhu_cau_cas_table',1),
(8,'2026_10_13_140548_create_phan_cong_cas_table',1),
(9,'2026_10_13_140605_create_lich_lam_viecs_table',1),
(10,'2026_10_13_140626_create_dang_ky_ca_kha_dungs_table',1),
(11,'2026_10_13_140642_create_role_tags_table',1),
(12,'2026_10_13_140658_create_ca_maus_table',1),
(13,'2026_10_13_140710_create_bang_luongs_table',1),
(14,'2026_10_13_140722_create_cham_congs_table',1),
(15,'2026_10_13_140732_create_ca_trongs_table',1),
(16,'2026_10_13_140744_create_dang_ky_ca_trongs_table',1),
(17,'2026_10_13_140801_create_tuan_dang_kis_table',1),
(18,'2026_10_13_140813_create_yeu_cau_nghis_table',1),
(19,'2026_10_13_140824_create_yeu_cau_doi_cas_table',1),
(20,'2026_10_20_135111_create_rang_buoc_table',1),
(21,'2026_10_20_140206_update_rang_buoc_table',1),
(22,'2026_10_20_215500_add_he_so_luong_to_ca_maus_table',1),
(23,'2026_11_04_000001_add_must_change_password_to_tai_khoans_table',1),
(24,'2026_11_04_000004_enhance_ca_trongs_and_dang_ky_ca_trongs_table',1),
(25,'2026_11_10_000001_add_dia_chi_to_nhan_viens_table',1),
(26,'2026_11_11_000001_add_index_to_phan_cong_cas_table',1),
(27,'2026_11_11_000001_create_cham_cong_dieu_chinhs_table',1),
(28,'2026_11_11_000002_add_index_to_yeu_cau_nghis_table',1),
(29,'2026_11_12_000001_add_photo_and_antifraud_columns_to_cham_congs_table',1),
(30,'2026_11_12_000001_create_thong_baos_table',1),
(31,'2026_11_12_000002_enhance_bang_luongs_table',1),
(32,'2026_11_18_000001_add_unique_index_to_cham_congs_table',1),
(33,'2026_11_19_000001_add_tuy_chon_thong_bao',1),
(34,'2026_11_23_000001_add_dong_ca_to_ca_trongs_table',1),
(35,'2026_11_26_000001_create_giai_trinh_cham_congs_table',1),
(36,'2026_12_01_000001_add_gian_lan_to_cham_congs_table',1),
(37,'2026_12_01_000002_add_foreign_keys_to_business_tables',1),
(38,'2026_12_04_000001_add_version_to_ca_trongs_table',1);

SET FOREIGN_KEY_CHECKS = 1;
SET UNIQUE_CHECKS = 1;
