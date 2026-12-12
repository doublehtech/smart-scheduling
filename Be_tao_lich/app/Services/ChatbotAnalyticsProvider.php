<?php

namespace App\Services;

use App\Models\CaMau;
use App\Models\CaTrong;
use App\Models\ChamCong;
use App\Models\DangKyCaTrong;
use App\Models\GiaiTrinhChamCong;
use App\Models\LichLamViec;
use App\Models\NhanVien;
use App\Models\NhuCauCa;
use App\Models\PhanCongCa;
use App\Models\TuanDangKy;
use App\Models\YeuCauDoiCa;
use App\Models\YeuCauNghi;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Báo cáo chỉ đọc cho Trợ lý AI trên MỘT KHOẢNG NGÀY BẤT KỲ (quá khứ, hiện tại, tương lai).
 *
 * Mọi hàm trả về cùng một cấu trúc để mô hình đọc và để backend tự hiển thị khi mô hình lỗi:
 * ['tom_tat' => string, 'chi_so' => [nhãn => giá trị], 'bang' => [['tieu_de','cot','dong','tong_so_dong']]]
 *
 * Quy tắc chấm công dùng chung ChamCongService::doiSoatTrangThai nên số liệu khớp trang Chấm công.
 * Tuyệt đối không đọc lương, tiền thưởng, số điện thoại, địa chỉ.
 */
class ChatbotAnalyticsProvider
{
    private const SO_DONG_TOI_DA = 30;
    private const DA_DUYET = ['APPROVED', 'DA_DUYET'];
    private const CHO_DUYET = ['PENDING', 'CHO_DUYET'];
    private const TU_CHOI = ['REJECTED', 'TU_CHOI', 'DECLINED'];

    private const NHAN_CHAM_CONG = [
        'On-Time' => 'Đúng giờ', 'Late' => 'Đi trễ', 'Early-Departure' => 'Về sớm', 'Absent' => 'Vắng mặt',
        'Missing-Checkout' => 'Thiếu giờ ra', 'On-Leave' => 'Nghỉ phép', 'In-Progress' => 'Đang trong ca', 'Upcoming' => 'Chưa tới giờ',
    ];

    public function __construct(protected ChamCongService $chamCong, protected ChatbotDataProvider $data)
    {
    }

    // ---------------------------------------------------------------- tiện ích

    /** Ngày sớm nhất hệ thống có lịch phân công */
    public function ngayDauDuLieu(): ?string
    {
        $min = PhanCongCa::query()->min('ngay_lam');

        return $min ? substr((string) $min, 0, 10) : null;
    }

    private function ky(string $from, string $to): string
    {
        return $this->data->formatDateRange($from, $to);
    }

    private function ngay($d): string
    {
        return $d ? Carbon::parse($d)->format('d/m/Y') : '';
    }

    private function gio(int|float $phut): float
    {
        return round($phut / 60, 1);
    }

    private function bang(string $tieuDe, array $cot, array $dong): array
    {
        return [
            'tieu_de'      => $tieuDe,
            'cot'          => $cot,
            'dong'         => array_map(
                fn ($r) => array_map(fn ($v) => (string) $v, $r),
                array_slice(array_values($dong), 0, self::SO_DONG_TOI_DA)
            ),
            'tong_so_dong' => count($dong),
        ];
    }

    private function baoCao(string $tomTat, array $chiSo = [], array $bang = []): array
    {
        return [
            'tom_tat' => $tomTat,
            'chi_so'  => $chiSo,
            'bang'    => array_values(array_filter($bang, fn ($b) => $b['tong_so_dong'] > 0)),
        ];
    }

    /** Mọi nhân viên (kể cả đã nghỉ việc, để tra lịch sử), loại tài khoản quản lý */
    private function tatCaNhanVien(): Collection
    {
        return NhanVien::query()
            ->with('roleTag')
            ->whereDoesntHave('taiKhoan', fn ($q) => $q->where('vai_tro', 'MANAGER'))
            ->get()
            ->keyBy('nhan_vien_id');
    }

