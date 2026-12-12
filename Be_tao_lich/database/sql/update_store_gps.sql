-- Cập nhật vị trí GPS + địa chỉ cửa hàng dùng cho chấm công (BE đọc từ rang_buoc.GENERAL_SETTINGS)
-- Giữ nguyên các khoá khác trong JSON (ngày lễ, bán kính, ...), chỉ sửa 3 khoá dưới đây.
UPDATE rang_buoc
SET gia_tri = JSON_SET(gia_tri,
        '$.storeLat', 16.0524777,
        '$.storeLng', 108.1713929,
        '$.storeAddress', '61 Tú Mỡ, An Khê, Đà Nẵng 550000, Việt Nam'),
    updated_at = NOW()
WHERE ma_rang_buoc = 'GENERAL_SETTINGS';

SELECT JSON_EXTRACT(gia_tri, '$.storeLat')     AS storeLat,
       JSON_EXTRACT(gia_tri, '$.storeLng')     AS storeLng,
       JSON_EXTRACT(gia_tri, '$.storeAddress') AS storeAddress,
       JSON_EXTRACT(gia_tri, '$.allowedRadiusMeters') AS radius
FROM rang_buoc WHERE ma_rang_buoc = 'GENERAL_SETTINGS';
