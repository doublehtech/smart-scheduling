-- =====================================================================
-- DỮ LIỆU TEST TOÀN BỘ CHỨC NĂNG NHÂN VIÊN + ĐƠN XIN NGHỈ / ĐỔI CA PHÍA QUẢN LÝ
-- DB: smart_scheduling (MariaDB 10.4+ / MySQL 8)
--
-- Bao phủ:
--   1. Lịch làm việc cá nhân      (ca thuộc lịch CONFIRMED tuần thứ 3)
--   2. Đăng ký rảnh/bận            (DRAFT / SUBMITTED / chưa đăng ký)
--   3. Chấm công                   (hôm nay + 3 ngày lịch sử: đúng giờ, trễ, về sớm, vắng)
--   4. Ca trống (open shift)       (OPEN, quá hạn, FILLED, CANCELLED, đăng ký PENDING/APPROVED/REJECTED)
--   5. Xin nghỉ + người thay       (9 đơn đủ trạng thái, cả nhân viên lẫn quản lý)
--   6. Đổi ca                      (7 yêu cầu: chờ đồng nghiệp, chờ quản lý, duyệt, từ chối, từ chối bởi
--                                   đồng nghiệp, huỷ; có cả đổi 2 chiều và nhờ nhận ca)
--   7. Thông báo                   (đã đọc / chưa đọc cho nhân viên và quản lý)
--
-- QUAN TRỌNG: các tính năng nhân viên chỉ thấy ca thuộc lịch có trạng thái CONFIRMED/PUBLISHED.
-- Script đặt lịch tuần thứ 3 (thứ Hai kế tiếp + 14 ngày) thành CONFIRMED.
-- Dùng tuần 1-2 cho OR-Tools (file test_2_tuan_toi.sql), tuần 3 cho file này.
--
-- Dấu hiệu nhận biết để dọn:
--   nhu_cau_cas.ghi_chu = 'TEST_NV'         ca_trongs.mo_ta LIKE 'TEST_NV%'
--   dang_ky_ca_trongs.ghi_chu = 'TEST_NV'   yeu_cau_nghis / yeu_cau_doi_cas.ly_do LIKE '[NV-TEST]%'
--   thong_baos.tieu_de LIKE '[NV-TEST]%'    tuan_dang_kis.created_at = '2001-01-03 00:00:00'
--   lich_lam_viecs.phien_ban = 997 (chỉ lịch do script tạo cho hôm nay)
--
-- Nhân viên dùng để đăng nhập thử (vai trò / email theo dữ liệu hiện có):
--   NV 2  Trần Minh Anh   (Pha chế)   nhanvien1@example.com   <- tài khoản test chính
--   NV 8  Đỗ Khánh Vy     (Pha chế)   nhanvien7@example.com   <- nhận đề xuất thay ca
--   NV 14 Lý Phương Nhi   (Pha chế)   nhanvien13@example.com  <- đã đồng ý thay ca
--   NV 11 Huỳnh Nhật Long (Thu ngân)  nhanvien10@example.com  <- nhận đề xuất đổi ca
--   NV 15 Mai Anh Tuấn    (Thu ngân)  nhanvien14@example.com  <- đổi ca 2 chiều chờ quản lý
--
-- Cách chạy: mysql -u <user> -p smart_scheduling < database/sql/test_nhan_vien_toan_bo.sql
-- =====================================================================

SET NAMES utf8mb4;
START TRANSACTION;

SET @mon1 = DATE_ADD(CURDATE(), INTERVAL (7 - WEEKDAY(CURDATE())) DAY);
SET @mon3 = DATE_ADD(@mon1, INTERVAL 14 DAY);          -- tuần dành cho file này
SET @now_s = DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s');

-- ---------------------------------------------------------------------
-- 0. DỌN DỮ LIỆU TEST CŨ
-- ---------------------------------------------------------------------
DELETE FROM dang_ky_ca_trongs WHERE ghi_chu = 'TEST_NV';
DELETE FROM ca_trongs WHERE mo_ta LIKE 'TEST_NV%';
DELETE FROM thong_baos WHERE tieu_de LIKE '[NV-TEST]%';
DELETE FROM yeu_cau_doi_cas WHERE ly_do LIKE '[NV-TEST]%';
DELETE FROM yeu_cau_nghis WHERE ly_do LIKE '[NV-TEST]%';

DELETE cc FROM cham_congs cc
JOIN phan_cong_cas pc ON pc.phan_cong_ca_id = cc.phan_cong_ca_id
JOIN nhu_cau_cas nc ON nc.nhu_cau_ca_id = pc.nhu_cau_ca_id
WHERE nc.ghi_chu = 'TEST_NV';

DELETE pc FROM phan_cong_cas pc
JOIN nhu_cau_cas nc ON nc.nhu_cau_ca_id = pc.nhu_cau_ca_id
WHERE nc.ghi_chu = 'TEST_NV';
DELETE FROM nhu_cau_cas WHERE ghi_chu = 'TEST_NV';

DELETE dk FROM dang_ky_ca_kha_dungs dk
JOIN tuan_dang_kis t ON t.tuan_dang_ky_id = dk.tuan_dang_ky_id
WHERE t.created_at = '2001-01-03 00:00:00';
DELETE FROM tuan_dang_kis WHERE created_at = '2001-01-03 00:00:00';
DELETE FROM lich_lam_viecs WHERE phien_ban = 997;

-- ---------------------------------------------------------------------
-- 1. LỊCH TUẦN 3 -> CONFIRMED (tạo nếu chưa có)
-- ---------------------------------------------------------------------
INSERT INTO lich_lam_viecs (tu_ngay, den_ngay, phien_ban, trang_thai, tao_boi, created_at, updated_at)
SELECT @mon3, DATE_ADD(@mon3, INTERVAL 6 DAY), 1, 'CONFIRMED', 1, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM lich_lam_viecs WHERE tu_ngay = @mon3);
UPDATE lich_lam_viecs SET trang_thai = 'CONFIRMED', updated_at = NOW() WHERE tu_ngay = @mon3;
SET @lich_w3 = (SELECT lich_id FROM lich_lam_viecs WHERE tu_ngay = @mon3 LIMIT 1);