    /**
     * Tìm nhân viên theo mã hoặc tên (không phân biệt dấu).
     *
     * @return Collection<int, NhanVien> rỗng nếu không thấy, nhiều phần tử nếu trùng tên
     */
    public function timNhanVien(string $tuKhoa): Collection
    {
        $ds = $this->tatCaNhanVien();
        if (preg_match('/(?:nv|mã)\s*0*(\d+)/iu', $tuKhoa, $m)) {
            return $ds->only([(int) $m[1]])->values();
        }

        $chuan = fn (string $s) => trim(preg_replace('/\s+/', ' ', strtolower(Str::ascii($s))));
        $can = $chuan($tuKhoa);
        if ($can === '') {
            return collect();
        }
        $khop = $ds->filter(fn ($nv) => $chuan($nv->ho_ten) === $can);
        if ($khop->isEmpty()) {
            $khop = $ds->filter(fn ($nv) => str_contains(' ' . $chuan($nv->ho_ten) . ' ', " {$can} "));
        }

        return $khop->values();
    }

    /** Ca chính thức trong khoảng ngày, kèm kết quả đối soát chấm công */
    private function doiSoat(string $from, string $to, ?int $nhanVienId = null): Collection
    {
        $staff = $this->tatCaNhanVien();
        $pcs = PhanCongCa::with(['caMau', 'lichLamViec'])
            ->whereBetween('ngay_lam', [$from, $to])
            ->when($nhanVienId, fn ($q) => $q->where('nhan_vien_id', $nhanVienId))
            ->orderBy('ngay_lam')
            ->get()
            ->filter(fn ($pc) => $staff->has($pc->nhan_vien_id) && $this->chamCong->laCaChinhThuc($pc));

        $ids = $pcs->pluck('phan_cong_ca_id');
        $cc = ChamCong::whereIn('phan_cong_ca_id', $ids)->get()->keyBy('phan_cong_ca_id');

        $nghi = YeuCauNghi::whereIn('trang_thai', self::DA_DUYET)
            ->where('tu_ngay', '<=', $to)
            ->where('den_ngay', '>=', $from)
            ->get()
            ->groupBy('nhan_vien_id');

        $cfg = $this->chamCong->layCauHinhChamCong();
        $now = $this->chamCong->gioHienTai();

        return $pcs->map(function ($pc) use ($staff, $cc, $nghi, $cfg, $now) {
            $ngay = substr((string) $pc->ngay_lam, 0, 10);
            $onLeave = strtoupper((string) $pc->trang_thai) === 'ON_LEAVE' || $nghi->get($pc->nhan_vien_id, collect())->contains(
                fn ($l) => substr((string) $l->tu_ngay, 0, 10) <= $ngay && substr((string) $l->den_ngay, 0, 10) >= $ngay
                    && (!$l->ca_mau_id || (int) $l->ca_mau_id === (int) $pc->ca_mau_id)
            );
            $banGhi = $cc->get($pc->phan_cong_ca_id);

            return [
                'nhan_vien_id' => (int) $pc->nhan_vien_id,
                'ho_ten'       => $staff[$pc->nhan_vien_id]->ho_ten,
                'ngay'         => $ngay,
                'ten_ca'       => $pc->caMau->ten_ca ?? 'Ca',
                'gio_vao'      => $banGhi?->gio_vao ? Carbon::parse($banGhi->gio_vao)->format('H:i') : '',
                'gio_ra'       => $banGhi?->gio_ra ? Carbon::parse($banGhi->gio_ra)->format('H:i') : '',
            ] + $this->chamCong->doiSoatTrangThai($pc, $banGhi, $cfg, $now, $onLeave);
        })->values();
    }

    private function demTrangThai(Collection $ca): array
    {
        return [
            'so_ca'      => $ca->count(),
            'di_tre'     => $ca->where('late_minutes', '>', 0)->where('status', '!=', 'Absent')->count(),
            've_som'     => $ca->where('early_minutes', '>', 0)->count(),
            'vang'       => $ca->where('status', 'Absent')->count(),
            'thieu_ra'   => $ca->where('status', 'Missing-Checkout')->count(),
            'nghi_phep'  => $ca->where('status', 'On-Leave')->count(),
            'phut_tre'   => (int) $ca->sum('late_minutes'),
            'gio_lich'   => $this->gio($ca->sum('scheduled_minutes')),
            'gio_thuc'   => $this->gio($ca->sum('actual_minutes')),
        ];
    }

    // ---------------------------------------------------------------- báo cáo

