<?php

namespace Database\Seeders;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeder dữ liệu mẫu chấm công khớp với các trạng thái đối soát:
 * On-Time, Late, Early-Departure, Missing-Checkout, Absent.
 */
class ChamCongSeeder extends Seeder
{
    public function run(): void
    {
        $phanCongs = DB::table('phan_cong_cas')
            ->orderBy('phan_cong_ca_id')
            ->limit(15)
            ->get();

        $caMaus = DB::table('ca_maus')->get()->keyBy('ca_mau_id');
        $fallbackCa = $caMaus->first();

        foreach ($phanCongs as $index => $pc) {
            $stt = $index + 1;
            $ca = $caMaus->get($pc->ca_mau_id) ?? $fallbackCa;
            $gioBatDau = $ca ? substr($ca->gio_bat_dau, 0, 8) : '06:00:00';
            $gioKetThuc = $ca ? substr($ca->gio_ket_thuc, 0, 8) : '12:00:00';

            $start = Carbon::parse($pc->ngay_lam . ' ' . $gioBatDau);
            $end = Carbon::parse($pc->ngay_lam . ' ' . $gioKetThuc);
            if ($end->lte($start)) {
                $end->addDay();
            }

            // Các ca chia theo kịch bản đối soát mẫu
            if (in_array($stt, [4, 8, 12], true)) {
                // Ca vắng mặt (không có bản ghi check-in)
                DB::table('cham_congs')
                    ->where('phan_cong_ca_id', $pc->phan_cong_ca_id)
                    ->delete();
                continue;
            }

            if ($stt % 5 === 0) {
                // Ca quên check-out (Missing-Checkout)
                $gioVao = $start->copy()->addMinutes(2)->format('Y-m-d H:i:s');
                $gioRa = null;
                $viTriVao = 'Trong khu vực (14 m)';
                $viTriRa = null;
                $trangThai = 'Missing-Checkout';
            } elseif ($stt % 3 === 0) {
                // Ca về sớm (Early-Departure)
                $gioVao = $start->copy()->format('Y-m-d H:i:s');
                $gioRa = $end->copy()->subMinutes(20)->format('Y-m-d H:i:s');
                $viTriVao = 'Trong khu vực (10 m)';
                $viTriRa = 'Trong khu vực (12 m)';
                $trangThai = 'Early-Departure';
            } elseif ($stt % 2 === 0) {
                // Ca đi trễ (Late)
                $gioVao = $start->copy()->addMinutes(15)->format('Y-m-d H:i:s');
                $gioRa = $end->copy()->format('Y-m-d H:i:s');
                $viTriVao = 'Trong khu vực (18 m)';
                $viTriRa = 'Trong khu vực (16 m)';
                $trangThai = 'Late';
            } else {
                // Ca đúng giờ (On-Time)
                $gioVao = $start->copy()->addMinutes(2)->format('Y-m-d H:i:s');
                $gioRa = $end->copy()->addMinutes(1)->format('Y-m-d H:i:s');
                $viTriVao = 'Trong khu vực (8 m)';
                $viTriRa = 'Trong khu vực (9 m)';
                $trangThai = 'On-Time';
            }

            DB::table('cham_congs')->updateOrInsert(
                ['phan_cong_ca_id' => $pc->phan_cong_ca_id],
                [
                    'gio_vao'    => $gioVao,
                    'gio_ra'     => $gioRa,
                    'vi_tri_vao' => $viTriVao,
                    'vi_tri_ra'  => $viTriRa,
                    'trang_thai' => $trangThai,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }
}