-- Lịch (CONFIRMED) bao phủ hôm nay: dùng lịch có sẵn, không có thì tạo lịch tuần hiện tại
INSERT INTO lich_lam_viecs (tu_ngay, den_ngay, phien_ban, trang_thai, tao_boi, created_at, updated_at)
SELECT DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY),
       DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 6 DAY),
       997, 'CONFIRMED', 1, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM lich_lam_viecs
                  WHERE CURDATE() BETWEEN tu_ngay AND den_ngay AND trang_thai IN ('CONFIRMED', 'PUBLISHED'));
SET @lich_today = (SELECT lich_id FROM lich_lam_viecs
                   WHERE CURDATE() BETWEEN tu_ngay AND den_ngay AND trang_thai IN ('CONFIRMED', 'PUBLISHED')
                   ORDER BY lich_id LIMIT 1);

-- ---------------------------------------------------------------------
-- 2. CÁC CA TUẦN 3 (k = mã ca dùng ở các phần dưới; d: 0=T2 ... 6=CN)
--    Xin nghỉ  : k1-k9    Đổi ca : k10-k17    Lịch cá nhân của NV 2 : k18-k20
-- ---------------------------------------------------------------------
DROP TEMPORARY TABLE IF EXISTS nv_shifts;
CREATE TEMPORARY TABLE nv_shifts (
    k INT, nv INT, d INT, ca INT, role_id INT, final_nv INT NULL, pc_id BIGINT NULL, ngay DATE NULL
);
INSERT INTO nv_shifts (k, nv, d, ca, role_id, final_nv) VALUES
 ( 1,  2, 0, 1, 2, NULL),   -- xin nghỉ: PENDING chưa có người thay
 ( 2,  6, 1, 2, 2, NULL),   -- xin nghỉ: đã đề xuất NV 8, chờ NV 8 xác nhận
 ( 3, 12, 2, 1, 2, NULL),   -- xin nghỉ: NV 14 đã đồng ý, chờ quản lý duyệt
 ( 4,  4, 3, 3, 2, 10),     -- xin nghỉ: APPROVED, ca đã chuyển sang NV 10
 ( 5,  3, 4, 2, 3, NULL),   -- xin nghỉ: APPROVED, mở ca trực thưởng
 ( 6,  5, 5, 1, 3, NULL),   -- xin nghỉ: REJECTED
 ( 7,  7, 6, 3, 3, NULL),   -- xin nghỉ: CANCELLED
 ( 8, 16, 1, 1, 4, NULL),   -- xin nghỉ: người thay từ chối
 ( 9, 18, 0, 1, 4, NULL),   -- xin nghỉ: đơn gấp
 (10,  9, 1, 1, 3, NULL),   -- đổi ca: nhờ NV 11 nhận, CHỜ ĐỒNG NGHIỆP
 (11, 13, 2, 2, 3, NULL),   -- đổi ca 2 chiều NV 13 <-> NV 15, CHỜ QUẢN LÝ
 (12, 15, 3, 2, 3, NULL),   --   (ca của NV 15)
 (13, 17, 4, 1, 4, NULL),   -- đổi ca: nhờ NV 19 nhận, CHỜ QUẢN LÝ
 (14, 20, 5, 2, 4, 26),     -- đổi ca: ĐÃ DUYỆT, ca đã chuyển sang NV 26
 (15, 25, 6, 1, 4, NULL),   -- đổi ca: QUẢN LÝ TỪ CHỐI
 (16, 14, 4, 3, 2, NULL),   -- đổi ca: ĐỒNG NGHIỆP TỪ CHỐI
 (17,  2, 5, 2, 2, NULL),   -- đổi ca: ĐÃ HUỶ
 (18,  2, 2, 2, 2, NULL),   -- lịch cá nhân NV 2
 (19,  2, 3, 1, 2, NULL),
 (20,  2, 6, 3, 2, NULL);
UPDATE nv_shifts SET ngay = DATE_ADD(@mon3, INTERVAL d DAY);

DELETE s FROM nv_shifts s
LEFT JOIN nhan_viens nv ON nv.nhan_vien_id = s.nv AND nv.trang_thai = 'ACTIVE'
WHERE nv.nhan_vien_id IS NULL;

INSERT INTO nhu_cau_cas (ca_mau_id, ngay_lam, so_luong_can, role_tag_id, ghi_chu, created_at, updated_at)
SELECT ca, ngay, COUNT(*), role_id, 'TEST_NV', NOW(), NOW() FROM nv_shifts GROUP BY ca, ngay, role_id;

INSERT INTO phan_cong_cas (lich_id, nhu_cau_ca_id, nhan_vien_id, ca_mau_id, ngay_lam, trang_thai, xac_nhan, created_at, updated_at)
SELECT @lich_w3, nc.nhu_cau_ca_id, s.nv, s.ca, s.ngay, 'CONFIRMED', 1, NOW(), NOW()
FROM nv_shifts s
JOIN nhu_cau_cas nc ON nc.ghi_chu = 'TEST_NV' AND nc.ca_mau_id = s.ca AND nc.ngay_lam = s.ngay AND nc.role_tag_id = s.role_id;

UPDATE nv_shifts s
JOIN phan_cong_cas pc ON pc.nhan_vien_id = s.nv AND pc.ngay_lam = s.ngay AND pc.ca_mau_id = s.ca
JOIN nhu_cau_cas nc ON nc.nhu_cau_ca_id = pc.nhu_cau_ca_id AND nc.ghi_chu = 'TEST_NV'
SET s.pc_id = pc.phan_cong_ca_id;

-- Các ca đã được chuyển cho người khác (đổi ca / thay ca đã duyệt)
UPDATE phan_cong_cas pc JOIN nv_shifts s ON s.pc_id = pc.phan_cong_ca_id AND s.final_nv IS NOT NULL
SET pc.nhan_vien_id = s.final_nv;

-- ---------------------------------------------------------------------
-- 3. ĐĂNG KÝ RẢNH/BẬN TUẦN 3
--    Tất cả STAFF SUBMITTED rảnh cả tuần, trừ: NV 2 = DRAFT (mới điền một phần), NV 4 = chưa đăng ký
-- ---------------------------------------------------------------------
INSERT INTO tuan_dang_kis (nhan_vien_id, tu_ngay, den_ngay, trang_thai, thoi_gian_gui, created_at, updated_at)
SELECT nv.nhan_vien_id, @mon3, DATE_ADD(@mon3, INTERVAL 6 DAY),
       IF(nv.nhan_vien_id = 2, 'DRAFT', 'SUBMITTED'),
       IF(nv.nhan_vien_id = 2, NULL, NOW()),
       '2001-01-03 00:00:00', NOW()