    public function baoCaoChamCong(string $from, string $to, ?int $nhanVienId = null): array
    {
        $ca = $this->doiSoat($from, $to, $nhanVienId);
        if ($ca->isEmpty()) {
            return $this->baoCao("Không có ca làm chính thức nào trong kỳ {$this->ky($from, $to)}.");
        }
        $t = $this->demTrangThai($ca);

        $theoNv = $ca->groupBy('nhan_vien_id')->map(function ($ds) {
            $s = $this->demTrangThai($ds);

            return [$ds->first()['ho_ten'], $s['so_ca'], $s['di_tre'], $s['phut_tre'], $s['ve_som'], $s['vang'], $s['thieu_ra'], $s['gio_thuc']];
        })->sortByDesc(fn ($r) => [$r[2] + $r[4] + $r[5] + $r[6], $r[7]])->values()->all();

        $suCo = $ca->filter(fn ($r) => $r['status'] !== 'Absent' ? ($r['late_minutes'] > 0 || $r['early_minutes'] > 0 || $r['status'] === 'Missing-Checkout') : true)
            ->sortByDesc('ngay')
            ->map(fn ($r) => [
                $this->ngay($r['ngay']), $r['ho_ten'], $r['ten_ca'], self::NHAN_CHAM_CONG[$r['status']] ?? $r['status'],
                $r['gio_vao'], $r['gio_ra'], $r['late_minutes'], $r['early_minutes'],
            ])->values()->all();

        return $this->baoCao(
            "Kỳ {$this->ky($from, $to)}: {$t['so_ca']} ca, đi trễ {$t['di_tre']} lượt, về sớm {$t['ve_som']}, vắng {$t['vang']}, thiếu giờ ra {$t['thieu_ra']}.",
            [
                'Số ca' => $t['so_ca'], 'Đi trễ' => $t['di_tre'], 'Tổng phút trễ' => $t['phut_tre'], 'Về sớm' => $t['ve_som'],
                'Vắng mặt' => $t['vang'], 'Thiếu giờ ra' => $t['thieu_ra'], 'Giờ theo lịch' => $t['gio_lich'], 'Giờ thực tế' => $t['gio_thuc'],
            ],
            [
                $this->bang('Theo nhân viên', ['Nhân viên', 'Số ca', 'Đi trễ', 'Phút trễ', 'Về sớm', 'Vắng', 'Thiếu giờ ra', 'Giờ thực tế'], $theoNv),
                $this->bang('Chi tiết sự cố chấm công (mới nhất trước)', ['Ngày', 'Nhân viên', 'Ca', 'Tình trạng', 'Giờ vào', 'Giờ ra', 'Phút trễ', 'Phút về sớm'], $suCo),
            ]
        );
    }

    /** Số liệu tổng hợp của một kỳ, dùng cho tổng quan và so sánh */
    private function chiSoKy(string $from, string $to, ?Collection $ca = null): array
    {
        $ca ??= $this->doiSoat($from, $to);
        $t = $this->demTrangThai($ca);
        $nghi = YeuCauNghi::where('tu_ngay', '<=', $to)->where('den_ngay', '>=', $from)->get();
        $moc = [$from . ' 00:00:00', $to . ' 23:59:59'];
        $caMo = CaTrong::whereBetween('ngay_lam', [$from, $to])->get();

        return [
            'Số ca phân công'      => $t['so_ca'],
            'Số nhân viên đi làm'  => $ca->pluck('nhan_vien_id')->unique()->count(),
            'Giờ theo lịch'        => $t['gio_lich'],
            'Giờ thực tế'          => $t['gio_thuc'],
            'Lượt đi trễ'          => $t['di_tre'],
            'Lượt về sớm'          => $t['ve_som'],
            'Ca vắng mặt'          => $t['vang'],
            'Ca thiếu giờ ra'      => $t['thieu_ra'],
            'Đơn nghỉ trong kỳ'    => $nghi->count(),
            'Đơn nghỉ đã duyệt'    => $nghi->whereIn('trang_thai', self::DA_DUYET)->count(),
            'Yêu cầu đổi ca'       => YeuCauDoiCa::whereBetween('created_at', $moc)->count(),
            'Ca mở đã tạo'         => $caMo->count(),
            'Ca mở còn thiếu người' => $caMo->where('trang_thai', '!=', 'CANCELLED')->filter(fn ($c) => $c->so_luong_da_nhan < $c->so_luong_can)->count(),
        ];
    }

