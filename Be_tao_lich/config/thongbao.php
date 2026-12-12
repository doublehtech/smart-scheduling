<?php

return [
    // Nhắc đăng ký giờ rảnh khi còn <= số giờ này tới hạn chót
    'nhac_gio_ranh_gio' => (int) env('NHAC_GIO_RANH_GIO', 24),
    // Nhắc ca khi ca bắt đầu trong <= số phút này
    'nhac_ca_phut' => (int) env('NHAC_CA_PHUT', 60),
];