FROM nhan_viens nv
JOIN tai_khoans tk ON tk.tai_khoan_id = nv.tai_khoan_id
WHERE nv.trang_thai = 'ACTIVE' AND tk.vai_tro = 'STAFF' AND nv.nhan_vien_id <> 4
  AND NOT EXISTS (SELECT 1 FROM tuan_dang_kis x WHERE x.nhan_vien_id = nv.nhan_vien_id AND x.tu_ngay = @mon3);

INSERT INTO dang_ky_ca_kha_dungs (tuan_dang_ky_id, ca_mau_id, thu_trong_tuan, trang_thai, created_at, updated_at)
SELECT t.tuan_dang_ky_id, cm.ca_mau_id, d.thu,
       IF(t.nhan_vien_id = 2 AND d.thu = 3 AND cm.ca_mau_id = 3, 'UNAVAILABLE', 'AVAILABLE'),
       NOW(), NOW()
FROM tuan_dang_kis t
CROSS JOIN (SELECT 1 AS thu UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
            UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7) d
CROSS JOIN ca_maus cm
WHERE t.created_at = '2001-01-03 00:00:00' AND cm.trang_thai = 'ACTIVE'
  AND (t.nhan_vien_id <> 2 OR d.thu <= 3);          -- NV 2 (DRAFT) chỉ mới điền T2-T4

-- ---------------------------------------------------------------------
-- 4. CHẤM CÔNG: HÔM NAY + LỊCH SỬ (cho nhân viên 2, 4, 6)
--    off = số ngày so với hôm nay; kind: DONE | INPROG | TODO | LATE | EARLY | ABSENT
--    (kết quả "Vắng/Chưa chấm công" của ca hôm nay còn phụ thuộc giờ bạn chạy)
-- ---------------------------------------------------------------------
DROP TEMPORARY TABLE IF EXISTS att_shifts;
CREATE TEMPORARY TABLE att_shifts (nv INT, off INT, ca INT, role_id INT, kind VARCHAR(10), ngay DATE NULL);
INSERT INTO att_shifts (nv, off, ca, role_id, kind) VALUES
 (2,  0, 1, 2, 'DONE'),      -- hôm nay: đã vào + ra
 (4,  0, 2, 2, 'INPROG'),    -- hôm nay: đã vào, chưa ra
 (6,  0, 3, 2, 'TODO'),      -- hôm nay: chưa chấm công
 (2, -1, 1, 2, 'LATE'),      -- hôm qua: đi trễ 20 phút
 (2, -2, 3, 2, 'EARLY'),     -- 2 ngày trước: về sớm 30 phút
 (2, -3, 2, 2, 'ABSENT');    -- 3 ngày trước: vắng
UPDATE att_shifts SET ngay = DATE_ADD(CURDATE(), INTERVAL off DAY);

DELETE s FROM att_shifts s
LEFT JOIN nhan_viens nv ON nv.nhan_vien_id = s.nv AND nv.trang_thai = 'ACTIVE'
WHERE nv.nhan_vien_id IS NULL;

INSERT INTO nhu_cau_cas (ca_mau_id, ngay_lam, so_luong_can, role_tag_id, ghi_chu, created_at, updated_at)
SELECT ca, ngay, COUNT(*), role_id, 'TEST_NV', NOW(), NOW() FROM att_shifts GROUP BY ca, ngay, role_id;

INSERT INTO phan_cong_cas (lich_id, nhu_cau_ca_id, nhan_vien_id, ca_mau_id, ngay_lam, trang_thai, xac_nhan, created_at, updated_at)
SELECT COALESCE((SELECT l.lich_id FROM lich_lam_viecs l
                 WHERE s.ngay BETWEEN l.tu_ngay AND l.den_ngay AND l.trang_thai IN ('CONFIRMED', 'PUBLISHED')
                 ORDER BY l.lich_id LIMIT 1), @lich_today),
       nc.nhu_cau_ca_id, s.nv, s.ca, s.ngay, 'CONFIRMED', 1, NOW(), NOW()
FROM att_shifts s
JOIN nhu_cau_cas nc ON nc.ghi_chu = 'TEST_NV' AND nc.ca_mau_id = s.ca AND nc.ngay_lam = s.ngay AND nc.role_tag_id = s.role_id;

INSERT INTO cham_congs (phan_cong_ca_id, gio_vao, gio_ra, vi_tri_vao, vi_tri_ra, trang_thai, created_at, updated_at)
SELECT pc.phan_cong_ca_id,
       CASE s.kind
            WHEN 'LATE'   THEN TIMESTAMP(pc.ngay_lam, cm.gio_bat_dau) + INTERVAL 20 MINUTE
            WHEN 'INPROG' THEN LEAST(TIMESTAMP(pc.ngay_lam, cm.gio_bat_dau) + INTERVAL 3 MINUTE, NOW() - INTERVAL 1 MINUTE)
            WHEN 'DONE'   THEN LEAST(TIMESTAMP(pc.ngay_lam, cm.gio_bat_dau) + INTERVAL 2 MINUTE, NOW() - INTERVAL 2 MINUTE)
            ELSE               TIMESTAMP(pc.ngay_lam, cm.gio_bat_dau) + INTERVAL 1 MINUTE
       END,
       CASE s.kind
            WHEN 'INPROG' THEN NULL
            WHEN 'DONE'   THEN LEAST(TIMESTAMP(pc.ngay_lam, cm.gio_ket_thuc) - INTERVAL 1 MINUTE, NOW() - INTERVAL 1 MINUTE)
            WHEN 'EARLY'  THEN TIMESTAMP(pc.ngay_lam, cm.gio_ket_thuc) - INTERVAL 30 MINUTE
            ELSE               TIMESTAMP(pc.ngay_lam, cm.gio_ket_thuc) - INTERVAL 1 MINUTE
       END,
       'Cửa hàng', IF(s.kind = 'INPROG', NULL, 'Cửa hàng'),
       IF(s.kind = 'INPROG', 'In-Progress', 'COMPLETED'), NOW(), NOW()
