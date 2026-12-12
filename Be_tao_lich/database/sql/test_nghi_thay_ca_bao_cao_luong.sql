-- =====================================================================
-- DỮ LIỆU TEST: BÁO CÁO + TÍNH LƯƠNG
-- DB: smart_scheduling (MariaDB 10.4+ / MySQL 8)
--
-- Kỳ lương/báo cáo cố định 31/08/2026 - 06/09/2026 (có ngày lễ Quốc khánh 02/09 đã cấu hình
-- trong GENERAL_SETTINGS): ca, chấm công đủ kiểu (đúng giờ, trễ, về sớm, vắng, thiếu giờ ra),
-- thưởng ca trực mở.
--
-- Đơn xin nghỉ, người thay, đổi ca và các chức năng nhân viên nằm ở file riêng:
--   database/sql/test_nhan_vien_toan_bo.sql
--
-- Dấu hiệu nhận biết để dọn:
--   nhu_cau_cas.ghi_chu = 'TEST_PAY'     ca_trongs.mo_ta LIKE 'TEST_PAY%'
--   dang_ky_ca_trongs.ghi_chu = 'TEST_PAY'   lich_lam_viecs.phien_ban = 998
--
-- Cách chạy: mysql -u <user> -p smart_scheduling < database/sql/test_nghi_thay_ca_bao_cao_luong.sql
-- =====================================================================

SET NAMES utf8mb4;
START TRANSACTION;


-- ---------------------------------------------------------------------
-- 0. DỌN DỮ LIỆU TEST CŨ
-- ---------------------------------------------------------------------
DELETE FROM dang_ky_ca_trongs WHERE ghi_chu = 'TEST_PAY';
DELETE FROM ca_trongs WHERE mo_ta LIKE 'TEST_PAY%';

DELETE cc FROM cham_congs cc
JOIN phan_cong_cas pc ON pc.phan_cong_ca_id = cc.phan_cong_ca_id
JOIN nhu_cau_cas nc ON nc.nhu_cau_ca_id = pc.nhu_cau_ca_id
WHERE nc.ghi_chu = 'TEST_PAY';

DELETE pc FROM phan_cong_cas pc
JOIN nhu_cau_cas nc ON nc.nhu_cau_ca_id = pc.nhu_cau_ca_id
WHERE nc.ghi_chu = 'TEST_PAY';
DELETE FROM nhu_cau_cas WHERE ghi_chu = 'TEST_PAY';

DELETE FROM bang_luongs WHERE ky_luong = '2026-08-31_2026-09-06';
DELETE FROM lich_lam_viecs WHERE phien_ban = 998;

-- =====================================================================
-- PHẦN B: BÁO CÁO + TÍNH LƯƠNG  (kỳ 31/08/2026 - 06/09/2026)
-- =====================================================================

-- B1. Lịch tuần (đã CONFIRMED) cho kỳ này
INSERT INTO lich_lam_viecs (tu_ngay, den_ngay, phien_ban, trang_thai, tao_boi, created_at, updated_at)
SELECT '2026-08-31', '2026-09-06', 998, 'CONFIRMED', 1, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM lich_lam_viecs WHERE tu_ngay = '2026-08-31');
SET @lich_b = (SELECT lich_id FROM lich_lam_viecs WHERE tu_ngay = '2026-08-31' LIMIT 1);

-- B2. Phân công: 6 nhân viên x 7 ngày, ca xoay vòng, nghỉ 1 ngày/tuần theo công thức
DROP TEMPORARY TABLE IF EXISTS pay_assign;
CREATE TEMPORARY TABLE pay_assign AS
SELECT nv.nhan_vien_id AS nv, nv.role_tag_id AS role_id, d.d AS d,
       DATE_ADD('2026-08-31', INTERVAL d.d DAY) AS ngay,
       MOD(nv.nhan_vien_id + d.d, 3) + 1 AS ca
FROM nhan_viens nv
CROSS JOIN (SELECT 0 AS d UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3
            UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6) d
WHERE nv.nhan_vien_id IN (2, 3, 4, 6, 8, 16)
  AND nv.trang_thai = 'ACTIVE'
  AND MOD(nv.nhan_vien_id + d.d, 7) <> 6;

INSERT INTO nhu_cau_cas (ca_mau_id, ngay_lam, so_luong_can, role_tag_id, ghi_chu, created_at, updated_at)
SELECT ca, ngay, COUNT(*), role_id, 'TEST_PAY', NOW(), NOW()
FROM pay_assign GROUP BY ca, ngay, role_id;

