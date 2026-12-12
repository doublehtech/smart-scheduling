-- =====================================================================
-- DỮ LIỆU ĐẦU VÀO ĐỂ CHẠY OR-TOOLS CHO 2 TUẦN TỚI
-- DB: smart_scheduling (MariaDB 10.4+ / MySQL 8)
--
-- Script này CHỈ tạo đầu vào cho solver, KHÔNG xếp sẵn phân công.
-- Phân công do OR-Tools tạo ra khi gọi API (xem hướng dẫn cuối file).
--
-- XepLichController::layDuLieuXepLich() đọc những gì:
--   * nhu_cau_cas           -> nhu cầu theo ngày / ca / vai trò
--   * tuan_dang_kis + dang_ky_ca_kha_dungs -> lịch rảnh/bận (thu_trong_tuan 1=T2..7=CN)
--   * yeu_cau_nghis APPROVED -> ngày nghỉ cứng
--   * rang_buoc             -> các ràng buộc HARD/SOFT đang bật
--   * nhan_viens STAFF ACTIVE (không gồm Quản lý)
--
-- Nhận diện dữ liệu test để dọn:
--   nhu_cau_cas.ghi_chu = 'TEST_2W'
--   tuan_dang_kis.created_at = '2001-01-01 00:00:00'
--   yeu_cau_nghis.ly_do LIKE 'TEST_2W%'
--
-- Khối lượng nhu cầu đã chỉnh để KHẢ THI với 7-8 nhân viên mỗi vai trò
-- (solver đang giới hạn 40 giờ/tuần/người và nghỉ tối thiểu 12 giờ giữa 2 ngày).
--   Ngày thường : Phục vụ 2/2/2, Pha chế 1/1/1, Thu ngân 1/1/1  (sáng/chiều/tối)
--   Thứ 7, CN   : Phục vụ 3/2/3, Pha chế 2/2/2, Thu ngân 1/1/1
--
-- Cách chạy: mysql -u <user> -p smart_scheduling < database/sql/test_2_tuan_toi.sql
-- =====================================================================

START TRANSACTION;

-- Thứ Hai đầu tiên của 2 tuần (hôm nay là thứ Hai thì lấy thứ Hai tuần sau)
SET @mon1 = DATE_ADD(CURDATE(), INTERVAL (7 - WEEKDAY(CURDATE())) DAY);
SET @mon2 = DATE_ADD(@mon1, INTERVAL 7 DAY);

-- ---------------------------------------------------------------------
-- 0. Dọn dữ liệu test cũ (kể cả phân công do bản script trước hoặc solver tạo
--    trên các nhu cầu test, để chạy lại solver từ đầu)
-- ---------------------------------------------------------------------
DELETE pc FROM phan_cong_cas pc
JOIN nhu_cau_cas nc ON nc.nhu_cau_ca_id = pc.nhu_cau_ca_id
WHERE nc.ghi_chu = 'TEST_2W';

DELETE FROM nhu_cau_cas WHERE ghi_chu = 'TEST_2W';

DELETE dk FROM dang_ky_ca_kha_dungs dk
JOIN tuan_dang_kis t ON t.tuan_dang_ky_id = dk.tuan_dang_ky_id
WHERE t.created_at = '2001-01-01 00:00:00';

DELETE FROM tuan_dang_kis WHERE created_at = '2001-01-01 00:00:00';
DELETE FROM yeu_cau_nghis WHERE ly_do LIKE 'TEST_2W%';

-- ---------------------------------------------------------------------
-- 1. Nhu cầu ca (nhu_cau_cas): 14 ngày x ca ACTIVE x vai trò (bỏ Quản lý)
-- ---------------------------------------------------------------------
INSERT INTO nhu_cau_cas (ca_mau_id, ngay_lam, so_luong_can, role_tag_id, ghi_chu, created_at, updated_at)
SELECT cm.ca_mau_id,
       d.ngay,
       CASE r.role_tag_id
            WHEN 4 THEN IF(DAYOFWEEK(d.ngay) IN (1, 7),
                           IF(cm.gio_bat_dau = '12:00:00', 2, 3),   -- cuối tuần: 3/2/3
                           2)                                       -- ngày thường: 2/2/2
            WHEN 2 THEN IF(DAYOFWEEK(d.ngay) IN (1, 7), 2, 1)       -- Pha chế
            WHEN 3 THEN 1                                           -- Thu ngân
            ELSE 1
       END,
       r.role_tag_id,
       'TEST_2W',
       NOW(), NOW()