FROM att_shifts s
JOIN phan_cong_cas pc ON pc.nhan_vien_id = s.nv AND pc.ngay_lam = s.ngay AND pc.ca_mau_id = s.ca
JOIN nhu_cau_cas nc ON nc.nhu_cau_ca_id = pc.nhu_cau_ca_id AND nc.ghi_chu = 'TEST_NV'
JOIN ca_maus cm ON cm.ca_mau_id = pc.ca_mau_id
WHERE s.kind NOT IN ('TODO', 'ABSENT');

-- ---------------------------------------------------------------------
-- 5. CA TRỐNG (open shift) tuần 3 + đăng ký nhận ca
-- ---------------------------------------------------------------------
-- O1..O3, O4 (quá hạn), O5 (đã đủ người), O6 (đã huỷ), O7 (có người đang chờ duyệt)
INSERT INTO ca_trongs (lich_id, ca_mau_id, ngay_lam, role_tag_id, so_luong_can, so_luong_da_nhan, tien_thuong, nguon_goc,
                       han_dang_ky, mo_ta, trang_thai, nguoi_mo_id, created_at, updated_at) VALUES
 (@lich_w3, 2, DATE_ADD(@mon3, INTERVAL 4 DAY), 2, 1, 0, 40000, 'MANUAL', DATE_ADD(NOW(), INTERVAL 10 DAY), 'TEST_NV O1 Pha chế, thưởng 40k, còn hạn',        'OPEN',      1, NOW(), NOW()),
 (@lich_w3, 3, DATE_ADD(@mon3, INTERVAL 5 DAY), 3, 1, 0,     0, 'MANUAL', NULL,                           'TEST_NV O2 Thu ngân, không thưởng, không hạn',   'OPEN',      1, NOW(), NOW()),
 (@lich_w3, 2, DATE_ADD(@mon3, INTERVAL 2 DAY), 4, 2, 0, 30000, 'MANUAL', DATE_ADD(NOW(), INTERVAL 10 DAY), 'TEST_NV O3 Phục vụ cần 2 người, thưởng 30k',     'OPEN',      1, NOW(), NOW()),
 (@lich_w3, 3, DATE_ADD(@mon3, INTERVAL 1 DAY), 2, 1, 0, 20000, 'MANUAL', DATE_SUB(NOW(), INTERVAL 1 DAY),  'TEST_NV O4 Đã quá hạn đăng ký',                  'OPEN',      1, NOW(), NOW()),
 (@lich_w3, 1, DATE_ADD(@mon3, INTERVAL 6 DAY), 2, 1, 1, 35000, 'MANUAL', DATE_ADD(NOW(), INTERVAL 10 DAY), 'TEST_NV O5 Đã đủ người',                         'FILLED',    1, NOW(), NOW()),
 (@lich_w3, 1, DATE_ADD(@mon3, INTERVAL 3 DAY), 4, 1, 0,     0, 'MANUAL', NULL,                           'TEST_NV O6 Quản lý đã huỷ',                      'CANCELLED', 1, NOW(), NOW()),
 (@lich_w3, 3, DATE_ADD(@mon3, INTERVAL 4 DAY), 2, 1, 0, 25000, 'MANUAL', DATE_ADD(NOW(), INTERVAL 10 DAY), 'TEST_NV O7 Pha chế, đang có 2 người chờ duyệt', 'OPEN',      1, NOW(), NOW());

SET @o1 = (SELECT ca_trong_id FROM ca_trongs WHERE mo_ta LIKE 'TEST_NV O1%' LIMIT 1);
SET @o3 = (SELECT ca_trong_id FROM ca_trongs WHERE mo_ta LIKE 'TEST_NV O3%' LIMIT 1);
SET @o5 = (SELECT ca_trong_id FROM ca_trongs WHERE mo_ta LIKE 'TEST_NV O5%' LIMIT 1);
SET @o7 = (SELECT ca_trong_id FROM ca_trongs WHERE mo_ta LIKE 'TEST_NV O7%' LIMIT 1);

INSERT INTO dang_ky_ca_trongs (ca_trong_id, nhan_vien_id, thoi_gian_dang_ky, trang_thai, ghi_chu, ly_do_tu_choi, created_at, updated_at) VALUES
 (@o7,  2, NOW(), 'PENDING',  'TEST_NV', NULL, NOW(), NOW()),                  -- NV 2 đang chờ duyệt
 (@o7,  6, NOW(), 'PENDING',  'TEST_NV', NULL, NOW(), NOW()),                  -- NV 6 đang chờ duyệt
 (@o7, 12, DATE_SUB(NOW(), INTERVAL 1 HOUR), 'REJECTED', 'TEST_NV', 'Đã đủ người, cảm ơn bạn', NOW(), NOW()),
 (@o5, 10, DATE_SUB(NOW(), INTERVAL 2 DAY), 'APPROVED', 'TEST_NV', NULL, NOW(), NOW()),
 (@o3, 16, NOW(), 'PENDING',  'TEST_NV', NULL, NOW(), NOW());

-- ---------------------------------------------------------------------
-- 6. ĐƠN XIN NGHỈ + NGƯỜI THAY (ly_do = lý do + "\n---\n" + JSON, xem XinNghiService::packLyDo)
-- ---------------------------------------------------------------------
-- L1 PENDING, chưa có người thay
INSERT INTO yeu_cau_nghis (nhan_vien_id, tu_ngay, den_ngay, ly_do, trang_thai, created_at, updated_at)
SELECT s.nv, s.ngay, s.ngay,
  CONCAT('[NV-TEST] Bị ốm cần nghỉ ngơi', CHAR(10), '---', CHAR(10),
    '{"shift_id":', s.pc_id, ',"note":"Chưa tìm được người thay","leave_type":"sick","is_urgent":false,',
    '"manager_note":"","reject_reason":"","replacement_id":null,"replacement_name":null,"replacement_role":null,',
    '"replacement_assigned_at":null,"replacement_requested_at":null,"replacement_status":null,',
    '"replacement_rejected_at":null,"replacement_reject_reason":null,"declined_ids":[],"open_shift_created":false}'),
  'PENDING', NOW(), NOW()
FROM nv_shifts s WHERE s.k = 1;