    public function tongQuanKy(string $from, string $to): array
    {
        $ca = $this->doiSoat($from, $to);
        $chiSo = $this->chiSoKy($from, $to, $ca);

        $soNgay = (int) Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1;
        [$donVi, $khoa] = match (true) {
            $soNgay <= 14 => ['ngày', fn ($d) => Carbon::parse($d)->format('d/m/Y')],
            $soNgay <= 92 => ['tuần', fn ($d) => 'Tuần từ ' . Carbon::parse($d)->startOfWeek(Carbon::MONDAY)->format('d/m/Y')],
            default       => ['tháng', fn ($d) => 'Tháng ' . Carbon::parse($d)->format('m/Y')],
        };

        $xuHuong = $ca->groupBy(fn ($r) => $khoa($r['ngay']))->map(function ($ds, $nhan) {
            $s = $this->demTrangThai($ds);

            return [$nhan, $s['so_ca'], $s['gio_thuc'], $s['di_tre'], $s['vang'], $s['nghi_phep']];
        })->values()->all();

        $tomTat = $ca->isEmpty()
            ? "Kỳ {$this->ky($from, $to)} không có ca làm chính thức nào."
            : "Kỳ {$this->ky($from, $to)}: {$chiSo['Số ca phân công']} ca, {$chiSo['Giờ thực tế']} giờ thực tế, {$chiSo['Lượt đi trễ']} lượt đi trễ, {$chiSo['Ca vắng mặt']} ca vắng.";
        if (($dau = $this->ngayDauDuLieu()) && $from < $dau) {
            $tomTat .= ' Hệ thống chỉ có dữ liệu lịch từ ngày ' . $this->ngay($dau) . '.';
        }

        return $this->baoCao($tomTat, $chiSo, [
            $this->bang("Diễn biến theo {$donVi}", ['Thời gian', 'Số ca', 'Giờ thực tế', 'Đi trễ', 'Vắng', 'Nghỉ phép'], $xuHuong),
        ]);
    }

    public function soSanhKy(string $from1, string $to1, string $from2, string $to2): array
    {
        $a = $this->chiSoKy($from1, $to1);
        $b = $this->chiSoKy($from2, $to2);
        $dong = [];
        foreach ($a as $ten => $v) {
            $lech = round($v - $b[$ten], 1);
            $dong[] = [$ten, $v, $b[$ten], ($lech > 0 ? '+' : '') . $lech];
        }

        return $this->baoCao(
            "So sánh kỳ {$this->ky($from1, $to1)} với kỳ {$this->ky($from2, $to2)}: số ca {$a['Số ca phân công']} so với {$b['Số ca phân công']}, giờ thực tế {$a['Giờ thực tế']} so với {$b['Giờ thực tế']}.",
            [],
            [$this->bang('Đối chiếu hai kỳ', ['Chỉ số', 'Kỳ ' . $this->ky($from1, $to1), 'Kỳ ' . $this->ky($from2, $to2), 'Chênh lệch'], $dong)]
        );
    }

    public function lichSuNhanVien(string $tuKhoa, string $from, string $to): array
    {
        $ds = $this->timNhanVien($tuKhoa);
        if ($ds->isEmpty()) {
            return $this->baoCao("Không tìm thấy nhân viên phù hợp với \"{$tuKhoa}\".");
        }
        if ($ds->count() > 1) {
            return $this->baoCao(
                "Có {$ds->count()} nhân viên khớp \"{$tuKhoa}\", vui lòng nói rõ họ tên hoặc mã.",
                [],
                [$this->bang('Nhân viên trùng khớp', ['Mã NV', 'Họ tên', 'Vị trí'], $ds->map(fn ($n) => [$this->ma($n->nhan_vien_id), $n->ho_ten, $n->roleTag->ten_role ?? ''])->all())]
            );
        }

        $nv = $ds->first();
        $ca = $this->doiSoat($from, $to, $nv->nhan_vien_id);
        $t = $this->demTrangThai($ca);
        $nghi = YeuCauNghi::where('nhan_vien_id', $nv->nhan_vien_id)->where('tu_ngay', '<=', $to)->where('den_ngay', '>=', $from)->orderByDesc('tu_ngay')->get();
        $doiCa = YeuCauDoiCa::where(fn ($q) => $q->where('nguoi_gui_id', $nv->nhan_vien_id)->orWhere('nguoi_nhan_id', $nv->nhan_vien_id))
            ->whereBetween('created_at', [$from . ' 00:00:00', $to . ' 23:59:59'])->count();
        $dangLam = in_array(strtoupper((string) $nv->trang_thai), ['ACTIVE', 'HOAT_DONG'], true);

        return $this->baoCao(
            "{$nv->ho_ten} ({$this->ma($nv->nhan_vien_id)}, {$this->viTri($nv)}" . ($dangLam ? '' : ', đã ngừng hoạt động') . "), kỳ {$this->ky($from, $to)}: {$t['so_ca']} ca, {$t['gio_thuc']} giờ thực tế, đi trễ {$t['di_tre']} lần, vắng {$t['vang']} ca, {$nghi->count()} đơn nghỉ.",
            [
                'Số ca' => $t['so_ca'], 'Giờ theo lịch' => $t['gio_lich'], 'Giờ thực tế' => $t['gio_thuc'], 'Đi trễ' => $t['di_tre'],
                'Về sớm' => $t['ve_som'], 'Vắng mặt' => $t['vang'], 'Thiếu giờ ra' => $t['thieu_ra'], 'Đơn nghỉ' => $nghi->count(), 'Yêu cầu đổi ca' => $doiCa,
            ],
            [
                $this->bang('Các ca trong kỳ (mới nhất trước)', ['Ngày', 'Ca', 'Tình trạng', 'Giờ vào', 'Giờ ra', 'Phút trễ'],
                    $ca->sortByDesc('ngay')->map(fn ($r) => [$this->ngay($r['ngay']), $r['ten_ca'], self::NHAN_CHAM_CONG[$r['status']] ?? $r['status'], $r['gio_vao'], $r['gio_ra'], $r['late_minutes']])->all()),
                $this->bang('Đơn nghỉ', ['Thời gian', 'Lý do', 'Trạng thái'],
                    $nghi->map(fn ($l) => [$this->data->formatDateRange($l->tu_ngay, $l->den_ngay), $this->data->extractHumanReason($l->ly_do), $this->trangThai($l->trang_thai)])->all()),
            ]
        );
    }