FROM (
    SELECT DATE_ADD(@mon1, INTERVAL n.i DAY) AS ngay
    FROM (SELECT 0 AS i UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3
          UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7
          UNION ALL SELECT 8 UNION ALL SELECT 9 UNION ALL SELECT 10 UNION ALL SELECT 11
          UNION ALL SELECT 12 UNION ALL SELECT 13) n
) d
CROSS JOIN ca_maus cm
CROSS JOIN (SELECT DISTINCT nv.role_tag_id
            FROM nhan_viens nv
            JOIN tai_khoans tk ON tk.tai_khoan_id = nv.tai_khoan_id
            WHERE nv.trang_thai = 'ACTIVE' AND tk.vai_tro = 'STAFF') r
WHERE cm.trang_thai = 'ACTIVE';

-- ---------------------------------------------------------------------
-- 2. Đăng ký tuần (tuan_dang_kis) cho mọi STAFF ACTIVE, cả 2 tuần, trạng thái SUBMITTED
--    Bỏ qua nhân viên đã có đăng ký thật cho tuần đó.
-- ---------------------------------------------------------------------
INSERT INTO tuan_dang_kis (nhan_vien_id, tu_ngay, den_ngay, trang_thai, thoi_gian_gui, created_at, updated_at)
SELECT nv.nhan_vien_id, w.tu_ngay, DATE_ADD(w.tu_ngay, INTERVAL 6 DAY),
       'SUBMITTED', NOW(), '2001-01-01 00:00:00', NOW()
FROM nhan_viens nv
JOIN tai_khoans tk ON tk.tai_khoan_id = nv.tai_khoan_id
CROSS JOIN (SELECT @mon1 AS tu_ngay UNION ALL SELECT @mon2) w
WHERE nv.trang_thai = 'ACTIVE' AND tk.vai_tro = 'STAFF'
  AND NOT EXISTS (SELECT 1 FROM tuan_dang_kis x
                  WHERE x.nhan_vien_id = nv.nhan_vien_id AND x.tu_ngay = w.tu_ngay);

-- ---------------------------------------------------------------------
-- 3. Lịch rảnh/bận (dang_ky_ca_kha_dungs): 7 ngày x ca ACTIVE cho mỗi bản đăng ký test.
--    Khoảng 20% ô là UNAVAILABLE theo công thức cố định (lặp lại được, không ngẫu nhiên).
-- ---------------------------------------------------------------------
INSERT INTO dang_ky_ca_kha_dungs (tuan_dang_ky_id, ca_mau_id, thu_trong_tuan, trang_thai, created_at, updated_at)
SELECT t.tuan_dang_ky_id,
       cm.ca_mau_id,
       d.thu,
       IF(MOD(t.nhan_vien_id * 7 + d.thu * 3 + cm.ca_mau_id * 5, 5) = 0, 'UNAVAILABLE', 'AVAILABLE'),
       NOW(), NOW()
FROM tuan_dang_kis t
CROSS JOIN (SELECT 1 AS thu UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
            UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7) d
CROSS JOIN ca_maus cm
WHERE t.created_at = '2001-01-01 00:00:00'
  AND cm.trang_thai = 'ACTIVE';

-- ---------------------------------------------------------------------
-- 4. Hai đơn nghỉ đã duyệt để thử ràng buộc NO_SHIFT_ON_APPROVED_LEAVE
--    (NV 4 nghỉ thứ Tư tuần 1; NV 10 nghỉ thứ Năm-Sáu tuần 2)
-- ---------------------------------------------------------------------
INSERT INTO yeu_cau_nghis (nhan_vien_id, tu_ngay, den_ngay, ly_do, trang_thai, nguoi_duyet_id, thoi_gian_duyet, created_at, updated_at)
SELECT 4, DATE_ADD(@mon1, INTERVAL 2 DAY), DATE_ADD(@mon1, INTERVAL 2 DAY),
       'TEST_2W nghỉ để thử ràng buộc nghỉ phép', 'APPROVED', 1, NOW(), NOW(), NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM nhan_viens WHERE nhan_vien_id = 4 AND trang_thai = 'ACTIVE');

