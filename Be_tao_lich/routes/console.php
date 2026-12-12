<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Tự động dọn dẹp ảnh check-in quá hạn lưu trữ hằng ngày
Schedule::command('cham-cong:xoa-anh-cu')->daily();

// Nhắc việc định kỳ (giờ rảnh, ca sắp bắt đầu). Cần cron: * * * * * php artisan schedule:run
Schedule::command('nhac-viec:gui')->everyFiveMinutes()->withoutOverlapping();
// Tự đóng ca trực mở quá thời gian mở (mỗi phút) và lưu lịch sử. Cần cron: * * * * * php artisan schedule:run
Schedule::command('ca-trong:dong-qua-han')->everyMinute()->withoutOverlapping();

// Tự chuyển đơn xin nghỉ / yêu cầu đổi ca chưa xử lý sang "Hết hạn" khi ca đã bắt đầu (mỗi phút). Cần cron: * * * * * php artisan schedule:run
Schedule::command('yeu-cau:het-han')->everyMinute()->withoutOverlapping();