INSERT INTO phan_cong_cas (lich_id, nhu_cau_ca_id, nhan_vien_id, ca_mau_id, ngay_lam, trang_thai, xac_nhan, created_at, updated_at)
SELECT @lich_b, nc.nhu_cau_ca_id, pa.nv, pa.ca, pa.ngay, 'CONFIRMED', 1, NOW(), NOW()
FROM pay_assign pa
JOIN nhu_cau_cas nc ON nc.ghi_chu = 'TEST_PAY' AND nc.ca_mau_id = pa.ca
                   AND nc.ngay_lam = pa.ngay AND nc.role_tag_id = pa.role_id;

-- B3. Chấm công theo kiểu (id mod 9):
--     0-5 đúng giờ | 6 đi trễ 20 phút | 7 về sớm 30 phút | 8 vắng (không có bản ghi chấm công)
INSERT INTO cham_congs (phan_cong_ca_id, gio_vao, gio_ra, vi_tri_vao, vi_tri_ra, trang_thai, created_at, updated_at)
SELECT pc.phan_cong_ca_id,
       CASE MOD(pc.phan_cong_ca_id, 9)
            WHEN 6 THEN TIMESTAMP(pc.ngay_lam, cm.gio_bat_dau) + INTERVAL 20 MINUTE
            ELSE        TIMESTAMP(pc.ngay_lam, cm.gio_bat_dau) + INTERVAL MOD(pc.phan_cong_ca_id, 4) MINUTE
       END,
       CASE MOD(pc.phan_cong_ca_id, 9)
            WHEN 7 THEN TIMESTAMP(pc.ngay_lam, cm.gio_ket_thuc) - INTERVAL 30 MINUTE
            ELSE        TIMESTAMP(pc.ngay_lam, cm.gio_ket_thuc) - INTERVAL MOD(pc.phan_cong_ca_id, 3) MINUTE
       END,
       'Cửa hàng', 'Cửa hàng', 'COMPLETED', NOW(), NOW()
FROM phan_cong_cas pc
JOIN nhu_cau_cas nc ON nc.nhu_cau_ca_id = pc.nhu_cau_ca_id AND nc.ghi_chu = 'TEST_PAY'
JOIN ca_maus cm ON cm.ca_mau_id = pc.ca_mau_id
WHERE MOD(pc.phan_cong_ca_id, 9) <> 8;

-- B4. Cố ý để 1 ca THIẾU GIỜ RA (Missing-Checkout) -> hệ thống phải chặn "Chốt kỳ lương"
SET @pc_missing = (SELECT MAX(cc.phan_cong_ca_id)
                   FROM cham_congs cc
                   JOIN phan_cong_cas pc ON pc.phan_cong_ca_id = cc.phan_cong_ca_id
                   JOIN nhu_cau_cas nc ON nc.nhu_cau_ca_id = pc.nhu_cau_ca_id AND nc.ghi_chu = 'TEST_PAY');
UPDATE cham_congs SET gio_ra = NULL, trang_thai = 'In-Progress' WHERE phan_cong_ca_id = @pc_missing;

-- B5. Thưởng ca trực mở (cộng vào lương): NV 2 nhận 30.000đ, NV 3 nhận 50.000đ
INSERT INTO ca_trongs (lich_id, ca_mau_id, ngay_lam, role_tag_id, so_luong_can, so_luong_da_nhan,
                       tien_thuong, nguon_goc, mo_ta, trang_thai, nguoi_mo_id, created_at, updated_at)
VALUES (@lich_b, 1, '2026-09-03', 2, 1, 1, 30000, 'MANUAL', 'TEST_PAY Ca trực mở có thưởng 30k', 'FILLED', 1, NOW(), NOW());
SET @ct1 = LAST_INSERT_ID();
INSERT INTO ca_trongs (lich_id, ca_mau_id, ngay_lam, role_tag_id, so_luong_can, so_luong_da_nhan,
                       tien_thuong, nguon_goc, mo_ta, trang_thai, nguoi_mo_id, created_at, updated_at)
VALUES (@lich_b, 3, '2026-09-04', 3, 1, 1, 50000, 'MANUAL', 'TEST_PAY Ca trực mở có thưởng 50k', 'FILLED', 1, NOW(), NOW());
SET @ct2 = LAST_INSERT_ID();