INSERT INTO yeu_cau_nghis (nhan_vien_id, tu_ngay, den_ngay, ly_do, trang_thai, nguoi_duyet_id, thoi_gian_duyet, created_at, updated_at)
SELECT 10, DATE_ADD(@mon2, INTERVAL 3 DAY), DATE_ADD(@mon2, INTERVAL 4 DAY),
       'TEST_2W nghỉ để thử ràng buộc nghỉ phép', 'APPROVED', 1, NOW(), NOW(), NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM nhan_viens WHERE nhan_vien_id = 10 AND trang_thai = 'ACTIVE');

COMMIT;

-- ---------------------------------------------------------------------
-- 5. Kiểm tra TRƯỚC khi chạy solver
-- ---------------------------------------------------------------------
-- 5a. Lịch tuần có bị CONFIRMED không? (CONFIRMED thì API từ chối tạo lại)
SELECT lich_id, tu_ngay, den_ngay, trang_thai
FROM lich_lam_viecs
WHERE tu_ngay IN (@mon1, @mon2);

-- 5b. Số nhân viên đã có đăng ký rảnh/bận mỗi tuần
SELECT t.tu_ngay, COUNT(DISTINCT t.nhan_vien_id) AS so_nv, COUNT(dk.dang_ky_kha_dung_id) AS so_o_dang_ky
FROM tuan_dang_kis t
JOIN dang_ky_ca_kha_dungs dk ON dk.tuan_dang_ky_id = t.tuan_dang_ky_id
WHERE t.tu_ngay IN (@mon1, @mon2)
GROUP BY t.tu_ngay;

-- 5c. Kiểm tra khả thi: giờ cần theo vai trò vs sức chứa (người x 40 giờ) mỗi tuần
SELECT rt.ten_role,
       YEARWEEK(nc.ngay_lam, 1) AS tuan,
       SUM(nc.so_luong_can * (TIME_TO_SEC(cm.gio_ket_thuc) - TIME_TO_SEC(cm.gio_bat_dau)) / 3600) AS gio_can,
       (SELECT COUNT(*) FROM nhan_viens x
         JOIN tai_khoans tk ON tk.tai_khoan_id = x.tai_khoan_id
        WHERE x.role_tag_id = nc.role_tag_id AND x.trang_thai = 'ACTIVE' AND tk.vai_tro = 'STAFF') * 40 AS suc_chua_40h
FROM nhu_cau_cas nc
JOIN ca_maus cm   ON cm.ca_mau_id = nc.ca_mau_id
JOIN role_tags rt ON rt.role_tag_id = nc.role_tag_id
WHERE nc.ghi_chu = 'TEST_2W'
GROUP BY rt.ten_role, nc.role_tag_id, YEARWEEK(nc.ngay_lam, 1)
ORDER BY tuan, rt.ten_role;