    public function lichTheoKhoang(string $from, string $to, ?string $tenCa = null): array
    {
        $staff = $this->tatCaNhanVien();
        $pcs = PhanCongCa::with('caMau')
            ->whereBetween('ngay_lam', [$from, $to])
            ->whereNotIn('trang_thai', ['CANCELLED', 'REJECTED', 'UNFILLED'])
            ->orderBy('ngay_lam')
            ->get()
            ->filter(fn ($pc) => $staff->has($pc->nhan_vien_id))
            ->when($tenCa, fn ($c) => $c->filter(fn ($pc) => str_contains(mb_strtolower((string) $pc->caMau?->ten_ca), mb_strtolower($tenCa))));

        if ($pcs->isEmpty()) {
            return $this->baoCao("Không có lịch phân công trong kỳ {$this->ky($from, $to)}.");
        }

        $theoCa = $pcs->groupBy(fn ($pc) => substr((string) $pc->ngay_lam, 0, 10) . '|' . $pc->ca_mau_id)
            ->sortBy(fn ($ds) => substr((string) $ds->first()->ngay_lam, 0, 10) . ($ds->first()->caMau->gio_bat_dau ?? ''))
            ->map(fn ($ds) => [
                $this->ngay($ds->first()->ngay_lam),
                $ds->first()->caMau->ten_ca ?? 'Ca',
                $ds->count(),
                $ds->map(fn ($pc) => $staff[$pc->nhan_vien_id]->ho_ten)->implode(', '),
            ])->values()->all();

        $theoNv = $pcs->groupBy('nhan_vien_id')
            ->map(fn ($ds, $id) => [$staff[$id]->ho_ten, $ds->count(), $this->gio($ds->sum(fn ($pc) => $pc->caMau->thoi_luong_phut ?? 0))])
            ->sortByDesc(fn ($r) => $r[1])->values()->all();

        // Khoảng dài: bảng theo từng ca bị cắt nên đưa tổng theo nhân viên lên trước
        $bangCa = $this->bang('Lịch theo ngày và ca', ['Ngày', 'Ca', 'Số người', 'Nhân viên'], $theoCa);
        $bangNv = $this->bang('Số ca theo nhân viên', ['Nhân viên', 'Số ca', 'Giờ theo lịch'], $theoNv);

        return $this->baoCao(
            "Kỳ {$this->ky($from, $to)}: {$pcs->count()} lượt phân công cho {$pcs->pluck('nhan_vien_id')->unique()->count()} nhân viên.",
            [],
            count($theoCa) > self::SO_DONG_TOI_DA ? [$bangNv, $bangCa] : [$bangCa, $bangNv]
        );
    }

