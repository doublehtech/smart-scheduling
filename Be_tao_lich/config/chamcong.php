<?php

/**
 * Cấu hình tập trung cho chức năng chấm công GPS, ảnh chụp trực tiếp và chống gian lận.
 */
return [
    // Sai số GPS tối đa cho phép khi check-in / check-out (mét); vượt ngưỡng này bị từ chối 422
    'max_accuracy_meters'      => 50,

    // Ngưỡng sai số GPS gắn cờ cảnh báo "Sai số GPS cao" cho Quản lý (mét)
    'warn_accuracy_meters'     => 25,

    // Độ cũ tối đa của tọa độ GPS tính đến lúc gửi lên server (giây)
    'max_position_age_seconds' => 30,

    // Số ngày lưu giữ ảnh check-in trước khi tự động xóa
    'photo_retention_days'     => 30,

    // Dung lượng ảnh check-in tối đa cho phép tải lên (KB)
    'max_photo_kb'             => 500,

    // Disk lưu trữ riêng tư (local -> storage/app/private) và thư mục gốc chứa ảnh
    'photo_disk'               => 'local',
    'photo_dir'                => 'cham-cong',
];