-- ---------------------------------------------------------------------
-- 6. CHẠY OR-TOOLS (mỗi tuần một lần, thay ngày bằng 2 thứ Hai in ra từ SELECT @mon1, @mon2)
--    POST /api/schedule/auto-generate        (cần token Quản lý)
--    Body JSON: {"weekMonday": "2026-11-23"}  rồi  {"weekMonday": "2026-11-30"}
--    Backend gọi Python service ở PYTHON_SCHEDULING_URL (mặc định http://127.0.0.1:8001/api/v1/xep-lich),
--    không có thì chạy fallback `python main.py --solve` trong thư mục smart_scheduling.
-- ---------------------------------------------------------------------
SELECT @mon1 AS thu_hai_tuan_1, @mon2 AS thu_hai_tuan_2;

-- ---------------------------------------------------------------------
-- 7. Kiểm tra SAU khi chạy solver
-- ---------------------------------------------------------------------
-- 7a. Các vị trí còn thiếu người
-- SELECT nc.ngay_lam, TRIM(cm.ten_ca) AS ca, rt.ten_role, nc.so_luong_can,
--        COUNT(pc.phan_cong_ca_id) AS da_xep,
--        nc.so_luong_can - COUNT(pc.phan_cong_ca_id) AS con_thieu
-- FROM nhu_cau_cas nc
-- JOIN ca_maus cm   ON cm.ca_mau_id = nc.ca_mau_id
-- JOIN role_tags rt ON rt.role_tag_id = nc.role_tag_id
-- LEFT JOIN phan_cong_cas pc ON pc.nhu_cau_ca_id = nc.nhu_cau_ca_id
-- WHERE nc.ghi_chu = 'TEST_2W'
-- GROUP BY nc.nhu_cau_ca_id, nc.ngay_lam, cm.ten_ca, rt.ten_role, nc.so_luong_can
-- HAVING con_thieu > 0 ORDER BY nc.ngay_lam, cm.ca_mau_id;

-- 7b. Vi phạm: > 2 ca/ngày, xếp vào ngày nghỉ đã duyệt, xếp vào ca đã đăng ký BẬN
-- SELECT pc.nhan_vien_id, pc.ngay_lam, COUNT(*) AS so_ca
-- FROM phan_cong_cas pc JOIN nhu_cau_cas nc ON nc.nhu_cau_ca_id = pc.nhu_cau_ca_id
-- WHERE nc.ghi_chu = 'TEST_2W' GROUP BY pc.nhan_vien_id, pc.ngay_lam HAVING so_ca > 2;
--
-- SELECT pc.* FROM phan_cong_cas pc
-- JOIN yeu_cau_nghis y ON y.nhan_vien_id = pc.nhan_vien_id AND y.ly_do LIKE 'TEST_2W%'
--                     AND pc.ngay_lam BETWEEN y.tu_ngay AND y.den_ngay;
--
-- SELECT pc.phan_cong_ca_id, pc.nhan_vien_id, pc.ngay_lam, pc.ca_mau_id
-- FROM phan_cong_cas pc
-- JOIN nhu_cau_cas nc ON nc.nhu_cau_ca_id = pc.nhu_cau_ca_id AND nc.ghi_chu = 'TEST_2W'
-- JOIN tuan_dang_kis t ON t.nhan_vien_id = pc.nhan_vien_id
--                     AND pc.ngay_lam BETWEEN t.tu_ngay AND t.den_ngay AND t.created_at = '2001-01-01 00:00:00'
-- JOIN dang_ky_ca_kha_dungs dk ON dk.tuan_dang_ky_id = t.tuan_dang_ky_id
--                             AND dk.ca_mau_id = pc.ca_mau_id
--                             AND dk.thu_trong_tuan = WEEKDAY(pc.ngay_lam) + 1
-- WHERE dk.trang_thai = 'UNAVAILABLE';

-- 7c. Giờ làm theo tuần của từng người (solver đang giới hạn 40 giờ)
-- SELECT pc.nhan_vien_id, YEARWEEK(pc.ngay_lam, 1) AS tuan,
--        SUM((TIME_TO_SEC(cm.gio_ket_thuc) - TIME_TO_SEC(cm.gio_bat_dau)) / 3600) AS tong_gio
-- FROM phan_cong_cas pc JOIN nhu_cau_cas nc ON nc.nhu_cau_ca_id = pc.nhu_cau_ca_id
-- JOIN ca_maus cm ON cm.ca_mau_id = pc.ca_mau_id
-- WHERE nc.ghi_chu = 'TEST_2W' GROUP BY pc.nhan_vien_id, YEARWEEK(pc.ngay_lam, 1) ORDER BY tong_gio DESC;

-- ---------------------------------------------------------------------
-- 8. DỌN DỮ LIỆU TEST (bỏ comment rồi chạy)
--    Không xoá lich_lam_viecs vì có thể là lịch gốc của hệ thống.
-- ---------------------------------------------------------------------
-- DELETE pc FROM phan_cong_cas pc JOIN nhu_cau_cas nc ON nc.nhu_cau_ca_id = pc.nhu_cau_ca_id WHERE nc.ghi_chu = 'TEST_2W';
-- DELETE FROM nhu_cau_cas WHERE ghi_chu = 'TEST_2W';
-- DELETE dk FROM dang_ky_ca_kha_dungs dk JOIN tuan_dang_kis t ON t.tuan_dang_ky_id = dk.tuan_dang_ky_id WHERE t.created_at = '2001-01-01 00:00:00';
-- DELETE FROM tuan_dang_kis WHERE created_at = '2001-01-01 00:00:00';
-- DELETE FROM yeu_cau_nghis WHERE ly_do LIKE 'TEST_2W%';