    /** Đối chiếu nhu cầu nhân sự với phân công theo từng ngày, ca, vị trí */
    public function doPhuNhanSu(string $from, string $to): array
    {
        $nhuCau = NhuCauCa::with(['caMau', 'roleTag'])->whereBetween('ngay_lam', [$from, $to])->orderBy('ngay_lam')->get();
        if ($nhuCau->isEmpty()) {
            return $this->baoCao("Chưa khai báo nhu cầu nhân sự cho kỳ {$this->ky($from, $to)} nên không xác định được thiếu hay đủ người.");
        }

        $staff = $this->tatCaNhanVien();
        $pcs = PhanCongCa::whereBetween('ngay_lam', [$from, $to])
            ->whereNotIn('trang_thai', ['CANCELLED', 'REJECTED', 'UNFILLED', 'ON_LEAVE'])
            ->get();
        $theoNhuCau = $pcs->whereNotNull('nhu_cau_ca_id')->countBy('nhu_cau_ca_id');
        // Phân công không gắn nhu cầu (ví dụ nhận ca mở): ghép theo ngày, ca, vị trí của nhân viên
        $tuDo = $pcs->whereNull('nhu_cau_ca_id')->countBy(
            fn ($pc) => substr((string) $pc->ngay_lam, 0, 10) . '|' . $pc->ca_mau_id . '|' . ($staff->get($pc->nhan_vien_id)->role_tag_id ?? 0)
        )->all();

        $can = 0;
        $co = 0;
        $thieu = [];
        foreach ($nhuCau as $n) {
            $khoa = substr((string) $n->ngay_lam, 0, 10) . '|' . $n->ca_mau_id . '|' . ($n->role_tag_id ?? 0);
            $daCo = (int) ($theoNhuCau[$n->nhu_cau_ca_id] ?? 0);
            $bu = min($tuDo[$khoa] ?? 0, max(0, $n->so_luong_can - $daCo));
            $daCo += $bu;
            if ($bu > 0) {
                $tuDo[$khoa] -= $bu;
            }
            $can += $n->so_luong_can;
            $co += min($daCo, $n->so_luong_can);
            if ($daCo < $n->so_luong_can) {
                $thieu[] = [$this->ngay($n->ngay_lam), $n->caMau->ten_ca ?? 'Ca', $n->roleTag->ten_role ?? 'Tất cả vị trí', $n->so_luong_can, $daCo, $n->so_luong_can - $daCo];
            }
        }
        $tyLe = $can > 0 ? round($co / $can * 100, 1) : 100;

        return $this->baoCao(
            "Kỳ {$this->ky($from, $to)}: cần {$can} lượt, đã xếp {$co} lượt (đạt {$tyLe}%), còn thiếu " . ($can - $co) . ' lượt.',
            ['Lượt cần' => $can, 'Lượt đã xếp' => $co, 'Còn thiếu' => $can - $co, 'Tỷ lệ đáp ứng' => $tyLe . '%'],
            [$this->bang('Ca còn thiếu người', ['Ngày', 'Ca', 'Vị trí', 'Cần', 'Đã xếp', 'Thiếu'], $thieu)]
        );
    }

    public function lichSuCaMo(string $from, string $to): array
    {
        $ds = CaTrong::with(['caMau', 'roleTag'])->whereBetween('ngay_lam', [$from, $to])->orderByDesc('ngay_lam')->get();
        if ($ds->isEmpty()) {
            return $this->baoCao("Không có ca mở nào trong kỳ {$this->ky($from, $to)}.");
        }
        $dangKy = DangKyCaTrong::whereIn('ca_trong_id', $ds->pluck('ca_trong_id'))->get()->groupBy('ca_trong_id');
        $nhan = ['OPEN' => 'Đang mở', 'CLOSED' => 'Đã đóng', 'CANCELLED' => 'Đã hủy'];

        $dong = $ds->map(fn ($c) => [
            $this->ngay($c->ngay_lam), $c->caMau->ten_ca ?? 'Ca', $c->roleTag->ten_role ?? 'Tất cả vị trí',
            $c->so_luong_can, $c->so_luong_da_nhan, $dangKy->get($c->ca_trong_id, collect())->count(), $nhan[$c->trang_thai] ?? $c->trang_thai,
        ])->all();
        $du = $ds->where('trang_thai', '!=', 'CANCELLED')->filter(fn ($c) => $c->so_luong_da_nhan >= $c->so_luong_can)->count();
        $huy = $ds->where('trang_thai', 'CANCELLED')->count();

        return $this->baoCao(
            "Kỳ {$this->ky($from, $to)}: {$ds->count()} ca mở, {$du} ca đủ người, {$huy} ca đã hủy.",
            ['Tổng ca mở' => $ds->count(), 'Đủ người' => $du, 'Chưa đủ người' => $ds->count() - $du - $huy, 'Đã hủy' => $huy],
            [$this->bang('Danh sách ca mở', ['Ngày', 'Ca', 'Vị trí', 'Cần', 'Đã nhận', 'Lượt đăng ký', 'Trạng thái'], $dong)]
        );
    }

