<?php

namespace App\Console\Commands;

use App\Models\ChamCong;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Lệnh dọn dẹp ảnh check-in cũ quá số ngày cấu hình trong config/chamcong.php.
 */
class XoaAnhChamCongCu extends Command
{
    protected $signature = 'cham-cong:xoa-anh-cu';

    protected $description = 'Xóa file ảnh check-in quá hạn lưu trữ và đặt anh_vao = null';

    public function handle(): int
    {
        $soNgayGiu = (int) config('chamcong.photo_retention_days', 30);
        $disk = Storage::disk((string) config('chamcong.photo_disk', 'local'));
        $mocThoiGian = Carbon::now('Asia/Ho_Chi_Minh')->subDays($soNgayGiu);

        // Tìm các bản ghi có ảnh quá hạn theo giờ vào (hoặc created_at nếu thiếu giờ vào)
        // Ảnh của ca bị đánh dấu gian lận được giữ lại làm bằng chứng (không tự xóa)
        $records = ChamCong::whereNotNull('anh_vao')
            ->where('gian_lan', false)
            ->where(function ($q) use ($mocThoiGian) {
                $q->where('gio_vao', '<', $mocThoiGian->format('Y-m-d H:i:s'))
                    ->orWhere(function ($q2) use ($mocThoiGian) {
                        $q2->whereNull('gio_vao')
                            ->where('created_at', '<', $mocThoiGian->format('Y-m-d H:i:s'));
                    });
            })
            ->get();

        $dem = 0;
        foreach ($records as $cc) {
            if (!empty($cc->anh_vao) && $disk->exists($cc->anh_vao)) {
                $disk->delete($cc->anh_vao);
            }
            $cc->anh_vao = null;
            $cc->save();
            $dem++;
        }

        $this->info("Đã xử lý {$dem} bản ghi ảnh check-in quá {$soNgayGiu} ngày.");
        return self::SUCCESS;
    }
}
