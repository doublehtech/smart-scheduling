<?php

namespace App\Services;

use App\Models\NhanVien;
use App\Models\PhanCongCa;
use App\Models\RangBuoc;
use App\Models\TuanDangKy;
use Carbon\Carbon;

/**
 * Nhắc việc định kỳ (gọi bởi lệnh nhac-viec:gui). Mỗi nhắc chỉ gửi 1 lần nhờ khoa_nhac.
 */
class NhacViecService
{
    private const TZ = 'Asia/Ho_Chi_Minh';

    /** Nhắc đăng ký giờ rảnh khi còn <= $gioTruoc giờ tới hạn chót của tuần tới */
    public static function gioRanh(int $gioTruoc = 24): int
    {
        $now = Carbon::now(self::TZ);
        $thuHai = $now->copy()->next(Carbon::MONDAY)->startOfDay();

        $deadlineDay = 'friday';
        $deadlineTime = '23:59';
        $setting = RangBuoc::where('ma_rang_buoc', 'GENERAL_SETTINGS')->first();
        if ($setting && !empty($setting->gia_tri)) {
            $val = is_array($setting->gia_tri) ? $setting->gia_tri : json_decode($setting->gia_tri, true);
            $deadlineDay = $val['availabilityDeadlineDay'] ?? $deadlineDay;
            $deadlineTime = $val['availabilityDeadlineTime'] ?? $deadlineTime;
        }
        $lui = match (strtolower($deadlineDay)) {
            'thursday' => 4, 'saturday' => 2, 'sunday' => 1, default => 3,
        };
        [$h, $m] = array_map('intval', array_pad(explode(':', $deadlineTime), 2, 0));
        $han = $thuHai->copy()->subDays($lui)->setTime($h, $m, 59);

        if ($now->greaterThan($han) || $now->diffInHours($han, false) > $gioTruoc) {
            return 0;
        }

        $daNop = TuanDangKy::where('tu_ngay', $thuHai->toDateString())
            ->whereRaw('UPPER(trang_thai) = ?', ['SUBMITTED'])->pluck('nhan_vien_id');
        $ids = NhanVien::where('trang_thai', 'ACTIVE')->whereNotIn('nhan_vien_id', $daNop)->pluck('nhan_vien_id');

        $tuan = $thuHai->format('d/m') . ' - ' . $thuHai->copy()->addDays(6)->format('d/m');
        foreach ($ids as $id) {
            ThongBaoService::guiChoNhanVien(
                [$id],
                'Sắp hết hạn đăng ký giờ rảnh',
                "Bạn chưa đăng ký giờ rảnh cho tuần {$tuan}. Hạn chót: " . $han->format('H:i d/m/Y') . '.',
                'availability',
                '/employees/availability',
                'avail:' . $thuHai->toDateString()
            );
        }
        return $ids->count();
    }

    /** Nhắc ca sắp bắt đầu trong <= $phutTruoc phút mà chưa chấm công vào */
    public static function caSapBatDau(int $phutTruoc = 60): int
    {
        $now = Carbon::now(self::TZ);
        $dem = 0;

        $ds = PhanCongCa::with('caMau')
            ->whereDate('ngay_lam', $now->toDateString())
            ->whereIn('trang_thai', ['ASSIGNED', 'CONFIRMED'])
            ->whereHas('lichLamViec', fn($q) => $q->whereIn('trang_thai', ['CONFIRMED', 'PUBLISHED', 'DA_XAC_NHAN']))
            ->whereNotIn('phan_cong_ca_id', \App\Models\ChamCong::whereNotNull('gio_vao')->select('phan_cong_ca_id'))
            ->get();

        foreach ($ds as $pc) {
            if (!$pc->caMau) {
                continue;
            }
            $ngay = Carbon::parse($pc->ngay_lam)->toDateString();
            $batDau = Carbon::parse($ngay . ' ' . $pc->caMau->gio_bat_dau, self::TZ);
            $con = $now->diffInMinutes($batDau, false);
            if ($con < 0 || $con > $phutTruoc) {
                continue;
            }
            ThongBaoService::guiChoNhanVien(
                [$pc->nhan_vien_id],
                'Ca làm sắp bắt đầu',
                "Ca {$pc->caMau->ten_ca} bắt đầu lúc " . $batDau->format('H:i') . ' hôm nay. Đừng quên chấm công vào ca.',
                'reminder',
                '/employees/attendance',
                'shift:' . $pc->phan_cong_ca_id
            );
            $dem++;
        }
        return $dem;
    }
}
