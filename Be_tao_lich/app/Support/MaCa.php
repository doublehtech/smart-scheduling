<?php

namespace App\Support;

use App\Models\CaMau;

/**
 * Mã định danh ca dùng chung cho giao diện (khóa ô lịch "<mã>_<ngày>", màu, nhãn ngắn).
 *
 * Trước đây mã được suy từ tên ca và chỉ có 3 loại (morning / afternoon / evening): ca có tên khác
 * (ví dụ "đêm") bị gán "morning" và bị gộp chung ô với ca sáng. Lớp này:
 *  - phân loại theo tên (sáng / chiều / tối / đêm), nếu tên không rõ thì theo giờ bắt đầu;
 *  - bảo đảm MỖI ca đang hoạt động có một mã KHÔNG TRÙNG: ca đầu tiên (theo giờ bắt đầu) của mỗi loại
 *    dùng mã chuẩn, các ca cùng loại sau đó dùng "shift_<ca_mau_id>".
 */
class MaCa
{
    private const NHAN = ['morning' => 'Sáng', 'afternoon' => 'Chiều', 'evening' => 'Tối', 'night' => 'Đêm'];
    private const MAU = ['morning' => 'blue', 'afternoon' => 'amber', 'evening' => 'indigo', 'night' => 'violet'];

    /** @var array<int, string>|null bộ nhớ đệm trong một request */
    private static ?array $bang = null;

    /** Loại ca theo tên, không rõ thì theo giờ bắt đầu */
    public static function loai(?string $ten, ?string $gioBatDau): string
    {
        $t = mb_strtolower((string) $ten, 'UTF-8');
        if (str_contains($t, 'đêm') || str_contains($t, 'khuya')) return 'night';
        if (str_contains($t, 'tối')) return 'evening';
        if (str_contains($t, 'chiều')) return 'afternoon';
        if (str_contains($t, 'sáng')) return 'morning';

        $h = (int) substr((string) $gioBatDau, 0, 2);
        if ($h >= 21 || $h < 4) return 'night';
        if ($h >= 17) return 'evening';
        if ($h >= 12) return 'afternoon';
        return 'morning';
    }

    /**
     * Bảng mã của các ca đang hoạt động: [ca_mau_id => mã], không trùng nhau.
     */
    public static function bang(bool $taiLai = false): array
    {
        if (self::$bang !== null && !$taiLai) {
            return self::$bang;
        }
        $daDung = [];
        $bang = [];
        foreach (CaMau::where('trang_thai', 'ACTIVE')->orderBy('gio_bat_dau')->orderBy('ca_mau_id')->get() as $cm) {
            $ma = self::loai($cm->ten_ca, $cm->gio_bat_dau);
            if (isset($daDung[$ma])) {
                $ma = 'shift_' . $cm->ca_mau_id;
            }
            $daDung[$ma] = true;
            $bang[(int) $cm->ca_mau_id] = $ma;
        }
        return self::$bang = $bang;
    }

    /** Mã của một ca (ca đã ngừng hoạt động không có trong bảng thì phân loại trực tiếp) */
    public static function cua(?int $caMauId, ?string $ten = null, ?string $gioBatDau = null): string
    {
        $bang = self::bang();
        if ($caMauId !== null && isset($bang[$caMauId])) {
            return $bang[$caMauId];
        }
        return self::loai($ten, $gioBatDau);
    }

    /** Nhãn ngắn: Sáng / Chiều / Tối / Đêm, mã khác dùng tên ca */
    public static function nhanNgan(string $ma, ?string $ten = null): string
    {
        if (isset(self::NHAN[$ma])) {
            return self::NHAN[$ma];
        }
        $ten = trim((string) $ten);
        return preg_replace('/^ca\s+/iu', '', $ten) ?: $ten;
    }

    public static function mau(string $ma): string
    {
        return self::MAU[$ma] ?? 'slate';
    }

    /** Danh sách ca đang hoạt động kèm mã, nhãn, giờ: dùng để dựng các hàng của bảng lịch */
    public static function danhSachCa(): array
    {
        $bang = self::bang();
        return CaMau::where('trang_thai', 'ACTIVE')->orderBy('gio_bat_dau')->orderBy('ca_mau_id')->get()
            ->map(function ($cm) use ($bang) {
                $ma = $bang[(int) $cm->ca_mau_id];
                $bd = substr((string) $cm->gio_bat_dau, 0, 5);
                $kt = substr((string) $cm->gio_ket_thuc, 0, 5);
                return [
                    'ca_mau_id' => (int) $cm->ca_mau_id,
                    'code'      => $ma,
                    'name'      => $cm->ten_ca,
                    'short'     => self::nhanNgan($ma, $cm->ten_ca),
                    'start'     => $bd,
                    'end'       => $kt,
                    'time'      => "{$bd} - {$kt}",
                ];
            })->values()->all();
    }
}