    public function thongKeNghiPhep(string $from, string $to): array
    {
        $staff = $this->tatCaNhanVien();
        $ds = YeuCauNghi::where('tu_ngay', '<=', $to)->where('den_ngay', '>=', $from)->orderByDesc('tu_ngay')->get()
            ->filter(fn ($l) => $staff->has($l->nhan_vien_id));
        if ($ds->isEmpty()) {
            return $this->baoCao("Không có đơn xin nghỉ nào trong kỳ {$this->ky($from, $to)}.");
        }

        $theoNv = $ds->groupBy('nhan_vien_id')->map(fn ($g, $id) => [
            $staff[$id]->ho_ten,
            $g->count(),
            $g->whereIn('trang_thai', self::DA_DUYET)->count(),
            $g->whereIn('trang_thai', self::DA_DUYET)->sum(fn ($l) => (int) Carbon::parse($l->tu_ngay)->diffInDays(Carbon::parse($l->den_ngay)) + 1),
        ])->sortByDesc(fn ($r) => [$r[3], $r[1]])->values()->all();

        $chiTiet = $ds->map(fn ($l) => [
            $staff[$l->nhan_vien_id]->ho_ten, $this->data->formatDateRange($l->tu_ngay, $l->den_ngay),
            $this->data->extractHumanReason($l->ly_do), $this->trangThai($l->trang_thai),
        ])->all();

        $duyet = $ds->whereIn('trang_thai', self::DA_DUYET)->count();
        $cho = $ds->whereIn('trang_thai', self::CHO_DUYET)->count();
        $tuChoi = $ds->whereIn('trang_thai', self::TU_CHOI)->count();

        return $this->baoCao(
            "Kỳ {$this->ky($from, $to)}: {$ds->count()} đơn nghỉ ({$duyet} đã duyệt, {$cho} chờ duyệt, {$tuChoi} bị từ chối).",
            ['Tổng đơn' => $ds->count(), 'Đã duyệt' => $duyet, 'Chờ duyệt' => $cho, 'Từ chối' => $tuChoi],
            [
                $this->bang('Theo nhân viên', ['Nhân viên', 'Số đơn', 'Đã duyệt', 'Số ngày đã duyệt'], $theoNv),
                $this->bang('Chi tiết đơn nghỉ', ['Nhân viên', 'Thời gian', 'Lý do', 'Trạng thái'], $chiTiet),
            ]
        );
    }

    public function lichSuDoiCa(string $from, string $to): array
    {
        $ds = YeuCauDoiCa::whereBetween('created_at', [$from . ' 00:00:00', $to . ' 23:59:59'])->orderByDesc('created_at')->get();
        if ($ds->isEmpty()) {
            return $this->baoCao("Không có yêu cầu đổi ca nào được gửi trong kỳ {$this->ky($from, $to)}.");
        }
        $staff = $this->tatCaNhanVien();
        $dong = $ds->map(fn ($y) => [
            $this->ngay($y->created_at), $staff->get($y->nguoi_gui_id)->ho_ten ?? '', $staff->get($y->nguoi_nhan_id)->ho_ten ?? '', $this->trangThai($y->trang_thai),
        ])->all();

        return $this->baoCao(
            "Kỳ {$this->ky($from, $to)}: {$ds->count()} yêu cầu đổi ca.",
            $ds->countBy(fn ($y) => $this->trangThai($y->trang_thai))->all(),
            [$this->bang('Yêu cầu đổi ca', ['Ngày gửi', 'Người gửi', 'Người nhận', 'Trạng thái'], $dong)]
        );
    }

    public function giaiTrinhChamCong(?string $from = null, ?string $to = null): array
    {
        $ds = GiaiTrinhChamCong::query()
            ->with(['phanCongCa.caMau', 'nhanVien'])
            ->when($from && $to, fn ($q) => $q->whereHas('phanCongCa', fn ($p) => $p->whereBetween('ngay_lam', [$from, $to])))
            ->orderByDesc('created_at')
            ->get();
        $ky = $from && $to ? "kỳ {$this->ky($from, $to)}" : 'toàn bộ thời gian';
        if ($ds->isEmpty()) {
            return $this->baoCao("Không có đơn giải trình chấm công nào ({$ky}).");
        }
        $dong = $ds->map(fn ($g) => [
            $g->nhanVien->ho_ten ?? '', $this->ngay($g->phanCongCa?->ngay_lam), $g->phanCongCa?->caMau->ten_ca ?? '', $g->ly_do, $this->trangThai($g->trang_thai),
        ])->all();
        $cho = $ds->whereIn('trang_thai', self::CHO_DUYET)->count();

        return $this->baoCao(
            "Đơn giải trình chấm công ({$ky}): {$ds->count()} đơn, {$cho} đơn chờ duyệt.",
            ['Tổng đơn' => $ds->count(), 'Chờ duyệt' => $cho],
            [$this->bang('Đơn giải trình', ['Nhân viên', 'Ngày làm', 'Ca', 'Lý do', 'Trạng thái'], $dong)]
        );
    }

