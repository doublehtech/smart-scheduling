<?php

namespace App\Console\Commands;

use App\Services\NhacViecService;
use Illuminate\Console\Command;

class GuiNhacViec extends Command
{
    protected $signature = 'nhac-viec:gui';

    protected $description = 'Gửi nhắc đăng ký giờ rảnh và nhắc ca sắp bắt đầu (thông báo + email)';

    public function handle(): int
    {
        $a = NhacViecService::gioRanh((int) config('thongbao.nhac_gio_ranh_gio', 24));
        $b = NhacViecService::caSapBatDau((int) config('thongbao.nhac_ca_phut', 60));
        $this->info("Nhắc giờ rảnh: {$a} NV, nhắc ca: {$b} ca.");
        return self::SUCCESS;
    }
}