-- L2 PENDING, đã đề xuất NV 8 (Đỗ Khánh Vy), chờ NV 8 xác nhận
INSERT INTO yeu_cau_nghis (nhan_vien_id, tu_ngay, den_ngay, ly_do, trang_thai, created_at, updated_at)
SELECT s.nv, s.ngay, s.ngay,
  CONCAT('[NV-TEST] Việc gia đình đột xuất', CHAR(10), '---', CHAR(10),
    '{"shift_id":', s.pc_id, ',"note":"","leave_type":"personal","is_urgent":false,',
    '"manager_note":"","reject_reason":"","replacement_id":8,"replacement_name":"Đỗ Khánh Vy","replacement_role":"Pha chế",',
    '"replacement_assigned_at":null,"replacement_requested_at":"', @now_s, '","replacement_status":"pending",',
    '"replacement_rejected_at":null,"replacement_reject_reason":null,"declined_ids":[],"open_shift_created":false}'),
  'PENDING', NOW(), NOW()
FROM nv_shifts s WHERE s.k = 2;

-- L3 PENDING, NV 14 (Lý Phương Nhi) đã đồng ý -> quản lý duyệt sẽ chuyển ca
INSERT INTO yeu_cau_nghis (nhan_vien_id, tu_ngay, den_ngay, ly_do, trang_thai, created_at, updated_at)
SELECT s.nv, s.ngay, s.ngay,
  CONCAT('[NV-TEST] Khám bệnh định kỳ', CHAR(10), '---', CHAR(10),
    '{"shift_id":', s.pc_id, ',"note":"Đã nhờ bạn Nhi","leave_type":"sick","is_urgent":false,',
    '"manager_note":"","reject_reason":"","replacement_id":14,"replacement_name":"Lý Phương Nhi","replacement_role":"Pha chế",',
    '"replacement_assigned_at":null,"replacement_requested_at":"', @now_s, '","replacement_status":"accepted",',
    '"replacement_rejected_at":null,"replacement_reject_reason":null,"declined_ids":[],"open_shift_created":false}'),
  'PENDING', NOW(), NOW()
FROM nv_shifts s WHERE s.k = 3;

-- L4 APPROVED, NV 10 (Ngô Thảo My) đã nhận thay -> ca đã chuyển (final_nv = 10)
INSERT INTO yeu_cau_nghis (nhan_vien_id, tu_ngay, den_ngay, ly_do, trang_thai, nguoi_duyet_id, thoi_gian_duyet, created_at, updated_at)
SELECT s.nv, s.ngay, s.ngay,
  CONCAT('[NV-TEST] Có lịch thi', CHAR(10), '---', CHAR(10),
    '{"shift_id":', s.pc_id, ',"note":"","leave_type":"personal","is_urgent":false,',
    '"manager_note":"Quản lý đã phê duyệt đơn xin nghỉ.","reject_reason":"","replacement_id":10,"replacement_name":"Ngô Thảo My","replacement_role":"Pha chế",',
    '"replacement_assigned_at":"', @now_s, '","replacement_requested_at":"', @now_s, '","replacement_status":"confirmed",',
    '"replacement_rejected_at":null,"replacement_reject_reason":null,"declined_ids":[],"open_shift_created":false}'),
  'APPROVED', 1, NOW(), NOW(), NOW()
FROM nv_shifts s WHERE s.k = 4;

-- L5 APPROVED, không ai thay -> đã mở ca trực thưởng 50k
INSERT INTO yeu_cau_nghis (nhan_vien_id, tu_ngay, den_ngay, ly_do, trang_thai, nguoi_duyet_id, thoi_gian_duyet, created_at, updated_at)
SELECT s.nv, s.ngay, s.ngay,
  CONCAT('[NV-TEST] Về quê có việc', CHAR(10), '---', CHAR(10),
    '{"shift_id":', s.pc_id, ',"note":"","leave_type":"unpaid","is_urgent":false,',
    '"manager_note":"Quản lý đã phê duyệt đơn xin nghỉ.","reject_reason":"","replacement_id":null,"replacement_name":null,"replacement_role":null,',
    '"replacement_assigned_at":null,"replacement_requested_at":null,"replacement_status":null,',
    '"replacement_rejected_at":null,"replacement_reject_reason":null,"declined_ids":[],"open_shift_created":true}'),
  'APPROVED', 1, NOW(), NOW(), NOW()
FROM nv_shifts s WHERE s.k = 5;
SET @leave5 = LAST_INSERT_ID();

INSERT INTO ca_trongs (phan_cong_ca_id, lich_id, ca_mau_id, ngay_lam, role_tag_id, so_luong_can, so_luong_da_nhan,
                       tien_thuong, nguon_goc, yeu_cau_nghi_id, mo_ta, trang_thai, nguoi_mo_id, created_at, updated_at)
SELECT s.pc_id, @lich_w3, s.ca, s.ngay, s.role_id, 1, 0, 50000, 'LEAVE_REPLACEMENT', @leave5,
       'TEST_NV Ca trực mở từ đơn xin nghỉ (thưởng 50k)', 'OPEN', 1, NOW(), NOW()
FROM nv_shifts s WHERE s.k = 5;

-- L6 REJECTED
INSERT INTO yeu_cau_nghis (nhan_vien_id, tu_ngay, den_ngay, ly_do, trang_thai, nguoi_duyet_id, thoi_gian_duyet, created_at, updated_at)
SELECT s.nv, s.ngay, s.ngay,
  CONCAT('[NV-TEST] Muốn đi chơi', CHAR(10), '---', CHAR(10),
    '{"shift_id":', s.pc_id, ',"note":"","leave_type":"unpaid","is_urgent":false,',
    '"manager_note":"","reject_reason":"Cuối tuần thiếu người, không thể duyệt","replacement_id":null,"replacement_name":null,"replacement_role":null,',
    '"replacement_assigned_at":null,"replacement_requested_at":null,"replacement_status":null,',
    '"replacement_rejected_at":null,"replacement_reject_reason":null,"declined_ids":[],"open_shift_created":false}'),
  'REJECTED', 1, NOW(), NOW(), NOW()
FROM nv_shifts s WHERE s.k = 6;

