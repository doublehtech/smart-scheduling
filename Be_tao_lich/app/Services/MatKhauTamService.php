<?php

namespace App\Services;

use App\Mail\MatKhauTamMail;
use App\Models\TaiKhoan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class MatKhauTamService
{
    /**
     * Đưa email mật khẩu tạm vào hàng đợi. Trả về true nếu đã xếp hàng thành công (gửi thật do queue worker), không bao giờ ném lỗi.
     *
     * @param string $lyDo tao_moi | dat_lai | quen_mat_khau
     */
    public static function gui(TaiKhoan $taiKhoan, string $matKhauTam, string $lyDo = 'tao_moi', ?string $hoTen = null): bool
    {
        if (!$taiKhoan->email) {
            return false;
        }
        try {
            $hoTen = $hoTen ?: ($taiKhoan->nhanVien?->ho_ten ?? $taiKhoan->email);
            Mail::to($taiKhoan->email)->queue(new MatKhauTamMail($hoTen, $taiKhoan->email, $matKhauTam, $lyDo));
            return true;
        } catch (\Throwable $e) {
            Log::warning('Gửi mật khẩu tạm thất bại: ' . $e->getMessage());
            return false;
        }
    }

    /** Sinh mật khẩu tạm 10 ký tự (>= 6 chữ + 3 số, bỏ ký tự dễ nhầm) */
    public static function sinhMatKhau(int $length = 10): string
    {
        $letters = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';
        $numbers = '23456789';
        $pick = function (string $chars, int $n): string {
            $out = '';
            for ($i = 0; $i < $n; $i++) {
                $out .= $chars[random_int(0, strlen($chars) - 1)];
            }
            return $out;
        };
        $combined = $pick($letters, max(6, $length - 3)) . $pick($numbers, 3);
        $arr = str_split($combined);
        for ($i = count($arr) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$arr[$i], $arr[$j]] = [$arr[$j], $arr[$i]];
        }
        return substr(implode('', $arr), 0, $length);
    }
}