    /** Những việc đang chờ quản lý xử lý ngay lúc này */
    public function viecCanXuLy(): array
    {
        $homNay = Carbon::now()->toDateString();
        $chiSo = [
            'Đơn nghỉ chờ duyệt'        => YeuCauNghi::whereIn('trang_thai', self::CHO_DUYET)->count(),
            'Đổi ca chờ quản lý duyệt'  => YeuCauDoiCa::where('trang_thai', 'WAITING_MANAGER')->count(),
            'Đăng ký ca mở chờ duyệt'   => DangKyCaTrong::whereIn('trang_thai', self::CHO_DUYET)->count(),
            'Giải trình công chờ duyệt' => GiaiTrinhChamCong::whereIn('trang_thai', self::CHO_DUYET)->count(),
            'Ca mở sắp tới còn thiếu'   => CaTrong::where('trang_thai', 'OPEN')->where('ngay_lam', '>=', $homNay)->count(),
            'Lịch nháp chưa công bố'    => LichLamViec::where('trang_thai', 'DRAFT')->where('den_ngay', '>=', $homNay)->count(),
        ];
        $tong = array_sum($chiSo);

        return $this->baoCao($tong > 0 ? "Có {$tong} mục đang chờ bạn xử lý." : 'Hiện không có việc nào đang chờ xử lý.', $chiSo);
    }

    public function dangKyKhaDungTuan(string $weekMonday): array
    {
        $dau = Carbon::parse($weekMonday)->startOfWeek(Carbon::MONDAY)->toDateString();
        $daGui = TuanDangKy::where('tu_ngay', '<=', $dau)->where('den_ngay', '>=', $dau)->where('trang_thai', 'SUBMITTED')->pluck('nhan_vien_id')->flip();
        $dangLam = $this->tatCaNhanVien()->filter(fn ($n) => in_array(strtoupper((string) $n->trang_thai), ['ACTIVE', 'HOAT_DONG'], true));
        $chua = $dangLam->reject(fn ($n) => $daGui->has($n->nhan_vien_id));
        $ky = $this->ky($dau, Carbon::parse($dau)->addDays(6)->toDateString());

        return $this->baoCao(
            "Tuần {$ky}: " . ($dangLam->count() - $chua->count()) . "/{$dangLam->count()} nhân viên đã gửi đăng ký ca khả dụng.",
            ['Đã gửi' => $dangLam->count() - $chua->count(), 'Chưa gửi' => $chua->count()],
            [$this->bang('Nhân viên chưa gửi đăng ký', ['Mã NV', 'Họ tên', 'Vị trí'], $chua->map(fn ($n) => [$this->ma($n->nhan_vien_id), $n->ho_ten, $this->viTri($n)])->values()->all())]
        );
    }

    public function danhSachCaMau(): array
    {
        $ds = CaMau::orderBy('gio_bat_dau')->get();

        return $this->baoCao("Có {$ds->count()} ca mẫu.", [], [
            $this->bang('Ca mẫu', ['Tên ca', 'Bắt đầu', 'Kết thúc', 'Trạng thái'],
                $ds->map(fn ($c) => [$c->ten_ca, substr((string) $c->gio_bat_dau, 0, 5), substr((string) $c->gio_ket_thuc, 0, 5), $c->trang_thai === 'ACTIVE' ? 'Đang dùng' : 'Tạm ngưng'])->all()),
        ]);
    }

    private function ma(int $id): string
    {
        return 'NV' . str_pad((string) $id, 3, '0', STR_PAD_LEFT);
    }

    private function viTri(NhanVien $nv): string
    {
        return $nv->roleTag->ten_role ?? 'Phục vụ';
    }

    private function trangThai(?string $s): string
    {
        return match (strtoupper((string) $s)) {
            'WAITING_PEER'    => 'Chờ đồng nghiệp',
            'WAITING_MANAGER' => 'Chờ quản lý duyệt',
            'DECLINED'        => 'Đồng nghiệp từ chối',
            'EXPIRED'         => 'Hết hạn',
            default           => $this->data->translateStatus($s),
        };
    }
}