-- L7 CANCELLED (nhân viên tự huỷ)
INSERT INTO yeu_cau_nghis (nhan_vien_id, tu_ngay, den_ngay, ly_do, trang_thai, created_at, updated_at)
SELECT s.nv, s.ngay, s.ngay,
  CONCAT('[NV-TEST] Đổi ý, không nghỉ nữa', CHAR(10), '---', CHAR(10),
    '{"shift_id":', s.pc_id, ',"note":"","leave_type":"unpaid","is_urgent":false,"declined_ids":[]}'),
  'CANCELLED', NOW(), NOW()
FROM nv_shifts s WHERE s.k = 7;

-- L8 PENDING, người được đề xuất (NV 17) đã từ chối -> quản lý phải chọn người khác
INSERT INTO yeu_cau_nghis (nhan_vien_id, tu_ngay, den_ngay, ly_do, trang_thai, created_at, updated_at)
SELECT s.nv, s.ngay, s.ngay,
  CONCAT('[NV-TEST] Đau lưng', CHAR(10), '---', CHAR(10),
    '{"shift_id":', s.pc_id, ',"note":"","leave_type":"sick","is_urgent":false,',
    '"manager_note":"","reject_reason":"","replacement_id":null,"replacement_name":null,"replacement_role":null,',
    '"replacement_assigned_at":null,"replacement_requested_at":null,"replacement_status":"rejected",',
    '"replacement_rejected_at":"', @now_s, '","replacement_reject_reason":"Bận học thêm","declined_ids":[17],"open_shift_created":false}'),
  'PENDING', NOW(), NOW()
FROM nv_shifts s WHERE s.k = 8;

-- L9 PENDING, đơn gấp
INSERT INTO yeu_cau_nghis (nhan_vien_id, tu_ngay, den_ngay, ly_do, trang_thai, created_at, updated_at)
SELECT s.nv, s.ngay, s.ngay,
  CONCAT('[NV-TEST] Người nhà nhập viện', CHAR(10), '---', CHAR(10),
    '{"shift_id":', s.pc_id, ',"note":"Xin duyệt gấp","leave_type":"emergency","is_urgent":true,',
    '"manager_note":"","reject_reason":"","replacement_id":null,"replacement_name":null,"replacement_role":null,',
    '"replacement_assigned_at":null,"replacement_requested_at":null,"replacement_status":null,',
    '"replacement_rejected_at":null,"replacement_reject_reason":null,"declined_ids":[],"open_shift_created":false}'),
  'PENDING', NOW(), NOW()
FROM nv_shifts s WHERE s.k = 9;

-- ---------------------------------------------------------------------
-- 7. YÊU CẦU ĐỔI CA  (ca_nhan_id = 0: nhờ nhận ca / > 0: đổi 2 chiều)
--    nguoi_duyet_id là tai_khoan_id của quản lý (tài khoản 1)
-- ---------------------------------------------------------------------
-- E1 CHỜ ĐỒNG NGHIỆP: NV 9 nhờ NV 11 nhận ca
INSERT INTO yeu_cau_doi_cas (nguoi_gui_id, nguoi_nhan_id, ca_gui_id, ca_nhan_id, ly_do, trang_thai, created_at, updated_at)
SELECT 9, 11, s.pc_id, 0, '[NV-TEST] Bận việc gia đình, nhờ bạn nhận giúp ca', 'PENDING_PEER', NOW(), NOW()
FROM nv_shifts s WHERE s.k = 10;

-- E2 CHỜ QUẢN LÝ, đổi 2 chiều: NV 13 (T4 ca chiều) <-> NV 15 (T5 ca chiều)
-- (bảng tạm không được tham chiếu 2 lần trong cùng 1 câu lệnh nên lấy id vào biến trước)
SET @pc_e2_gui = (SELECT pc_id FROM nv_shifts WHERE k = 11);
SET @pc_e2_nhan = (SELECT pc_id FROM nv_shifts WHERE k = 12);
INSERT INTO yeu_cau_doi_cas (nguoi_gui_id, nguoi_nhan_id, ca_gui_id, ca_nhan_id, ly_do, trang_thai, thoi_gian_phan_hoi, created_at, updated_at)
SELECT 13, 15, @pc_e2_gui, @pc_e2_nhan, '[NV-TEST] Đổi ca chiều thứ Tư lấy ca chiều thứ Năm', 'PENDING_MANAGER',
       DATE_FORMAT(NOW(), '%d/%m/%Y %H:%i'), NOW(), NOW()
FROM DUAL WHERE @pc_e2_gui IS NOT NULL AND @pc_e2_nhan IS NOT NULL;

-- E3 CHỜ QUẢN LÝ, nhờ nhận ca: NV 17 -> NV 19 (đồng nghiệp đã đồng ý)
INSERT INTO yeu_cau_doi_cas (nguoi_gui_id, nguoi_nhan_id, ca_gui_id, ca_nhan_id, ly_do, trang_thai, thoi_gian_phan_hoi, created_at, updated_at)
SELECT 17, 19, s.pc_id, 0, '[NV-TEST] Có lịch khám, nhờ bạn nhận ca sáng', 'PENDING_MANAGER',
       DATE_FORMAT(NOW(), '%d/%m/%Y %H:%i'), NOW(), NOW()
FROM nv_shifts s WHERE s.k = 13;

-- E4 ĐÃ DUYỆT: NV 20 -> NV 26 (ca đã chuyển sang NV 26)
INSERT INTO yeu_cau_doi_cas (nguoi_gui_id, nguoi_nhan_id, ca_gui_id, ca_nhan_id, ly_do, trang_thai, thoi_gian_phan_hoi, nguoi_duyet_id, thoi_gian_duyet, created_at, updated_at)
SELECT 20, 26, s.pc_id, 0, '[NV-TEST] Đi họp phụ huynh', 'APPROVED',
       DATE_FORMAT(NOW(), '%d/%m/%Y %H:%i'), 1, NOW(), NOW(), NOW()
FROM nv_shifts s WHERE s.k = 14;

-- E5 QUẢN LÝ TỪ CHỐI (lý do nằm ở thoi_gian_phan_hoi)
INSERT INTO yeu_cau_doi_cas (nguoi_gui_id, nguoi_nhan_id, ca_gui_id, ca_nhan_id, ly_do, trang_thai, thoi_gian_phan_hoi, nguoi_duyet_id, thoi_gian_duyet, created_at, updated_at)
SELECT 25, 29, s.pc_id, 0, '[NV-TEST] Muốn nghỉ ca cuối tuần', 'REJECTED',
       'Cuối tuần thiếu người, không thể đổi', 1, NOW(), NOW(), NOW()
