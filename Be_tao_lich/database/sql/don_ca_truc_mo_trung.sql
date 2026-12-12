-- Dọn các ca trực mở bị TẠO TRÙNG (cùng ngày, ca, vai trò, chưa có người nhận).
-- Giữ lại bản ghi cũ nhất, chuyển các bản trùng còn lại sang CANCELLED (không xóa dữ liệu).

-- 1. Xem trước các bản sẽ bị hủy
SELECT c.ca_trong_id, c.ngay_lam, c.ca_mau_id, c.role_tag_id, c.so_luong_can, c.so_luong_da_nhan, c.trang_thai
FROM ca_trongs c
JOIN (
    SELECT MIN(ca_trong_id) AS giu_lai, ngay_lam, ca_mau_id, role_tag_id
    FROM ca_trongs
    WHERE trang_thai = 'OPEN' AND phan_cong_ca_id IS NULL
    GROUP BY ngay_lam, ca_mau_id, role_tag_id
    HAVING COUNT(*) > 1
) d ON d.ngay_lam = c.ngay_lam AND d.ca_mau_id = c.ca_mau_id AND d.role_tag_id = c.role_tag_id
WHERE c.trang_thai = 'OPEN' AND c.phan_cong_ca_id IS NULL
  AND c.ca_trong_id <> d.giu_lai AND c.so_luong_da_nhan = 0
ORDER BY c.ngay_lam, c.ca_trong_id;

-- 2. Hủy các bản trùng (bỏ dấu -- ở đầu để chạy)
-- UPDATE ca_trongs c
-- JOIN (
--     SELECT MIN(ca_trong_id) AS giu_lai, ngay_lam, ca_mau_id, role_tag_id
--     FROM ca_trongs
--     WHERE trang_thai = 'OPEN' AND phan_cong_ca_id IS NULL
--     GROUP BY ngay_lam, ca_mau_id, role_tag_id
--     HAVING COUNT(*) > 1
-- ) d ON d.ngay_lam = c.ngay_lam AND d.ca_mau_id = c.ca_mau_id AND d.role_tag_id = c.role_tag_id
-- SET c.trang_thai = 'CANCELLED', c.updated_at = NOW()
-- WHERE c.trang_thai = 'OPEN' AND c.phan_cong_ca_id IS NULL
--   AND c.ca_trong_id <> d.giu_lai AND c.so_luong_da_nhan = 0;