INSERT INTO dang_ky_ca_trongs (ca_trong_id, nhan_vien_id, thoi_gian_dang_ky, trang_thai, ghi_chu, created_at, updated_at)
VALUES (@ct1, 2, '2026-09-01 08:00:00', 'APPROVED', 'TEST_PAY', NOW(), NOW()),
       (@ct2, 3, '2026-09-01 08:05:00', 'APPROVED', 'TEST_PAY', NOW(), NOW());

COMMIT;

-- =====================================================================
-- KIỂM TRA NHANH
-- =====================================================================
-- Kỳ lương: giờ thực tế theo nhân viên (đối chiếu với màn Tính lương)
SELECT nv.nhan_vien_id, nv.ho_ten, nv.muc_luong_gio,
       ROUND(SUM(TIMESTAMPDIFF(MINUTE, cc.gio_vao, cc.gio_ra)) / 60, 2) AS gio_thuc_te,
       ROUND(SUM(TIMESTAMPDIFF(MINUTE, cc.gio_vao, cc.gio_ra)) / 60 * nv.muc_luong_gio) AS luong_co_ban_du_kien,
       SUM(cc.gio_ra IS NULL AND cc.gio_vao IS NOT NULL) AS ca_thieu_gio_ra
FROM phan_cong_cas pc
JOIN nhu_cau_cas nc ON nc.nhu_cau_ca_id = pc.nhu_cau_ca_id AND nc.ghi_chu = 'TEST_PAY'
JOIN nhan_viens nv ON nv.nhan_vien_id = pc.nhan_vien_id
LEFT JOIN cham_congs cc ON cc.phan_cong_ca_id = pc.phan_cong_ca_id
GROUP BY nv.nhan_vien_id, nv.ho_ten, nv.muc_luong_gio;

-- =====================================================================
-- HƯỚNG DẪN TEST
-- =====================================================================
-- Báo cáo:   /manager/reports với kỳ tuỳ chọn 31/08/2026 - 06/09/2026
--   * Có ca đúng giờ, đi trễ (20 phút), về sớm (30 phút), vắng, và 1 ca thiếu giờ ra
-- Lương:     GET /api/manager/payroll?from=2026-08-31&to=2026-09-06
--   * Có tiền lễ 02/09 (x1.5) và thưởng ca trực mở (30k cho NV 2, 50k cho NV 3)
--   * Bấm CHỐT KỲ -> bị chặn vì còn 1 ca Missing-Checkout. Sửa bằng lệnh dưới đây rồi chốt lại:
--       UPDATE cham_congs cc
--       JOIN phan_cong_cas pc ON pc.phan_cong_ca_id = cc.phan_cong_ca_id
--       JOIN ca_maus cm ON cm.ca_mau_id = pc.ca_mau_id
--       SET cc.gio_ra = TIMESTAMP(pc.ngay_lam, cm.gio_ket_thuc), cc.trang_thai = 'COMPLETED'
--       WHERE cc.gio_ra IS NULL AND cc.gio_vao IS NOT NULL
--         AND pc.ngay_lam BETWEEN '2026-08-31' AND '2026-09-06';
--   * Sau khi chốt, bảng bang_luongs có ky_luong = '2026-08-31_2026-09-06' (dọn lại ở mục dưới)

-- =====================================================================
-- DỌN DỮ LIỆU TEST (bỏ comment rồi chạy)
-- =====================================================================
-- DELETE FROM dang_ky_ca_trongs WHERE ghi_chu = 'TEST_PAY';
-- DELETE FROM ca_trongs WHERE mo_ta LIKE 'TEST_PAY%';
-- DELETE cc FROM cham_congs cc JOIN phan_cong_cas pc ON pc.phan_cong_ca_id = cc.phan_cong_ca_id JOIN nhu_cau_cas nc ON nc.nhu_cau_ca_id = pc.nhu_cau_ca_id WHERE nc.ghi_chu = 'TEST_PAY';
-- DELETE pc FROM phan_cong_cas pc JOIN nhu_cau_cas nc ON nc.nhu_cau_ca_id = pc.nhu_cau_ca_id WHERE nc.ghi_chu = 'TEST_PAY';
-- DELETE FROM nhu_cau_cas WHERE ghi_chu = 'TEST_PAY';
-- DELETE FROM bang_luongs WHERE ky_luong = '2026-08-31_2026-09-06';
-- DELETE FROM lich_lam_viecs WHERE phien_ban = 998;