FROM nv_shifts s WHERE s.k = 15;

-- E6 ĐỒNG NGHIỆP TỪ CHỐI
INSERT INTO yeu_cau_doi_cas (nguoi_gui_id, nguoi_nhan_id, ca_gui_id, ca_nhan_id, ly_do, trang_thai, thoi_gian_phan_hoi, created_at, updated_at)
SELECT 14, 10, s.pc_id, 0, '[NV-TEST] Nhờ bạn nhận ca tối', 'DECLINED', 'Tôi bận học tối hôm đó', NOW(), NOW()
FROM nv_shifts s WHERE s.k = 16;

-- E7 ĐÃ HUỶ (người gửi tự huỷ)
INSERT INTO yeu_cau_doi_cas (nguoi_gui_id, nguoi_nhan_id, ca_gui_id, ca_nhan_id, ly_do, trang_thai, created_at, updated_at)
SELECT 2, 8, s.pc_id, 0, '[NV-TEST] Nhờ nhận ca chiều thứ Bảy', 'CANCELLED', NOW(), NOW()
FROM nv_shifts s WHERE s.k = 17;

-- ---------------------------------------------------------------------
-- 8. THÔNG BÁO (loai: leave | shift_exchange | open_shift | schedule | system)
-- ---------------------------------------------------------------------
INSERT INTO thong_baos (tai_khoan_id, tieu_de, noi_dung, loai, duong_dan, da_doc, doc_luc, da_gui_mail, created_at, updated_at)
SELECT nv.tai_khoan_id, n.tieu_de, n.noi_dung, n.loai, n.duong_dan, n.da_doc,
       IF(n.da_doc = 1, DATE_SUB(NOW(), INTERVAL 1 HOUR), NULL), 0, DATE_SUB(NOW(), INTERVAL n.phut_truoc MINUTE), NOW()
FROM (
  SELECT 2  AS nv_id, '[NV-TEST] Lịch tuần mới đã được xác nhận' AS tieu_de, 'Lịch làm việc tuần mới của bạn đã được quản lý xác nhận.' AS noi_dung, 'schedule' AS loai, '/employees/schedule' AS duong_dan, 0 AS da_doc, 30 AS phut_truoc
  UNION ALL SELECT 2,  '[NV-TEST] Đơn xin nghỉ đang chờ duyệt', 'Đơn xin nghỉ của bạn đang chờ quản lý xử lý.', 'leave', '/employees/leave', 0, 90
  UNION ALL SELECT 2,  '[NV-TEST] Có ca trống phù hợp với bạn', 'Ca trực mở Pha chế có thưởng 40.000đ vừa được đăng.', 'open_shift', '/employees/open-shifts', 0, 150
  UNION ALL SELECT 2,  '[NV-TEST] Yêu cầu đổi ca đã bị huỷ', 'Yêu cầu nhờ nhận ca của bạn đã được huỷ.', 'shift_exchange', '/employees/shift-exchange', 1, 600
  UNION ALL SELECT 2,  '[NV-TEST] Chào mừng bạn', 'Tài khoản của bạn đã sẵn sàng sử dụng.', 'system', NULL, 1, 4000
  UNION ALL SELECT 8,  '[NV-TEST] Bạn có yêu cầu thay ca mới', 'Đặng Thu Hà nhờ bạn nhận thay ca chiều. Vui lòng phản hồi.', 'leave', '/employees/leave', 0, 20
  UNION ALL SELECT 14, '[NV-TEST] Bạn đã đồng ý thay ca', 'Ca của Dương Bảo Trân sẽ chuyển cho bạn sau khi quản lý duyệt đơn.', 'leave', '/employees/leave', 1, 200
  UNION ALL SELECT 11, '[NV-TEST] Bạn có yêu cầu đổi ca mới', 'Nhờ bạn nhận giúp ca. Vui lòng phản hồi.', 'shift_exchange', '/employees/shift-exchange', 0, 45
  UNION ALL SELECT 15, '[NV-TEST] Yêu cầu đổi ca đang chờ quản lý', 'Đồng nghiệp đã đồng ý, đang chờ quản lý duyệt.', 'shift_exchange', '/employees/shift-exchange', 0, 60
  UNION ALL SELECT 26, '[NV-TEST] Yêu cầu đổi ca đã được duyệt', 'Lịch làm việc của bạn đã được cập nhật.', 'shift_exchange', '/employees/schedule', 1, 800
  UNION ALL SELECT 10, '[NV-TEST] Đơn xin nghỉ được duyệt, bạn nhận ca thay', 'Ca đã chuyển sang lịch của bạn.', 'leave', '/employees/schedule', 0, 120
) n
JOIN nhan_viens nv ON nv.nhan_vien_id = n.nv_id;

-- Quản lý (tài khoản 1)
INSERT INTO thong_baos (tai_khoan_id, tieu_de, noi_dung, loai, duong_dan, da_doc, doc_luc, da_gui_mail, created_at, updated_at) VALUES
 (1, '[NV-TEST] Có đơn xin nghỉ mới',        'Trần Minh Anh vừa gửi đơn xin nghỉ.',            'leave',          '/manager/leave',          0, NULL, 0, DATE_SUB(NOW(), INTERVAL 15 MINUTE), NOW()),
 (1, '[NV-TEST] Có đơn xin nghỉ gấp',        'Tuấn Lê vừa gửi đơn xin nghỉ gấp.',               'leave',          '/manager/leave',          0, NULL, 0, DATE_SUB(NOW(), INTERVAL 5 MINUTE),  NOW()),
 (1, '[NV-TEST] Yêu cầu đổi ca chờ duyệt',   'Có 2 yêu cầu đổi ca đã được đồng nghiệp đồng ý.', 'shift_exchange', '/manager/shift-exchange', 0, NULL, 0, DATE_SUB(NOW(), INTERVAL 40 MINUTE), NOW()),
 (1, '[NV-TEST] Có đăng ký nhận ca trực mở', 'Có 3 nhân viên đăng ký nhận ca trực mở.',        'open_shift',     '/manager/open-shifts',    1, DATE_SUB(NOW(), INTERVAL 1 HOUR), 0, DATE_SUB(NOW(), INTERVAL 200 MINUTE), NOW());

