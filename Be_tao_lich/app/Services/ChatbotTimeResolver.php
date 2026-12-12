<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Quy đổi cụm thời gian tiếng Việt (có dấu hoặc không dấu) thành khoảng ngày cụ thể:
 * "tuần trước nữa", "3 tuần trước", "tháng 9", "2 tháng gần đây", "thứ 5 tuần rồi",
 * "từ 1/10 đến 15/10", "quý trước", "năm ngoái", "từ trước đến nay"...
 *
 * Mỗi kết quả: ['from' => Y-m-d, 'to' => Y-m-d, 'type' => day|week|month|range|year|all, 'label' => string]
 */
class ChatbotTimeResolver
{
    private const SO_CHU = [
        'muoi hai' => 12, 'muoi mot' => 11, 'muoi' => 10, 'mot' => 1, 'hai' => 2, 'ba' => 3, 'bon' => 4,
        'nam' => 5, 'sau' => 6, 'bay' => 7, 'tam' => 8, 'chin' => 9,
    ];

    private const THU = [
        'hai' => 0, '2' => 0, 'ba' => 1, '3' => 1, 'tu' => 2, '4' => 2, 'nam' => 3, '5' => 3,
        'sau' => 4, '6' => 4, 'bay' => 5, '7' => 5,
    ];

    private string $text = '';
    private Carbon $now;
    private string $goc = '';
    private ?string $ngayDauDuLieu = null;
    private array $ketQua = [];

    /** Chữ thường, bỏ dấu tiếng Việt; giữ "/" và "-" của ngày tháng */
    public function chuanHoa(string $q): string
    {
        $s = strtolower(Str::ascii(mb_strtolower($q, 'UTF-8')));
        $s = preg_replace('/[^a-z0-9\/\-\s]+/', ' ', $s);
        $s = trim(preg_replace('/\s+/', ' ', $s));

        // "sáu tuần trước" -> "6 tuan truoc" (không đụng tới "thứ sáu tuần trước")
        $chu = implode('|', array_keys(self::SO_CHU));
        return preg_replace_callback(
            '/(?<!thu )\b(' . $chu . ')\b(?= (?:tuan|thang|ngay) (?:truoc|qua|gan|vua|roi|nua|toi|sau|lien))/',
            fn ($m) => (string) self::SO_CHU[$m[1]],
            $s
        );
    }

    /** Mọi mốc thời gian có trong câu, theo thứ tự xuất hiện */
    public function phanTich(string $q, ?Carbon $now = null, ?string $ngayDauDuLieu = null): array
    {
        $this->quet($q, $now ?? Carbon::now(), $ngayDauDuLieu);

        return array_values($this->ketQua);
    }

    /** Mốc thời gian chính (xuất hiện đầu tiên) hoặc null nếu câu không nhắc thời gian */
    public function moc(string $q, ?Carbon $now = null, ?string $ngayDauDuLieu = null): ?array
    {
        return $this->phanTich($q, $now, $ngayDauDuLieu)[0] ?? null;
    }

    /** Phần còn lại của câu (đã chuẩn hóa) sau khi bỏ các cụm thời gian */
    public function boThoiGian(string $q, ?Carbon $now = null): string
    {
        $this->quet($q, $now ?? Carbon::now(), null);

        return trim(preg_replace('/\s+/', ' ', str_replace('#', ' ', $this->text)));
    }

    private function quet(string $q, Carbon $now, ?string $ngayDauDuLieu): void
    {
        $this->now = $now->copy()->startOfDay();
        $this->goc = mb_strtolower($q, 'UTF-8') === $q ? $q : $q;
        $this->text = $this->chuanHoa($q);
        $this->ngayDauDuLieu = $ngayDauDuLieu;
        $this->ketQua = [];

        $this->khoangNgayCuThe();
        $this->khoangThang();
        $this->thangCuThe();
        $this->ngayCuThe();
        $this->thuTrongTuan();
        $this->tuanTrongThang();
        $this->tuan();
        $this->ngayTuongDoi();
        $this->thangTuongDoi();
        $this->quyVaNam();
        $this->toanBo();

        ksort($this->ketQua);
    }

