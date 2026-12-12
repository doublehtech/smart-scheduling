<?php

namespace App\Console\Commands;

use App\Services\DoiCaService;
use App\Services\XinNghiService;
use Illuminate\Console\Command;

class HetHanYeuCau extends Command
{
    protected $signature = 'yeu-cau:het-han';
    protected $description = 'Tự chuyển đơn xin nghỉ / yêu cầu đổi ca chưa được xử lý sang "Hết hạn" khi ca làm việc đã bắt đầu';

    public function handle(XinNghiService $xinNghi, DoiCaService $doiCa): int
    {
        $nghi = $xinNghi->tuDongHetHanDon();
        $doi = $doiCa->tuDongHetHanYeuCau();
        $this->info("Đã xử lý {$nghi} đơn xin nghỉ và {$doi} yêu cầu đổi ca quá hạn.");
        return self::SUCCESS;
    }
}