COMMIT;

-- =====================================================================
-- KIỂM TRA NHANH
-- =====================================================================
SELECT 'ca tuần 3 (CONFIRMED)' AS muc, COUNT(*) AS so_luong
FROM phan_cong_cas pc JOIN nhu_cau_cas nc ON nc.nhu_cau_ca_id = pc.nhu_cau_ca_id AND nc.ghi_chu = 'TEST_NV'
WHERE pc.ngay_lam BETWEEN @mon3 AND DATE_ADD(@mon3, INTERVAL 6 DAY)
UNION ALL SELECT 'đơn xin nghỉ', COUNT(*) FROM yeu_cau_nghis WHERE ly_do LIKE '[NV-TEST]%'
UNION ALL SELECT 'yêu cầu đổi ca', COUNT(*) FROM yeu_cau_doi_cas WHERE ly_do LIKE '[NV-TEST]%'
UNION ALL SELECT 'ca trống', COUNT(*) FROM ca_trongs WHERE mo_ta LIKE 'TEST_NV%'
UNION ALL SELECT 'đăng ký ca trống', COUNT(*) FROM dang_ky_ca_trongs WHERE ghi_chu = 'TEST_NV'
UNION ALL SELECT 'thông báo', COUNT(*) FROM thong_baos WHERE tieu_de LIKE '[NV-TEST]%'
UNION ALL SELECT 'chấm công test', COUNT(*) FROM cham_congs cc
          JOIN phan_cong_cas pc ON pc.phan_cong_ca_id = cc.phan_cong_ca_id
          JOIN nhu_cau_cas nc ON nc.nhu_cau_ca_id = pc.nhu_cau_ca_id AND nc.ghi_chu = 'TEST_NV';

-- Trạng thái đổi ca (chuẩn hoá giống DoiCaService::normalizeStatus)
SELECT doi_ca_id, nguoi_gui_id, nguoi_nhan_id, ca_nhan_id > 0 AS doi_2_chieu, trang_thai, thoi_gian_phan_hoi
FROM yeu_cau_doi_cas WHERE ly_do LIKE '[NV-TEST]%' ORDER BY doi_ca_id;

-- =====================================================================
-- HƯỚNG DẪN TEST
-- =====================================================================
-- NHÂN VIÊN (đăng nhập NV 2 / 8 / 11 / 14 / 15 ở danh sách đầu file)
--   Lịch cá nhân      /employees/schedule         NV 2 có ca T2(sáng), T4(chiều), T5(sáng), T7(chiều), CN(tối)
--   Đăng ký rảnh      /availability/my            NV 2: bản DRAFT mới điền T2-T4; NV 4: chưa đăng ký
--   Chấm công         /attendance/today, /my      NV 2 hôm nay đã xong ca sáng + 3 ngày lịch sử; NV 4 chưa ra; NV 6 chưa vào
--   Ca trống          /employees/open-shifts      NV 2 thấy O1 (thưởng 40k), O7 (đã đăng ký, chờ duyệt); không thấy O4 (quá hạn)
--   Xin nghỉ          /employees/leave            NV 2 gửi đơn mới cho ca T4/T5/CN; NV 8 xác nhận/từ chối đề xuất thay ca
--   Đổi ca            /employees/shift-exchange   NV 11 phản hồi E1; NV 2 xem E7 đã huỷ; NV 15 xem E2
--   Thông báo         /notifications              NV 2 có 3 chưa đọc, thử đánh dấu đã đọc
-- QUẢN LÝ (tài khoản 1)
--   Xin nghỉ    /manager/leave-requests    duyệt L3 (ca chuyển NV 14) / từ chối L1 / gợi ý & giao người thay cho L8 / mở ca trực
--   Đổi ca      /manager/shift-exchange    duyệt E2 (hoán đổi) và E3 / từ chối; E1 chưa hiện vì còn chờ đồng nghiệp
--   Ca trống    /manager/open-shifts       duyệt NV 2 hoặc NV 6 cho O7 (người còn lại tự bị từ chối)
--   Báo cáo/lương: dùng file test_nghi_thay_ca_bao_cao_luong.sql (kỳ 31/08 - 06/09)

-- =====================================================================
-- DỌN DỮ LIỆU TEST (bỏ comment rồi chạy)
-- =====================================================================
-- DELETE FROM dang_ky_ca_trongs WHERE ghi_chu = 'TEST_NV';
-- DELETE FROM ca_trongs WHERE mo_ta LIKE 'TEST_NV%';
-- DELETE FROM thong_baos WHERE tieu_de LIKE '[NV-TEST]%';
-- DELETE FROM yeu_cau_doi_cas WHERE ly_do LIKE '[NV-TEST]%';
-- DELETE FROM yeu_cau_nghis WHERE ly_do LIKE '[NV-TEST]%';
-- DELETE cc FROM cham_congs cc JOIN phan_cong_cas pc ON pc.phan_cong_ca_id = cc.phan_cong_ca_id JOIN nhu_cau_cas nc ON nc.nhu_cau_ca_id = pc.nhu_cau_ca_id WHERE nc.ghi_chu = 'TEST_NV';
-- DELETE pc FROM phan_cong_cas pc JOIN nhu_cau_cas nc ON nc.nhu_cau_ca_id = pc.nhu_cau_ca_id WHERE nc.ghi_chu = 'TEST_NV';
-- DELETE FROM nhu_cau_cas WHERE ghi_chu = 'TEST_NV';
-- DELETE dk FROM dang_ky_ca_kha_dungs dk JOIN tuan_dang_kis t ON t.tuan_dang_ky_id = dk.tuan_dang_ky_id WHERE t.created_at = '2001-01-03 00:00:00';
-- DELETE FROM tuan_dang_kis WHERE created_at = '2001-01-03 00:00:00';
-- DELETE FROM lich_lam_viecs WHERE phien_ban = 997;
-- -- Trả lịch tuần 3 về DRAFT (script đã đặt CONFIRMED để nhân viên thấy ca). Tuần 3 = thứ Hai kế tiếp + 14 ngày:
-- UPDATE lich_lam_viecs SET trang_thai = 'DRAFT'
--  WHERE tu_ngay = DATE_ADD(DATE_ADD(CURDATE(), INTERVAL (7 - WEEKDAY(CURDATE())) DAY), INTERVAL 14 DAY);
