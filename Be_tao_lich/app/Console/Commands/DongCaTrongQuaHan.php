<?php

namespace App\Console\Commands;

use App\Services\CaTrongService;
use Illuminate\Console\Command;

class DongCaTrongQuaHan extends Command
{
    protected $signature = 'ca-trong:dong-qua-han';
    protected $description = 'Tự đóng các ca trực mở đã quá thời gian mở và lưu vào lịch sử';

    public function handle(CaTrongService $service): int
    {
        $n = $service->tuDongDongCaQuaHan();
        $this->info("Đã đóng {$n} ca trực mở quá hạn.");
        return self::SUCCESS;
    }
}