    /** Chạy một mẫu, che đoạn đã khớp để mẫu sau không khớp lại */
    private function khop(string $mau, callable $xuLy): void
    {
        if (!preg_match_all($mau, $this->text, $ds, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return;
        }
        foreach ($ds as $m) {
            [$doan, $viTri] = $m[0];
            $kq = $xuLy(array_map(fn ($x) => $x[0], $m));
            if ($kq === null) {
                continue;
            }
            $this->ketQua[$viTri] = $kq;
            $this->text = substr_replace($this->text, str_repeat('#', strlen($doan)), $viTri, strlen($doan));
        }
    }

    private function ketQuaKhoang(Carbon $tu, Carbon $den, string $type, string $ten = ''): array
    {
        if ($tu->gt($den)) {
            [$tu, $den] = [$den, $tu];
        }
        $khoang = $tu->isSameDay($den)
            ? $tu->format('d/m/Y')
            : $tu->format('d/m/Y') . ' đến ' . $den->format('d/m/Y');

        return [
            'from'  => $tu->toDateString(),
            'to'    => $den->toDateString(),
            'type'  => $type,
            'label' => $ten === '' ? ($type === 'day' ? "ngày {$khoang}" : "từ {$khoang}") : "{$ten} ({$khoang})",
        ];
    }

    private function taoNgay(int $d, int $m, int $y): ?Carbon
    {
        return checkdate($m, $d, $y) ? Carbon::create($y, $m, $d)->startOfDay() : null;
    }

    private function tuanLech(int $lech): array
    {
        $t = $this->now->copy()->addWeeks($lech);
        $ten = match (true) {
            $lech === 0  => 'tuần này',
            $lech === -1 => 'tuần trước',
            $lech === -2 => 'tuần trước nữa',
            $lech === 1  => 'tuần tới',
            $lech < 0    => abs($lech) . ' tuần trước',
            default      => "{$lech} tuần nữa",
        };

        return $this->ketQuaKhoang($t->copy()->startOfWeek(Carbon::MONDAY), $t->copy()->endOfWeek(Carbon::SUNDAY)->startOfDay(), 'week', $ten);
    }

    private function thangLech(int $lech): array
    {
        $t = $this->now->copy()->startOfMonth()->addMonthsNoOverflow($lech);
        $ten = match (true) {
            $lech === 0  => 'tháng này',
            $lech === -1 => 'tháng trước',
            $lech === 1  => 'tháng sau',
            default      => 'tháng ' . $t->format('m/Y'),
        };

        return $this->ketQuaKhoang($t, $t->copy()->endOfMonth()->startOfDay(), 'month', $ten);
    }

    /** Năm suy ra khi chỉ nói "tháng M": tháng xa phía trước được hiểu là của năm ngoái */
    private function namCuaThang(int $thang, string $namGhi): int
    {
        if ($namGhi === 'nam ngoai' || $namGhi === 'nam truoc') {
            return $this->now->year - 1;
        }
        if (preg_match('/(20\d{2})/', $namGhi, $m)) {
            return (int) $m[1];
        }

        return $thang > $this->now->month + 1 ? $this->now->year - 1 : $this->now->year;
    }

    private function khoangNgayCuThe(): void
    {
        $ngay = '(?:ngay )?(\d{1,2})[\/\-](\d{1,2})(?:[\/\-](20\d{2}))?';
        $this->khop('/(?:\btu )?\b' . $ngay . ' ?(?:den|toi|-) ?' . $ngay . '\b/', function ($m) {
            $namCuoi = !empty($m[6]) ? (int) $m[6] : (!empty($m[3]) ? (int) $m[3] : $this->now->year);
            $namDau = !empty($m[3]) ? (int) $m[3] : $namCuoi;
            $tu = $this->taoNgay((int) $m[1], (int) $m[2], $namDau);
            $den = $this->taoNgay((int) $m[4], (int) $m[5], $namCuoi);

            return $tu && $den ? $this->ketQuaKhoang($tu, $den, 'range') : null;
        });
    }

    private function khoangThang(): void
    {
        $this->khop('/(?:\btu )?\bthang (\d{1,2}) ?(?:den|toi|-) ?(?:het )?thang (\d{1,2})(?: ?(?:\/|nam )? ?(20\d{2}))?\b/', function ($m) {
            [$a, $b] = [(int) $m[1], (int) $m[2]];
            if ($a < 1 || $a > 12 || $b < 1 || $b > 12) {
                return null;
            }
            $namB = $this->namCuaThang($b, $m[3] ?? '');
            $namA = $a > $b ? $namB - 1 : $namB;

            return $this->ketQuaKhoang(
                Carbon::create($namA, $a, 1),
                Carbon::create($namB, $b, 1)->endOfMonth()->startOfDay(),
                'range',
                "từ tháng {$a} đến tháng {$b}"
            );
        });
    }

    private function thangCuThe(): void
    {
        // "ngay 5 thang 10" là một ngày, không phải cả tháng
        $this->khop('/\bngay (\d{1,2}) thang (\d{1,2})(?: nam (20\d{2}))?\b/', function ($m) {
            $d = $this->taoNgay((int) $m[1], (int) $m[2], $this->namCuaThang((int) $m[2], $m[3] ?? ''));

            return $d ? $this->ketQuaKhoang($d, $d->copy(), 'day') : null;
        });
        $this->khop('/\bngay (\d{1,2}) thang (nay|truoc)\b/', function ($m) {
            $t = $this->now->copy()->startOfMonth()->subMonthsNoOverflow($m[2] === 'truoc' ? 1 : 0);
            $d = $this->taoNgay((int) $m[1], $t->month, $t->year);

            return $d ? $this->ketQuaKhoang($d, $d->copy(), 'day') : null;
        });
        $this->khop('/\btuan (dau|cuoi|thu \d|\d)(?: tien)?(?: cua| trong)? thang (\d{1,2}|nay|truoc)(?: ?(?:\/|nam )? ?(20\d{2}))?\b/', function ($m) {
            return $this->tuanCuaThang($m[1], $m[2], $m[3] ?? '');
        });
        $this->khop('/\bthang (\d{1,2})(?: ?(?:\/|-) ?(20\d{2})| (nam (?:20\d{2}|ngoai|truoc)))?(?![\d\/])(?! (?:truoc|qua|gan|vua|nua))/', function ($m) {
            $thang = (int) $m[1];
            if ($thang < 1 || $thang > 12) {
                return null;
            }
            $nam = $this->namCuaThang($thang, !empty($m[2]) ? $m[2] : ($m[3] ?? ''));
            $t = Carbon::create($nam, $thang, 1);

            return $this->ketQuaKhoang($t, $t->copy()->endOfMonth()->startOfDay(), 'month', "tháng {$thang}/{$nam}");
        });
    }

    /** Tuần đầu / thứ N / cuối của một tháng, tính theo khối 7 ngày */
    private function tuanCuaThang(string $thuTu, string $thang, string $namGhi): ?array
    {
        if ($thang === 'nay' || $thang === 'truoc') {
            $t = $this->now->copy()->startOfMonth()->subMonthsNoOverflow($thang === 'truoc' ? 1 : 0);
        } else {
            if ((int) $thang < 1 || (int) $thang > 12) {
                return null;
            }
            $t = Carbon::create($this->namCuaThang((int) $thang, $namGhi), (int) $thang, 1);
        }

        $cuoiThang = $t->copy()->endOfMonth()->startOfDay();
        if ($thuTu === 'cuoi') {
            return $this->ketQuaKhoang($cuoiThang->copy()->subDays(6), $cuoiThang, 'range', 'tuần cuối tháng ' . $t->format('m/Y'));
        }
        $n = $thuTu === 'dau' ? 1 : (int) preg_replace('/\D/', '', $thuTu);
        $tu = $t->copy()->addDays(($n - 1) * 7);
        if ($n < 1 || $tu->gt($cuoiThang)) {
            return null;
        }
        $den = $tu->copy()->addDays(6);

        return $this->ketQuaKhoang($tu, $den->gt($cuoiThang) ? $cuoiThang : $den, 'range', "tuần {$n} tháng " . $t->format('m/Y'));
    }

    private function ngayCuThe(): void
    {
        $this->khop('/\b(?:ngay )?(\d{1,2})[\/\-](\d{1,2})(?:[\/\-](20\d{2}))?\b/', function ($m) {
            $d = $this->taoNgay((int) $m[1], (int) $m[2], !empty($m[3]) ? (int) $m[3] : $this->namCuaThang((int) $m[2], ''));

            return $d ? $this->ketQuaKhoang($d, $d->copy(), 'day') : null;
        });
    }

    /** Số tuần lệch của một cụm như "tuan truoc nua", "2 tuan truoc", "tuan sau" */
    private const MAU_TUAN = '(?:tuan (?:nay|hien tai)|tuan (?:truoc|roi|vua roi|vua qua|qua|ngoai)(?: (?:nua|truoc))*(?: do)?|tuan kia|\d{1,2} tuan truoc(?: do)?|cach (?:day )?\d{1,2} tuan|\d{1,2} tuan nua|tuan (?:sau|toi|ke tiep)(?: nua)*)';

    private function lechTuan(string $cum): int
    {
        if (preg_match('/(\d{1,2}) tuan nua/', $cum, $m)) {
            return (int) $m[1];
        }
        if (preg_match('/(\d{1,2}) tuan/', $cum, $m)) {
            return -(int) $m[1];
        }
        if ($cum === 'tuan kia') {
            return -2;
        }
        if (preg_match('/^tuan (?:nay|hien tai)/', $cum)) {
            return 0;
        }
        if (preg_match('/^tuan (?:sau|toi|ke tiep)(.*)$/', $cum, $m)) {
            return 1 + substr_count($m[1], 'nua');
        }
        preg_match('/^tuan (?:vua roi|vua qua|truoc|roi|qua|ngoai)(.*)$/', $cum, $m);

        return -1 - preg_match_all('/\b(?:nua|truoc)\b/', $m[1] ?? '');
    }

    private function thuTrongTuan(): void
    {
        $mau = '/\b(?:thu (hai|ba|tu|nam|sau|bay|[2-7])|(chu nhat|cn))(?: (?:cua |trong )?(' . self::MAU_TUAN . '))?\b/';
        $this->khop($mau, function ($m) {
            $cong = !empty($m[1]) ? self::THU[$m[1]] : 6;
            $lech = !empty($m[3]) ? $this->lechTuan($m[3]) : 0;
            $d = $this->now->copy()->addWeeks($lech)->startOfWeek(Carbon::MONDAY)->addDays($cong);
            $ten = $cong === 6 ? 'Chủ nhật' : 'Thứ ' . ($cong + 2);

            return $this->ketQuaKhoang($d, $d->copy(), 'day', $ten);
        });
    }

    private function tuanTrongThang(): void
    {
        $this->khop('/\bcuoi (' . self::MAU_TUAN . ')\b/', function ($m) {
            $t = $this->now->copy()->addWeeks($this->lechTuan($m[1]))->startOfWeek(Carbon::MONDAY);

            return $this->ketQuaKhoang($t->copy()->addDays(5), $t->copy()->addDays(6), 'range', 'cuối tuần');
        });
    }

    private function tuan(): void
    {
        // "3 tuần qua", "mấy tuần gần đây", "trong 2 tuần trước": cả một khoảng tính đến hôm nay
        $this->khop('/\b(?:(\d{1,2}|may|vai) tuan (?:lien tiep )?(?:qua|gan day|gan nhat|vua qua|vua roi|tro lai day)|trong (\d{1,2}) tuan truoc)\b/', function ($m) {
            $so = !empty($m[2]) ? (int) $m[2] : (is_numeric($m[1]) ? (int) $m[1] : 4);
            $so = max(1, min($so, 260));

            return $this->ketQuaKhoang($this->now->copy()->subDays($so * 7 - 1), $this->now->copy(), 'range', "{$so} tuần qua");
        });
        $this->khop('/\b(\d{1,2}) tuan (?:toi|sap toi|tiep theo)\b/', function ($m) {
            $so = max(1, min((int) $m[1], 52));

            return $this->ketQuaKhoang($this->now->copy(), $this->now->copy()->addDays($so * 7 - 1), 'range', "{$so} tuần tới");
        });
        $this->khop('/\b' . self::MAU_TUAN . '\b/', fn ($m) => $this->tuanLech($this->lechTuan($m[0])));
    }

    private function motNgay(int $lech, string $ten): array
    {
        $d = $this->now->copy()->addDays($lech);

        return $this->ketQuaKhoang($d, $d->copy(), 'day', $ten);
    }

    private function ngayTuongDoi(): void
    {
        $this->khop('/\b(\d{1,3}) ngay (?:qua|gan day|gan nhat|vua qua|vua roi|tro lai day)\b/', function ($m) {
            $so = max(1, min((int) $m[1], 999));

            return $this->ketQuaKhoang($this->now->copy()->subDays($so - 1), $this->now->copy(), 'range', "{$so} ngày qua");
        });
        $this->khop('/\b(\d{1,3}) ngay (?:toi|sap toi|tiep theo)\b/', function ($m) {
            $so = max(1, min((int) $m[1], 366));

            return $this->ketQuaKhoang($this->now->copy(), $this->now->copy()->addDays($so - 1), 'range', "{$so} ngày tới");
        });
        $this->khop('/\b(?:(\d{1,3}) ngay truoc|cach (?:day )?(\d{1,3}) ngay)\b/', function ($m) {
            $so = (int) (!empty($m[1]) ? $m[1] : $m[2]);

            return $this->motNgay(-$so, "{$so} ngày trước");
        });
        $this->khop('/\bhom (?:nay)\b|\bbua nay\b/', fn () => $this->motNgay(0, 'hôm nay'));
        $this->khop('/\b(?:hom kia|bua kia)\b/', fn () => $this->motNgay(-2, 'hôm kia'));
        $this->khop('/\b(?:hom qua|bua qua|toi qua|hom truoc|ngay hom truoc)\b/', fn () => $this->motNgay(-1, 'hôm qua'));
        $this->khop('/\b(?:ngay kia|ngay mot)\b/', fn () => $this->motNgay(2, 'ngày kia'));
        $this->khop('/\b(?:ngay mai|sang mai|chieu mai|toi mai)\b/', fn () => $this->motNgay(1, 'ngày mai'));
        // "mai" đứng riêng chỉ là "ngày mai" khi viết thường (viết hoa "Mai" thường là tên người)
        if (preg_match('/(?<![\p{L}])mai(?![\p{L}])/u', $this->goc)) {
            $this->khop('/\bmai\b/', fn () => $this->motNgay(1, 'ngày mai'));
        }
    }

    private function thangTuongDoi(): void
    {
        $this->khop('/\b(?:(\d{1,2}|may|vai) thang (?:lien tiep )?(?:qua|gan day|gan nhat|vua qua|vua roi|tro lai day)|trong (\d{1,2}) thang truoc)\b/', function ($m) {
            $so = !empty($m[2]) ? (int) $m[2] : (is_numeric($m[1]) ? (int) $m[1] : 3);
            $so = max(1, min($so, 60));

            return $this->ketQuaKhoang($this->now->copy()->subMonthsNoOverflow($so)->addDay(), $this->now->copy(), 'range', "{$so} tháng qua");
        });
        $this->khop('/\b(?:(\d{1,2}) thang truoc(?: do)?|cach (?:day )?(\d{1,2}) thang)\b/', fn ($m) => $this->thangLech(-(int) (!empty($m[1]) ? $m[1] : $m[2])));
        $this->khop('/\bthang (?:nay|hien tai)\b/', fn () => $this->thangLech(0));
        $this->khop('/\bthang kia\b/', fn () => $this->thangLech(-2));
        $this->khop('/\bthang (?:truoc|roi|vua roi|vua qua|qua|ngoai)((?: (?:nua|truoc))*)(?: do)?\b/', fn ($m) => $this->thangLech(-1 - preg_match_all('/\b(?:nua|truoc)\b/', $m[1] ?? '')));
        $this->khop('/\bthang (?:sau|toi)\b/', fn () => $this->thangLech(1));
    }

    private function quyVaNam(): void
    {
        $this->khop('/\bquy (nay|truoc|roi|vua roi|[1-4])(?: nam (20\d{2}|ngoai|truoc))?\b/', function ($m) {
            if (is_numeric($m[1])) {
                $nam = $this->namCuaThang(1, !empty($m[2]) ? 'nam ' . $m[2] : '');
                if (($m[2] ?? '') === 'ngoai' || ($m[2] ?? '') === 'truoc') {
                    $nam = $this->now->year - 1;
                }
                $t = Carbon::create($nam, ((int) $m[1] - 1) * 3 + 1, 1);
            } else {
                $t = $this->now->copy()->firstOfQuarter();
                if ($m[1] !== 'nay') {
                    $t->subMonthsNoOverflow(3);
                }
            }

            return $this->ketQuaKhoang($t, $t->copy()->addMonthsNoOverflow(3)->subDay(), 'range', 'quý ' . $t->quarter . '/' . $t->year);
        });

        $this->khop('/\b(?:nam (nay|ngoai|truoc|vua roi|vua qua|20\d{2}))\b/', function ($m) {
            $nam = is_numeric($m[1]) ? (int) $m[1] : ($m[1] === 'nay' ? $this->now->year : $this->now->year - 1);

            return $this->ketQuaKhoang(Carbon::create($nam, 1, 1), Carbon::create($nam, 12, 31), 'year', "năm {$nam}");
        });
    }

    private function toanBo(): void
    {
        $this->khop('/\b(?:tu truoc (?:den|toi) (?:nay|gio)|truoc (?:den|toi) (?:nay|gio)|xua nay|lau nay|tu truoc|truoc day|truoc kia|hoi truoc|toan bo thoi gian|toan thoi gian qua|tat ca thoi gian|toan bo lich su|lich su|tu khi bat dau|tu luc bat dau|tu dau den gio|tu truoc toi gio)\b/', function () {
            $tu = $this->ngayDauDuLieu ? Carbon::parse($this->ngayDauDuLieu) : $this->now->copy()->subYear();

            return $this->ketQuaKhoang($tu->startOfDay(), $this->now->copy(), 'all', 'toàn bộ thời gian có dữ liệu');
        });
        $this->khop('/\b(?:gan day|dao nay|thoi gian qua|thoi gian gan day|vua qua)\b/', fn () => $this->ketQuaKhoang($this->now->copy()->subDays(29), $this->now->copy(), 'range', '30 ngày gần đây'));
    }
}
