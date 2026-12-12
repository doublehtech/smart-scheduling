<?php

namespace App\Services;

use App\Models\CaMau;
use App\Models\CaTrong;
use App\Models\ChamCong;
use App\Models\DangKyCaKhaDung;
use App\Models\LichLamViec;
use App\Models\NhanVien;
use App\Models\NhuCauCa;
use App\Models\PhanCongCa;
use App\Models\RangBuoc;
use App\Models\RoleTag;
use App\Models\TaiKhoan;
use App\Models\TuanDangKy;
use App\Models\YeuCauDoiCa;
use App\Models\YeuCauNghi;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ChatbotDataProvider:
 * Cung cấp dữ liệu nghiệp vụ sạch, bảo mật, xác thực 100% từ MySQL
 * Dành riêng cho Agentic Tool-Dispatcher của AI Chatbot Manager.
 */
class ChatbotDataProvider
{
    private ?int $phutAnHan = null;

    /**
     * Truy vấn gốc cho nhân viên STAFF:
     * - Bao gồm 100% nhân viên có vai trò thực tế STAFF
     * - Tuyệt đối LOẠI TRỪ tài khoản MANAGER khỏi thống kê nhân sự
     * - Không bỏ sót các tên đặc biệt
     */
    public function getStaffEmployeesQuery(): Builder
    {
        return NhanVien::query()
            ->where(function ($q) {
                $q->whereHas('taiKhoan', function ($sub) {
                    $sub->where('vai_tro', 'STAFF');
                })->orWhere(function ($sub) {
                    $sub->whereDoesntHave('taiKhoan', function ($tk) {
                        $tk->where('vai_tro', 'MANAGER');
                    });
                });
            })
            ->whereIn('nhan_viens.trang_thai', ['ACTIVE', 'HOAT_DONG']);
    }

    /**
     * Bóc tách lý do thực tế của nhân viên (loại bỏ JSON metadata phía sau dấu ---)
     */
    public function extractHumanReason(?string $rawReason): string
    {
        if ($rawReason === null || trim($rawReason) === '') {
            return 'Không có lý do cụ thể';
        }

        $text = trim($rawReason);

        if (str_contains($text, '---')) {
            $parts = explode('---', $text);
            $clean = trim($parts[0]);
            if ($clean !== '') {
                return $clean;
            }
        }

        if (str_starts_with($text, '{') && str_ends_with($text, '}')) {
            $decoded = json_decode($text, true);
            if (is_array($decoded)) {
                $candidate = $decoded['reason'] ?? $decoded['note'] ?? null;
                if ($candidate && is_string($candidate) && trim($candidate) !== '') {
                    return trim($candidate);
                }
            }
        }

        $text = preg_replace('/\{.*?\}/s', '', $text);
        $text = trim($text);

        return $text !== '' ? $text : 'Xin nghỉ phép';
    }

    /**
     * Dịch trạng thái kỹ thuật sang tiếng Việt thân thiện
     */
    public function translateStatus(?string $status): string
    {
        if ($status === null) {
            return 'Không xác định';
        }

        $map = [
            'APPROVED'     => 'Đã duyệt',
            'CONFIRMED'    => 'Đã xác nhận',
            'DA_DUYET'     => 'Đã duyệt',
            'PENDING'      => 'Chờ duyệt',
            'CHO_DUYET'    => 'Chờ duyệt',
            'REJECTED'     => 'Đã từ chối',
            'TU_CHOI'      => 'Đã từ chối',
            'CANCELLED'    => 'Đã hủy',
            'DA_HUY'       => 'Đã hủy',
            'OPEN'         => 'Đang mở',
            'HOAT_DONG'    => 'Đang hoạt động',
            'ACTIVE'       => 'Đang hoạt động',
            'INACTIVE'     => 'Tạm dừng',
            'TAM_DUNG'     => 'Tạm dừng',
            'FULLTIME'     => 'Toàn thời gian',
            'PARTTIME'     => 'Bán thời gian',
            'HOP_LE'       => 'Hợp lệ',
            'KHONG_HOP_LE' => 'Không hợp lệ',
            'ASSIGNED'     => 'Đã phân công',
            'AVAILABLE'    => 'Khả dụng',
            'UNAVAILABLE'  => 'Không khả dụng',
            'WAITING_PEER'    => 'Chờ đồng nghiệp',
            'WAITING_MANAGER' => 'Chờ quản lý duyệt',
            'DECLINED'        => 'Đồng nghiệp từ chối',
            'EXPIRED'         => 'Hết hạn',
            'ON_LEAVE'        => 'Nghỉ phép',
            'CLOSED'          => 'Đã đóng',
        ];

        $key = strtoupper(trim($status));
        return $map[$key] ?? $status;
    }

    /** Đi trễ theo đúng quy tắc trang Chấm công: vào sau giờ bắt đầu quá thời gian ân hạn */
    private function laTre(object $r): bool
    {
        if (empty($r->gio_vao) || empty($r->gio_bat_dau) || !empty($r->gian_lan)) {
            return false;
        }
        $this->phutAnHan ??= RangBuoc::gracePeriodMin();
        $batDau = Carbon::parse(substr((string) $r->ngay_lam, 0, 10) . ' ' . $r->gio_bat_dau);

        return Carbon::parse($r->gio_vao)->gt($batDau->addMinutes($this->phutAnHan));
    }

    public function formatDate(?string $date): string
    {
        if (!$date) return '';
        try {
            return Carbon::parse($date)->format('d/m/Y');
        } catch (\Throwable) {
            return $date;
        }
    }

    public function formatDateRange(?string $from, ?string $to): string
    {
        $f = $this->formatDate($from);
        $t = $this->formatDate($to);

        if ($f === '' && $t === '') return '';
        if ($f === '' || $f === $t) return $t ?: $f;
        if ($t === '') return $f;

        return "{$f} - {$t}";
    }

    // =========================================================================
    // NHÓM 1: EMPLOYEE DATA PROVIDERS
    // =========================================================================

    public function getStaffList(?string $status = 'ACTIVE', int $limit = 50): array
    {
        $query = $this->getStaffEmployeesQuery()
            ->leftJoin('role_tags', 'nhan_viens.role_tag_id', '=', 'role_tags.role_tag_id')
            ->select([
                'nhan_viens.nhan_vien_id',
                'nhan_viens.ho_ten',
                'nhan_viens.loai_hop_dong',
                'nhan_viens.trang_thai',
                'role_tags.ten_role as vi_tri',
            ])
            ->orderBy('nhan_viens.ho_ten', 'asc');

        $rows = $query->limit($limit)->get();

        $result = [];
        foreach ($rows as $r) {
            $result[] = [
                'nhan_vien_id'  => $r->nhan_vien_id,
                'ma_nv'         => 'NV' . str_pad($r->nhan_vien_id, 3, '0', STR_PAD_LEFT),
                'ho_ten'        => $r->ho_ten,
                'vi_tri'        => $r->vi_tri ?? 'Phục vụ',
                'loai_hop_dong' => $this->translateStatus($r->loai_hop_dong),
                'trang_thai'    => $this->translateStatus($r->trang_thai),
            ];
        }

        return $result;
    }

    public function findStaffByNameOrCode(string $queryStr): ?array
    {
        $queryClean = trim($queryStr);
        if ($queryClean === '') return null;

        $normalized = mb_strtolower($queryClean, 'UTF-8');

        $staffId = null;
        if (preg_match('/(?:nv\s*0*|mã\s*)(\d+)/iu', $queryClean, $m)) {
            $staffId = (int)$m[1];
        }

        $query = $this->getStaffEmployeesQuery()
            ->leftJoin('role_tags', 'nhan_viens.role_tag_id', '=', 'role_tags.role_tag_id')
            ->select([
                'nhan_viens.nhan_vien_id',
                'nhan_viens.ho_ten',
                'nhan_viens.loai_hop_dong',
                'nhan_viens.trang_thai',
                'role_tags.ten_role as vi_tri',
            ]);

        if ($staffId !== null) {
            $query->where('nhan_viens.nhan_vien_id', $staffId);
        } else {
            $query->where(function ($sub) use ($queryClean, $normalized) {
                $sub->where('nhan_viens.ho_ten', 'LIKE', '%' . $queryClean . '%')
                    ->orWhereRaw('LOWER(nhan_viens.ho_ten) LIKE ?', ['%' . $normalized . '%']);
            });
        }

        $row = $query->first();
        if (!$row) return null;

        return [
            'nhan_vien_id'  => $row->nhan_vien_id,
            'ma_nv'         => 'NV' . str_pad($row->nhan_vien_id, 3, '0', STR_PAD_LEFT),
            'ho_ten'        => $row->ho_ten,
            'vi_tri'        => $row->vi_tri ?? 'Phục vụ',
            'loai_hop_dong' => $this->translateStatus($row->loai_hop_dong),
            'trang_thai'    => $this->translateStatus($row->trang_thai),
        ];
    }

    public function getStaffWorkProfile(int $nhanVienId, ?string $fromDate = null, ?string $toDate = null): ?array
    {
        $now = Carbon::now();
        $start = $fromDate ?: $now->copy()->startOfWeek()->toDateString();
        $end = $toDate ?: $now->copy()->endOfWeek()->toDateString();

        $staff = $this->findStaffByNameOrCode("NV{$nhanVienId}");
        if (!$staff) return null;

        $shifts = $this->getStaffSchedule($nhanVienId, $start, $end);

        $driver = DB::connection()->getDriverName();
        $hoursRaw = $driver === 'sqlite'
            ? 'ROUND(SUM((strftime("%s", cham_congs.gio_ra) - strftime("%s", cham_congs.gio_vao)) / 3600.0), 1) as tong_gio'
            : 'ROUND(SUM(TIMESTAMPDIFF(MINUTE, cham_congs.gio_vao, cham_congs.gio_ra) / 60), 1) as tong_gio';

        $attStats = DB::table('cham_congs')
            ->join('phan_cong_cas', 'cham_congs.phan_cong_ca_id', '=', 'phan_cong_cas.phan_cong_ca_id')
            ->where('phan_cong_cas.nhan_vien_id', $nhanVienId)
            ->whereBetween('phan_cong_cas.ngay_lam', [$start, $end])
            ->whereNotNull('cham_congs.gio_vao')
            ->whereNotNull('cham_congs.gio_ra')
            ->select([
                DB::raw('COUNT(cham_congs.cham_cong_id) as so_ca'),
                DB::raw($hoursRaw)
            ])
            ->first();

        $lateCount = DB::table('cham_congs')
            ->join('phan_cong_cas', 'cham_congs.phan_cong_ca_id', '=', 'phan_cong_cas.phan_cong_ca_id')
            ->join('ca_maus', 'phan_cong_cas.ca_mau_id', '=', 'ca_maus.ca_mau_id')
            ->where('phan_cong_cas.nhan_vien_id', $nhanVienId)
            ->whereBetween('phan_cong_cas.ngay_lam', [$start, $end])
            ->whereNotNull('cham_congs.gio_vao')
            ->select(['cham_congs.gio_vao', 'cham_congs.gian_lan', 'phan_cong_cas.ngay_lam', 'ca_maus.gio_bat_dau'])
            ->get()
            ->filter(fn ($r) => $this->laTre($r))
            ->count();

        $leaves = YeuCauNghi::where('nhan_vien_id', $nhanVienId)
            ->where('tu_ngay', '<=', $end)
            ->where('den_ngay', '>=', $start)
            ->get();

        $leaveData = [];
        foreach ($leaves as $lv) {
            $leaveData[] = [
                'thoi_gian'  => $this->formatDateRange($lv->tu_ngay, $lv->den_ngay),
                'ly_do'      => $this->extractHumanReason($lv->ly_do),
                'trang_thai' => $this->translateStatus($lv->trang_thai),
            ];
        }

        return [
            'staff'            => $staff,
            'thoi_gian'        => $this->formatDateRange($start, $end),
            'tong_ca_lich'     => count($shifts),
            'ca_lam'           => $shifts,
            'so_ca_cham_cong'  => (int)($attStats->so_ca ?? 0),
            'tong_gio_thuc_te' => (float)($attStats->tong_gio ?? 0.0),
            'so_lan_tre'       => $lateCount,
            'don_nghi'         => $leaveData,
        ];
    }

    // =========================================================================
    // NHÓM 2: SCHEDULE PROVIDERS
    // =========================================================================

    public function getScheduleByDate(string $date, ?string $shiftName = null): array
    {
        $query = PhanCongCa::query()
            ->join('nhan_viens', 'phan_cong_cas.nhan_vien_id', '=', 'nhan_viens.nhan_vien_id')
            ->leftJoin('tai_khoans', 'nhan_viens.tai_khoan_id', '=', 'tai_khoans.tai_khoan_id')
            ->join('ca_maus', 'phan_cong_cas.ca_mau_id', '=', 'ca_maus.ca_mau_id')
            ->leftJoin('role_tags', 'nhan_viens.role_tag_id', '=', 'role_tags.role_tag_id')
            ->where(function ($q) {
                $q->where('tai_khoans.vai_tro', 'STAFF')
                  ->orWhereNull('tai_khoans.vai_tro');
            })
            ->where(function ($q) {
                $q->where('tai_khoans.vai_tro', '!=', 'MANAGER')
                  ->orWhereNull('tai_khoans.vai_tro');
            })
            ->where('phan_cong_cas.ngay_lam', $date)
            ->select([
                'phan_cong_cas.phan_cong_ca_id',
                'nhan_viens.nhan_vien_id',
                'nhan_viens.ho_ten',
                'role_tags.ten_role as vi_tri',
                'phan_cong_cas.ngay_lam',
                'ca_maus.ten_ca',
                'ca_maus.gio_bat_dau',
                'ca_maus.gio_ket_thuc',
                'phan_cong_cas.trang_thai'
            ]);

        if (!empty($shiftName)) {
            $query->where('ca_maus.ten_ca', 'LIKE', '%' . $shiftName . '%');
        }

        $shifts = $query->orderBy('ca_maus.gio_bat_dau', 'asc')->get();

        $result = [];
        foreach ($shifts as $s) {
            $result[] = [
                'nhan_vien_id' => $s->nhan_vien_id,
                'ma_nv'        => 'NV' . str_pad($s->nhan_vien_id, 3, '0', STR_PAD_LEFT),
                'ho_ten'       => $s->ho_ten,
                'vi_tri'       => $s->vi_tri ?? 'Phục vụ',
                'ngay_lam'     => $this->formatDate($s->ngay_lam),
                'ten_ca'       => $s->ten_ca,
                'thoi_gian'    => $s->gio_bat_dau . ' - ' . $s->gio_ket_thuc,
                'trang_thai'   => $this->translateStatus($s->trang_thai),
            ];
        }

        return $result;
    }

    public function getStaffSchedule(int $nhanVienId, string $fromDate, string $toDate): array
    {
        $shifts = PhanCongCa::query()
            ->join('ca_maus', 'phan_cong_cas.ca_mau_id', '=', 'ca_maus.ca_mau_id')
            ->where('phan_cong_cas.nhan_vien_id', $nhanVienId)
            ->whereBetween('phan_cong_cas.ngay_lam', [$fromDate, $toDate])
            ->select([
                'phan_cong_cas.phan_cong_ca_id',
                'phan_cong_cas.ngay_lam',
                'ca_maus.ten_ca',
                'ca_maus.gio_bat_dau',
                'ca_maus.gio_ket_thuc',
                'phan_cong_cas.trang_thai',
            ])
            ->orderBy('phan_cong_cas.ngay_lam', 'asc')
            ->orderBy('ca_maus.gio_bat_dau', 'asc')
            ->get();

        $result = [];
        foreach ($shifts as $s) {
            $dayOfWeek = Carbon::parse($s->ngay_lam)->locale('vi')->dayName;
            $result[] = [
                'ngay_lam'   => $this->formatDate($s->ngay_lam),
                'thu'        => ucfirst($dayOfWeek),
                'ten_ca'     => $s->ten_ca,
                'thoi_gian'  => $s->gio_bat_dau . ' - ' . $s->gio_ket_thuc,
                'trang_thai' => $this->translateStatus($s->trang_thai),
            ];
        }

        return $result;
    }

    public function getUnassignedStaff(string $weekMonday): array
    {
        $startOfWeek = Carbon::parse($weekMonday)->startOfWeek()->toDateString();
        $endOfWeek = Carbon::parse($weekMonday)->endOfWeek()->toDateString();

        $assignedStaffIds = PhanCongCa::query()
            ->whereBetween('ngay_lam', [$startOfWeek, $endOfWeek])
            ->pluck('nhan_vien_id')
            ->unique()
            ->toArray();

        $unassigned = $this->getStaffEmployeesQuery()
            ->leftJoin('role_tags', 'nhan_viens.role_tag_id', '=', 'role_tags.role_tag_id')
            ->whereNotIn('nhan_viens.nhan_vien_id', $assignedStaffIds)
            ->select([
                'nhan_viens.nhan_vien_id',
                'nhan_viens.ho_ten',
                'nhan_viens.loai_hop_dong',
                'role_tags.ten_role as vi_tri',
            ])
            ->orderBy('nhan_viens.ho_ten', 'asc')
            ->get();

        $result = [];
        foreach ($unassigned as $u) {
            $result[] = [
                'ma_nv'         => 'NV' . str_pad($u->nhan_vien_id, 3, '0', STR_PAD_LEFT),
                'ho_ten'        => $u->ho_ten,
                'vi_tri'        => $u->vi_tri ?? 'Phục vụ',
                'loai_hop_dong' => $this->translateStatus($u->loai_hop_dong),
                'tinh_trang'    => 'Chưa có ca trong tuần',
            ];
        }

        return $result;
    }

    public function compareWeeklySchedules(string $week1Monday, string $week2Monday): array
    {
        $w1Start = Carbon::parse($week1Monday)->startOfWeek()->toDateString();
        $w1End = Carbon::parse($week1Monday)->endOfWeek()->toDateString();

        $w2Start = Carbon::parse($week2Monday)->startOfWeek()->toDateString();
        $w2End = Carbon::parse($week2Monday)->endOfWeek()->toDateString();

        $w1Shifts = PhanCongCa::whereBetween('ngay_lam', [$w1Start, $w1End])->count();
        $w1StaffCount = PhanCongCa::whereBetween('ngay_lam', [$w1Start, $w1End])->distinct('nhan_vien_id')->count('nhan_vien_id');
        $w1OpenShifts = CaTrong::whereBetween('ngay_lam', [$w1Start, $w1End])->whereIn('trang_thai', ['OPEN', 'CHO_DUYET'])->count();

        $w2Shifts = PhanCongCa::whereBetween('ngay_lam', [$w2Start, $w2End])->count();
        $w2StaffCount = PhanCongCa::whereBetween('ngay_lam', [$w2Start, $w2End])->distinct('nhan_vien_id')->count('nhan_vien_id');
        $w2OpenShifts = CaTrong::whereBetween('ngay_lam', [$w2Start, $w2End])->whereIn('trang_thai', ['OPEN', 'CHO_DUYET'])->count();

        return [
            'week1' => [
                'range'       => $this->formatDateRange($w1Start, $w1End),
                'tong_ca'     => $w1Shifts,
                'so_nhan_su'  => $w1StaffCount,
                'so_ca_trong' => $w1OpenShifts,
            ],
            'week2' => [
                'range'       => $this->formatDateRange($w2Start, $w2End),
                'tong_ca'     => $w2Shifts,
                'so_nhan_su'  => $w2StaffCount,
                'so_ca_trong' => $w2OpenShifts,
            ],
            'chenh_lech' => [
                'tong_ca'     => $w1Shifts - $w2Shifts,
                'so_nhan_su'  => $w1StaffCount - $w2StaffCount,
                'so_ca_trong' => $w1OpenShifts - $w2OpenShifts,
            ]
        ];
    }

    public function getScheduleExplanationConstraints(): array
    {
        $constraints = RangBuoc::whereIn('ma_rang_buoc', [
            'MIN_REST_HOURS', 'MAX_SHIFTS_PER_DAY', 'MAX_HOURS_PER_DAY',
            'MAX_HOURS_PER_WEEK', 'NO_NIGHT_TO_MORNING', 'MAX_CONSECUTIVE_DAYS',
            'NO_SHIFT_ON_APPROVED_LEAVE', 'MATCH_ROLE_TAG', 'FAIR_WORKING_HOURS'
        ])->get();

        $result = [];
        foreach ($constraints as $c) {
            $val = $c->gia_tri;
            $enabled = is_array($val) ? ($val['enabled'] ?? true) : true;
            $detailVal = is_array($val) && isset($val['value']) ? ": {$val['value']}" : '';

            $result[] = [
                'ma'        => $c->ma_rang_buoc,
                'ten'       => $c->ten_rang_buoc,
                'loai'      => $c->loai_rang_buoc === 'HARD' ? 'Bắt buộc (Hard Constraint)' : 'Tối ưu (Soft Constraint)',
                'trang_thai'=> $enabled ? 'Đang kích hoạt' . $detailVal : 'Đang tắt',
            ];
        }

        return $result;
    }

    // =========================================================================
    // NHÓM 3: OPEN SHIFT PROVIDERS
    // =========================================================================

    public function getOpenShifts(string $fromDate, string $toDate, bool $onlyUnclaimed = false): array
    {
        $query = CaTrong::query()
            ->leftJoin('ca_maus', 'ca_trongs.ca_mau_id', '=', 'ca_maus.ca_mau_id')
            ->leftJoin('role_tags', 'ca_trongs.role_tag_id', '=', 'role_tags.role_tag_id')
            ->whereBetween('ca_trongs.ngay_lam', [$fromDate, $toDate])
            ->whereIn('ca_trongs.trang_thai', ['OPEN', 'CHO_DUYET'])
            ->select([
                'ca_trongs.ca_trong_id',
                'ca_trongs.ngay_lam',
                'ca_maus.ten_ca',
                'ca_maus.gio_bat_dau',
                'ca_maus.gio_ket_thuc',
                'role_tags.ten_role as vi_tri',
                'ca_trongs.so_luong_can',
                'ca_trongs.so_luong_da_nhan',
                'ca_trongs.trang_thai',
                'ca_trongs.han_dang_ky'
            ]);

        if ($onlyUnclaimed) {
            $query->where('ca_trongs.so_luong_da_nhan', 0);
        }

        $rows = $query->orderBy('ca_trongs.ngay_lam', 'asc')->get();

        $result = [];
        foreach ($rows as $os) {
            $conThieu = max(0, (int)$os->so_luong_can - (int)$os->so_luong_da_nhan);
            $result[] = [
                'ca_trong_id' => $os->ca_trong_id,
                'ngay_lam'    => $this->formatDate($os->ngay_lam),
                'ten_ca'      => $os->ten_ca ?? 'Ca trực',
                'thoi_gian'   => ($os->gio_bat_dau && $os->gio_ket_thuc) ? ($os->gio_bat_dau . ' - ' . $os->gio_ket_thuc) : 'Theo quy định',
                'vi_tri'      => $os->vi_tri ?? 'Tất cả vị trí',
                'can'         => (int)$os->so_luong_can,
                'da_nhan'     => (int)$os->so_luong_da_nhan,
                'con_thieu'   => $conThieu,
                'con_thieu_label' => "Thiếu {$conThieu} người",
                'han_dang_ky' => $os->han_dang_ky ? $this->formatDate($os->han_dang_ky) : 'Không giới hạn',
                'trang_thai'  => $this->translateStatus($os->trang_thai),
            ];
        }

        return $result;
    }

    // =========================================================================
    // NHÓM 4: AVAILABILITY PROVIDERS
    // =========================================================================

    public function getAvailabilityByDay(int $dayOfWeek, ?int $shiftId = null, ?string $weekMonday = null): array
    {
        $query = DangKyCaKhaDung::query()
            ->join('tuan_dang_kis', 'dang_ky_ca_kha_dungs.tuan_dang_ky_id', '=', 'tuan_dang_kis.tuan_dang_ky_id')
            ->join('nhan_viens', 'tuan_dang_kis.nhan_vien_id', '=', 'nhan_viens.nhan_vien_id')
            ->leftJoin('tai_khoans', 'nhan_viens.tai_khoan_id', '=', 'tai_khoans.tai_khoan_id')
            ->join('ca_maus', 'dang_ky_ca_kha_dungs.ca_mau_id', '=', 'ca_maus.ca_mau_id')
            ->leftJoin('role_tags', 'nhan_viens.role_tag_id', '=', 'role_tags.role_tag_id')
            ->where(function ($q) {
                $q->where('tai_khoans.vai_tro', 'STAFF')
                  ->orWhereNull('tai_khoans.vai_tro');
            })
            ->where(function ($q) {
                $q->where('tai_khoans.vai_tro', '!=', 'MANAGER')
                  ->orWhereNull('tai_khoans.vai_tro');
            })
            ->where('dang_ky_ca_kha_dungs.trang_thai', 'AVAILABLE')
            ->select([
                'nhan_viens.nhan_vien_id',
                'nhan_viens.ho_ten',
                'role_tags.ten_role as vi_tri',
                'ca_maus.ca_mau_id',
                'ca_maus.ten_ca',
                'ca_maus.gio_bat_dau',
                'ca_maus.gio_ket_thuc',
                'dang_ky_ca_kha_dungs.thu_trong_tuan',
                'dang_ky_ca_kha_dungs.trang_thai',
            ]);

        if ($dayOfWeek === 1 || $dayOfWeek === 8) {
            $query->whereIn('dang_ky_ca_kha_dungs.thu_trong_tuan', [1, 8]);
        } else {
            $query->where('dang_ky_ca_kha_dungs.thu_trong_tuan', $dayOfWeek);
        }

        if ($shiftId) {
            $query->where('ca_maus.ca_mau_id', $shiftId);
        }

        if ($weekMonday) {
            $startOfWeek = Carbon::parse($weekMonday)->startOfWeek()->toDateString();
            $query->where('tuan_dang_kis.tu_ngay', '<=', $startOfWeek)
                  ->where('tuan_dang_kis.den_ngay', '>=', $startOfWeek);
        }

        $rows = $query->orderBy('nhan_viens.ho_ten', 'asc')->get();

        $result = [];
        foreach ($rows as $r) {
            $thuLabel = 'Chủ nhật';
            if ($r->thu_trong_tuan == 7) {
                $thuLabel = 'Thứ Bảy';
            } elseif ($r->thu_trong_tuan >= 2 && $r->thu_trong_tuan <= 6) {
                $thuLabel = 'Thứ ' . $r->thu_trong_tuan;
            }

            $result[] = [
                'ma_nv'      => 'NV' . str_pad($r->nhan_vien_id, 3, '0', STR_PAD_LEFT),
                'ho_ten'     => $r->ho_ten,
                'vi_tri'     => $r->vi_tri ?? 'Phục vụ',
                'thu'        => $thuLabel,
                'ca'         => "{$r->ten_ca} ({$r->gio_bat_dau} - {$r->gio_ket_thuc})",
                'trang_thai' => $this->translateStatus($r->trang_thai),
            ];
        }

        return $result;
    }

    // =========================================================================
    // NHÓM 5: LEAVE & EXCHANGE PROVIDERS
    // =========================================================================

    public function getActiveLeavesOnDate(string $date): array
    {
        $rows = YeuCauNghi::query()
            ->join('nhan_viens', 'yeu_cau_nghis.nhan_vien_id', '=', 'nhan_viens.nhan_vien_id')
            ->leftJoin('tai_khoans', 'nhan_viens.tai_khoan_id', '=', 'tai_khoans.tai_khoan_id')
            ->leftJoin('role_tags', 'nhan_viens.role_tag_id', '=', 'role_tags.role_tag_id')
            ->where(function ($q) {
                $q->where('tai_khoans.vai_tro', 'STAFF')
                  ->orWhereNull('tai_khoans.vai_tro');
            })
            ->where(function ($q) {
                $q->where('tai_khoans.vai_tro', '!=', 'MANAGER')
                  ->orWhereNull('tai_khoans.vai_tro');
            })
            ->where('yeu_cau_nghis.tu_ngay', '<=', $date)
            ->where('yeu_cau_nghis.den_ngay', '>=', $date)
            ->select([
                'yeu_cau_nghis.yeu_cau_nghi_id',
                'nhan_viens.nhan_vien_id',
                'nhan_viens.ho_ten',
                'role_tags.ten_role as vi_tri',
                'yeu_cau_nghis.tu_ngay',
                'yeu_cau_nghis.den_ngay',
                'yeu_cau_nghis.ly_do',
                'yeu_cau_nghis.trang_thai'
            ])
            ->get();

        $result = [];
        foreach ($rows as $r) {
            $result[] = [
                'ma_don'     => 'LV-' . $r->yeu_cau_nghi_id,
                'ho_ten'     => $r->ho_ten,
                'vi_tri'     => $r->vi_tri ?? 'Phục vụ',
                'thoi_gian'  => $this->formatDateRange($r->tu_ngay, $r->den_ngay),
                'ly_do'      => $this->extractHumanReason($r->ly_do),
                'trang_thai' => $this->translateStatus($r->trang_thai),
            ];
        }

        return $result;
    }

    public function getLeavesByRange(string $fromDate, string $toDate): array
    {
        $rows = YeuCauNghi::query()
            ->join('nhan_viens', 'yeu_cau_nghis.nhan_vien_id', '=', 'nhan_viens.nhan_vien_id')
            ->leftJoin('tai_khoans', 'nhan_viens.tai_khoan_id', '=', 'tai_khoans.tai_khoan_id')
            ->leftJoin('role_tags', 'nhan_viens.role_tag_id', '=', 'role_tags.role_tag_id')
            ->where(function ($q) {
                $q->where('tai_khoans.vai_tro', 'STAFF')
                  ->orWhereNull('tai_khoans.vai_tro');
            })
            ->where(function ($q) {
                $q->where('tai_khoans.vai_tro', '!=', 'MANAGER')
                  ->orWhereNull('tai_khoans.vai_tro');
            })
            ->where('tu_ngay', '<=', $toDate)
            ->where('den_ngay', '>=', $fromDate)
            ->select([
                'yeu_cau_nghis.yeu_cau_nghi_id',
                'nhan_viens.nhan_vien_id',
                'nhan_viens.ho_ten',
                'role_tags.ten_role as vi_tri',
                'yeu_cau_nghis.tu_ngay',
                'yeu_cau_nghis.den_ngay',
                'yeu_cau_nghis.ly_do',
                'yeu_cau_nghis.trang_thai'
            ])
            ->orderBy('tu_ngay', 'desc')
            ->limit(30)
            ->get();

        $result = [];
        foreach ($rows as $r) {
            $result[] = [
                'ma_don'     => 'LV-' . $r->yeu_cau_nghi_id,
                'ho_ten'     => $r->ho_ten,
                'vi_tri'     => $r->vi_tri ?? 'Phục vụ',
                'thoi_gian'  => $this->formatDateRange($r->tu_ngay, $r->den_ngay),
                'ly_do'      => $this->extractHumanReason($r->ly_do),
                'trang_thai' => $this->translateStatus($r->trang_thai),
            ];
        }

        return $result;
    }

    public function getPendingLeaves(): array
    {
        $rows = YeuCauNghi::query()
            ->join('nhan_viens', 'yeu_cau_nghis.nhan_vien_id', '=', 'nhan_viens.nhan_vien_id')
            ->leftJoin('tai_khoans', 'nhan_viens.tai_khoan_id', '=', 'tai_khoans.tai_khoan_id')
            ->leftJoin('role_tags', 'nhan_viens.role_tag_id', '=', 'role_tags.role_tag_id')
            ->where(function ($q) {
                $q->where('tai_khoans.vai_tro', 'STAFF')
                  ->orWhereNull('tai_khoans.vai_tro');
            })
            ->where(function ($q) {
                $q->where('tai_khoans.vai_tro', '!=', 'MANAGER')
                  ->orWhereNull('tai_khoans.vai_tro');
            })
            ->whereIn('yeu_cau_nghis.trang_thai', ['PENDING', 'CHO_DUYET'])
            ->select([
                'yeu_cau_nghis.yeu_cau_nghi_id',
                'nhan_viens.ho_ten',
                'role_tags.ten_role as vi_tri',
                'yeu_cau_nghis.tu_ngay',
                'yeu_cau_nghis.den_ngay',
                'yeu_cau_nghis.ly_do',
                'yeu_cau_nghis.trang_thai',
                'yeu_cau_nghis.created_at'
            ])
            ->orderBy('yeu_cau_nghis.created_at', 'desc')
            ->limit(25)
            ->get();

        $result = [];
        foreach ($rows as $item) {
            $result[] = [
                'ma_don'     => 'LV-' . $item->yeu_cau_nghi_id,
                'ho_ten'     => $item->ho_ten,
                'vi_tri'     => $item->vi_tri ?? 'Phục vụ',
                'thoi_gian'  => $this->formatDateRange($item->tu_ngay, $item->den_ngay),
                'ly_do'      => $this->extractHumanReason($item->ly_do),
                'trang_thai' => $this->translateStatus($item->trang_thai),
            ];
        }

        return $result;
    }

    public function getShiftExchanges(?string $status = null): array
    {
        $query = YeuCauDoiCa::query()
            ->join('nhan_viens as sender', 'yeu_cau_doi_cas.nguoi_gui_id', '=', 'sender.nhan_vien_id')
            ->join('nhan_viens as receiver', 'yeu_cau_doi_cas.nguoi_nhan_id', '=', 'receiver.nhan_vien_id')
            ->leftJoin('phan_cong_cas as pc_gui', 'yeu_cau_doi_cas.ca_gui_id', '=', 'pc_gui.phan_cong_ca_id')
            ->leftJoin('ca_maus as cm_gui', 'pc_gui.ca_mau_id', '=', 'cm_gui.ca_mau_id')
            ->leftJoin('phan_cong_cas as pc_nhan', 'yeu_cau_doi_cas.ca_nhan_id', '=', 'pc_nhan.phan_cong_ca_id')
            ->leftJoin('ca_maus as cm_nhan', 'pc_nhan.ca_mau_id', '=', 'cm_nhan.ca_mau_id')
            ->select([
                'yeu_cau_doi_cas.doi_ca_id',
                'sender.ho_ten as nguoi_gui',
                'receiver.ho_ten as nguoi_nhan',
                'cm_gui.ten_ca as ca_gui',
                'pc_gui.ngay_lam as ngay_gui',
                'cm_nhan.ten_ca as ca_nhan',
                'pc_nhan.ngay_lam as ngay_nhan',
                'yeu_cau_doi_cas.ly_do',
                'yeu_cau_doi_cas.trang_thai'
            ]);

        if ($status) {
            $status = strtoupper($status);
            $query->whereIn('yeu_cau_doi_cas.trang_thai', in_array($status, ['PENDING', 'CHO_DUYET'], true)
                ? ['PENDING', 'CHO_DUYET', 'WAITING_PEER', 'WAITING_MANAGER']
                : [$status]);
        }

        $rows = $query->orderBy('yeu_cau_doi_cas.created_at', 'desc')->limit(20)->get();

        $result = [];
        foreach ($rows as $r) {
            $result[] = [
                'ma_doi_ca'  => 'EX-' . $r->doi_ca_id,
                'nguoi_gui'  => $r->nguoi_gui,
                'ca_gui'     => "{$r->ca_gui} ({$this->formatDate($r->ngay_gui)})",
                'nguoi_nhan' => $r->nguoi_nhan,
                'ca_nhan'    => "{$r->ca_nhan} ({$this->formatDate($r->ngay_nhan)})",
                'ly_do'      => $r->ly_do ?? 'Đổi ca cá nhân',
                'trang_thai' => $this->translateStatus($r->trang_thai),
            ];
        }

        return $result;
    }

    // =========================================================================
    // NHÓM 6: ATTENDANCE PROVIDERS
    // =========================================================================

    public function getAttendanceMetrics(string $fromDate, string $toDate, ?int $nhanVienId = null): array
    {
        $query = DB::table('cham_congs')
            ->join('phan_cong_cas', 'cham_congs.phan_cong_ca_id', '=', 'phan_cong_cas.phan_cong_ca_id')
            ->join('nhan_viens', 'phan_cong_cas.nhan_vien_id', '=', 'nhan_viens.nhan_vien_id')
            ->leftJoin('tai_khoans', 'nhan_viens.tai_khoan_id', '=', 'tai_khoans.tai_khoan_id')
            ->leftJoin('role_tags', 'nhan_viens.role_tag_id', '=', 'role_tags.role_tag_id')
            ->where(function ($q) {
                $q->where('tai_khoans.vai_tro', 'STAFF')
                  ->orWhereNull('tai_khoans.vai_tro');
            })
            ->where(function ($q) {
                $q->where('tai_khoans.vai_tro', '!=', 'MANAGER')
                  ->orWhereNull('tai_khoans.vai_tro');
            })
            ->whereBetween('phan_cong_cas.ngay_lam', [$fromDate, $toDate])
            ->whereNotNull('cham_congs.gio_vao')
            ->whereNotNull('cham_congs.gio_ra');

        if ($nhanVienId) {
            $query->where('nhan_viens.nhan_vien_id', $nhanVienId);
        }

        $driver = DB::connection()->getDriverName();
        $hoursRaw = $driver === 'sqlite'
            ? 'ROUND(SUM((strftime("%s", cham_congs.gio_ra) - strftime("%s", cham_congs.gio_vao)) / 3600.0), 1) as tong_gio_thuc_te'
            : 'ROUND(SUM(TIMESTAMPDIFF(MINUTE, cham_congs.gio_vao, cham_congs.gio_ra) / 60), 1) as tong_gio_thuc_te';

        $rows = $query->select([
                'nhan_viens.nhan_vien_id',
                'nhan_viens.ho_ten',
                'role_tags.ten_role as vi_tri',
                DB::raw('COUNT(cham_congs.cham_cong_id) as so_ca_cham_cong'),
                DB::raw($hoursRaw)
            ])
            ->groupBy('nhan_viens.nhan_vien_id', 'nhan_viens.ho_ten', 'role_tags.ten_role')
            ->orderBy('tong_gio_thuc_te', 'desc')
            ->limit(30)
            ->get();

        $result = [];
        foreach ($rows as $r) {
            $result[] = [
                'nhan_vien_id' => $r->nhan_vien_id,
                'ma_nv'        => 'NV' . str_pad($r->nhan_vien_id, 3, '0', STR_PAD_LEFT),
                'ho_ten'       => $r->ho_ten,
                'vi_tri'       => $r->vi_tri ?? 'Phục vụ',
                'so_ca'        => (int)$r->so_ca_cham_cong,
                'tong_gio'     => (float)$r->tong_gio_thuc_te,
            ];
        }

        return $result;
    }

    public function getTopLateStaff(string $fromDate, string $toDate, int $limit = 5): array
    {
        $rows = DB::table('cham_congs')
            ->join('phan_cong_cas', 'cham_congs.phan_cong_ca_id', '=', 'phan_cong_cas.phan_cong_ca_id')
            ->join('ca_maus', 'phan_cong_cas.ca_mau_id', '=', 'ca_maus.ca_mau_id')
            ->join('nhan_viens', 'phan_cong_cas.nhan_vien_id', '=', 'nhan_viens.nhan_vien_id')
            ->leftJoin('tai_khoans', 'nhan_viens.tai_khoan_id', '=', 'tai_khoans.tai_khoan_id')
            ->leftJoin('role_tags', 'nhan_viens.role_tag_id', '=', 'role_tags.role_tag_id')
            ->where(function ($q) {
                $q->where('tai_khoans.vai_tro', 'STAFF')
                  ->orWhereNull('tai_khoans.vai_tro');
            })
            ->where(function ($q) {
                $q->where('tai_khoans.vai_tro', '!=', 'MANAGER')
                  ->orWhereNull('tai_khoans.vai_tro');
            })
            ->whereBetween('phan_cong_cas.ngay_lam', [$fromDate, $toDate])
            ->whereNotNull('cham_congs.gio_vao')
            ->select([
                'nhan_viens.nhan_vien_id',
                'nhan_viens.ho_ten',
                'role_tags.ten_role as vi_tri',
                'cham_congs.gio_vao',
                'cham_congs.gian_lan',
                'phan_cong_cas.ngay_lam',
                'ca_maus.gio_bat_dau',
            ])
            ->get()
            ->filter(fn ($r) => $this->laTre($r))
            ->groupBy('nhan_vien_id')
            ->map(function ($ds) {
                $r = $ds->first();
                $r->so_lan_tre = $ds->count();
                return $r;
            })
            ->sortByDesc('so_lan_tre')
            ->take($limit);

        $result = [];
        foreach ($rows as $r) {
            $result[] = [
                'ma_nv'      => 'NV' . str_pad($r->nhan_vien_id, 3, '0', STR_PAD_LEFT),
                'ho_ten'     => $r->ho_ten,
                'vi_tri'     => $r->vi_tri ?? 'Phục vụ',
                'so_lan_tre' => (int)$r->so_lan_tre,
            ];
        }

        return $result;
    }

    public function getDetailedLateAttendance(string $fromDate, string $toDate): array
    {
        $rows = ChamCong::query()
            ->join('phan_cong_cas', 'cham_congs.phan_cong_ca_id', '=', 'phan_cong_cas.phan_cong_ca_id')
            ->join('nhan_viens', 'phan_cong_cas.nhan_vien_id', '=', 'nhan_viens.nhan_vien_id')
            ->join('ca_maus', 'phan_cong_cas.ca_mau_id', '=', 'ca_maus.ca_mau_id')
            ->leftJoin('tai_khoans', 'nhan_viens.tai_khoan_id', '=', 'tai_khoans.tai_khoan_id')
            ->leftJoin('role_tags', 'nhan_viens.role_tag_id', '=', 'role_tags.role_tag_id')
            ->where(function ($q) {
                $q->where('tai_khoans.vai_tro', 'STAFF')
                  ->orWhereNull('tai_khoans.vai_tro');
            })
            ->where(function ($q) {
                $q->where('tai_khoans.vai_tro', '!=', 'MANAGER')
                  ->orWhereNull('tai_khoans.vai_tro');
            })
            ->whereBetween('phan_cong_cas.ngay_lam', [$fromDate, $toDate])
            ->whereNotNull('cham_congs.gio_vao')
            ->select([
                'cham_congs.gian_lan',
                'cham_congs.cham_cong_id',
                'nhan_viens.ho_ten',
                'role_tags.ten_role as vi_tri',
                'phan_cong_cas.ngay_lam',
                'ca_maus.ten_ca',
                'ca_maus.gio_bat_dau',
                'ca_maus.gio_ket_thuc',
                'cham_congs.gio_vao',
                'cham_congs.gio_ra',
                'cham_congs.trang_thai'
            ])
            ->orderBy('phan_cong_cas.ngay_lam', 'desc')
            ->get()
            ->filter(fn ($r) => $this->laTre($r));

        $result = [];
        foreach ($rows as $row) {
            $soPhutTre = 0;
            if ($row->gio_vao && $row->gio_bat_dau) {
                $inTime = Carbon::parse($row->gio_vao);
                $startTime = Carbon::parse($row->ngay_lam . ' ' . $row->gio_bat_dau);
                if ($inTime->greaterThan($startTime)) {
                    $soPhutTre = abs((int) $inTime->diffInMinutes($startTime));
                }
            }

            $result[] = [
                'ho_ten'       => $row->ho_ten,
                'vi_tri'       => $row->vi_tri ?? 'Nhân viên',
                'ngay_lam'     => $this->formatDate($row->ngay_lam),
                'ten_ca'       => $row->ten_ca,
                'gio_quy_dinh' => $row->gio_bat_dau . ' - ' . $row->gio_ket_thuc,
                'gio_vao'      => $row->gio_vao ? Carbon::parse($row->gio_vao)->format('H:i:s') : 'Chưa vào',
                'gio_ra'       => $row->gio_ra ? Carbon::parse($row->gio_ra)->format('H:i:s') : 'Chưa ghi nhận',
                'so_phut_tre'  => $soPhutTre > 0 ? "Trễ {$soPhutTre} phút" : 'Đúng giờ',
            ];
        }

        return $result;
    }

    public function getTodayAttendanceSummary(string $date): array
    {
        $records = ChamCong::query()
            ->join('phan_cong_cas', 'cham_congs.phan_cong_ca_id', '=', 'phan_cong_cas.phan_cong_ca_id')
            ->join('nhan_viens', 'phan_cong_cas.nhan_vien_id', '=', 'nhan_viens.nhan_vien_id')
            ->join('ca_maus', 'phan_cong_cas.ca_mau_id', '=', 'ca_maus.ca_mau_id')
            ->leftJoin('tai_khoans', 'nhan_viens.tai_khoan_id', '=', 'tai_khoans.tai_khoan_id')
            ->leftJoin('role_tags', 'nhan_viens.role_tag_id', '=', 'role_tags.role_tag_id')
            ->where(function ($q) {
                $q->where('tai_khoans.vai_tro', 'STAFF')
                  ->orWhereNull('tai_khoans.vai_tro');
            })
            ->where(function ($q) {
                $q->where('tai_khoans.vai_tro', '!=', 'MANAGER')
                  ->orWhereNull('tai_khoans.vai_tro');
            })
            ->where('phan_cong_cas.ngay_lam', $date)
            ->select([
                'cham_congs.cham_cong_id',
                'nhan_viens.ho_ten',
                'role_tags.ten_role as vi_tri',
                'ca_maus.ten_ca',
                'ca_maus.gio_bat_dau',
                'phan_cong_cas.ngay_lam',
                'cham_congs.gian_lan',
                'cham_congs.gio_vao',
                'cham_congs.gio_ra',
                'cham_congs.trang_thai'
            ])
            ->get();

        $totalCount = $records->count();
        $completedCount = 0;
        $missingOutCount = 0;
        $onTimeCount = 0;
        $lateCount = 0;

        $list = [];
        foreach ($records as $r) {
            $hasIn = !empty($r->gio_vao);
            $hasOut = !empty($r->gio_ra);
            $isLate = false;

            if ($hasIn && $hasOut) $completedCount++;
            if ($hasIn && !$hasOut) $missingOutCount++;

            if ($hasIn && !empty($r->gio_bat_dau)) {
                if ($this->laTre($r)) {
                    $isLate = true;
                    $lateCount++;
                } else {
                    $onTimeCount++;
                }
            }

            $list[] = [
                'ho_ten'     => $r->ho_ten,
                'vi_tri'     => $r->vi_tri ?? 'Phục vụ',
                'ten_ca'     => $r->ten_ca,
                'gio_vao'    => $r->gio_vao ? Carbon::parse($r->gio_vao)->format('H:i:s') : 'Chưa vào',
                'gio_ra'     => $r->gio_ra ? Carbon::parse($r->gio_ra)->format('H:i:s') : 'Chưa ra',
                'tinh_trang' => $isLate ? 'Đi trễ' : 'Đúng giờ',
            ];
        }

        return [
            'ngay'       => $this->formatDate($date),
            'tong_so'    => $totalCount,
            'hoan_thanh' => $completedCount,
            'thieu_ra'   => $missingOutCount,
            'dung_gio'   => $onTimeCount,
            'di_tre'     => $lateCount,
            'danh_sach'  => $list,
        ];
    }

    // =========================================================================
    // NHÓM 7: WORKFORCE ANALYSIS & MULTI-DOMAIN DIAGNOSTICS
    // =========================================================================

    public function getDailyShortageDiagnostic(string $date): array
    {
        $demands = NhuCauCa::query()
            ->join('ca_maus', 'nhu_cau_cas.ca_mau_id', '=', 'ca_maus.ca_mau_id')
            ->leftJoin('role_tags', 'nhu_cau_cas.role_tag_id', '=', 'role_tags.role_tag_id')
            ->where('nhu_cau_cas.ngay_lam', $date)
            ->select([
                'nhu_cau_cas.nhu_cau_ca_id',
                'nhu_cau_cas.ca_mau_id',
                'nhu_cau_cas.role_tag_id',
                'ca_maus.ten_ca',
                'ca_maus.gio_bat_dau',
                'ca_maus.gio_ket_thuc',
                'role_tags.ten_role as vi_tri',
                'nhu_cau_cas.so_luong_can'
            ])
            ->get();

        $assignments = PhanCongCa::query()
            ->join('nhan_viens', 'phan_cong_cas.nhan_vien_id', '=', 'nhan_viens.nhan_vien_id')
            ->where('phan_cong_cas.ngay_lam', $date)
            ->whereNotIn('phan_cong_cas.trang_thai', ['CANCELLED', 'REJECTED', 'UNFILLED', 'ON_LEAVE'])
            ->select(['phan_cong_cas.ca_mau_id', 'nhan_viens.role_tag_id'])
            ->get();

        $leaves = $this->getActiveLeavesOnDate($date);
        $openShifts = $this->getOpenShifts($date, $date);

        $shortageList = [];
        $totalDeficit = 0;

        foreach ($demands as $d) {
            $assigned = $assignments->where('ca_mau_id', $d->ca_mau_id)
                ->when($d->role_tag_id, fn ($c) => $c->where('role_tag_id', $d->role_tag_id))
                ->count();
            $deficit = max(0, (int)$d->so_luong_can - $assigned);

            if ($deficit > 0) {
                $totalDeficit += $deficit;
                $shortageList[] = [
                    'ten_ca'    => $d->ten_ca,
                    'thoi_gian' => "{$d->gio_bat_dau} - {$d->gio_ket_thuc}",
                    'vi_tri'    => $d->vi_tri ?? 'Tất cả vị trí',
                    'nhu_cau'   => (int)$d->so_luong_can,
                    'da_co'     => $assigned,
                    'con_thieu' => $deficit,
                ];
            }
        }

        $rootCauses = [];
        if (count($leaves) > 0) {
            $rootCauses[] = 'Có ' . count($leaves) . ' nhân viên đang nghỉ phép hợp lệ trong ngày.';
        }
        if ($totalDeficit > 0 && count($openShifts) > 0) {
            $rootCauses[] = 'Hệ thống đã mở ' . count($openShifts) . ' ca trực mở nhưng chưa có nhân viên đăng ký nhận đủ.';
        }
        if (empty($rootCauses) && $totalDeficit > 0) {
            $rootCauses[] = 'Số lượng nhân viên đăng ký khả dụng (Available) cho khung giờ này không đủ đáp ứng định biên nhu cầu.';
        }

        return [
            'ngay'            => $this->formatDate($date),
            'tong_thieu'      => $totalDeficit,
            'ca_thieu'        => $shortageList,
            'nhan_vien_nghi'  => $leaves,
            'ca_mo'           => $openShifts,
            'nguyen_nhan_chinh' => $rootCauses,
        ];
    }

    public function getWeeklyWorkforceReport(string $startDate, string $endDate, string $periodLabel = ''): array
    {
        $label = $periodLabel ?: "từ {$this->formatDate($startDate)} đến {$this->formatDate($endDate)}";

        $totalStaff = $this->getStaffEmployeesQuery()->count();

        $shiftsAssigned = PhanCongCa::query()
            ->join('nhan_viens', 'phan_cong_cas.nhan_vien_id', '=', 'nhan_viens.nhan_vien_id')
            ->leftJoin('tai_khoans', 'nhan_viens.tai_khoan_id', '=', 'tai_khoans.tai_khoan_id')
            ->where(function ($q) {
                $q->where('tai_khoans.vai_tro', 'STAFF')
                  ->orWhereNull('tai_khoans.vai_tro');
            })
            ->where(function ($q) {
                $q->where('tai_khoans.vai_tro', '!=', 'MANAGER')
                  ->orWhereNull('tai_khoans.vai_tro');
            })
            ->whereBetween('phan_cong_cas.ngay_lam', [$startDate, $endDate])
            ->count();

        $shortageShifts = CaTrong::query()
            ->whereBetween('ca_trongs.ngay_lam', [$startDate, $endDate])
            ->whereIn('ca_trongs.trang_thai', ['OPEN', 'CHO_DUYET'])
            ->count();

        $attendances = ChamCong::query()
            ->join('phan_cong_cas', 'cham_congs.phan_cong_ca_id', '=', 'phan_cong_cas.phan_cong_ca_id')
            ->join('ca_maus', 'phan_cong_cas.ca_mau_id', '=', 'ca_maus.ca_mau_id')
            ->join('nhan_viens', 'phan_cong_cas.nhan_vien_id', '=', 'nhan_viens.nhan_vien_id')
            ->leftJoin('tai_khoans', 'nhan_viens.tai_khoan_id', '=', 'tai_khoans.tai_khoan_id')
            ->where(function ($q) {
                $q->where('tai_khoans.vai_tro', 'STAFF')
                  ->orWhereNull('tai_khoans.vai_tro');
            })
            ->where(function ($q) {
                $q->where('tai_khoans.vai_tro', '!=', 'MANAGER')
                  ->orWhereNull('tai_khoans.vai_tro');
            })
            ->whereBetween('phan_cong_cas.ngay_lam', [$startDate, $endDate])
            ->whereNotNull('cham_congs.gio_vao')
            ->select([
                'cham_congs.gio_vao',
                'cham_congs.gian_lan',
                'phan_cong_cas.ngay_lam',
                'ca_maus.gio_bat_dau',
            ])
            ->get();

        $totalAttCount = $attendances->count();
        $onTimeCount = 0;
        foreach ($attendances as $att) {
            if (!$this->laTre($att)) {
                $onTimeCount++;
            }
        }
        $punctualityRate = $totalAttCount > 0 ? round(($onTimeCount / $totalAttCount) * 100, 1) : 100.0;

        $chartData = [];
        $startCarbon = Carbon::parse($startDate);
        $endCarbon = Carbon::parse($endDate);

        $curr = $startCarbon->copy();
        while ($curr->lte($endCarbon)) {
            $dayStr = $curr->toDateString();
            $dayName = $curr->locale('vi')->dayName;

            $assignedCount = PhanCongCa::query()
                ->join('nhan_viens', 'phan_cong_cas.nhan_vien_id', '=', 'nhan_viens.nhan_vien_id')
                ->leftJoin('tai_khoans', 'nhan_viens.tai_khoan_id', '=', 'tai_khoans.tai_khoan_id')
                ->where(function ($q) {
                    $q->where('tai_khoans.vai_tro', 'STAFF')
                      ->orWhereNull('tai_khoans.vai_tro');
                })
                ->where(function ($q) {
                    $q->where('tai_khoans.vai_tro', '!=', 'MANAGER')
                      ->orWhereNull('tai_khoans.vai_tro');
                })
                ->where('phan_cong_cas.ngay_lam', $dayStr)
                ->count();

            $dayLabel = ucfirst($dayName) . ' (' . $curr->format('d/m') . ')';

            $chartData[] = [
                'day'    => $dayLabel,
                'shifts' => $assignedCount,
                'name'   => $dayLabel,
                'value'  => $assignedCount,
            ];

            $curr->addDay();
        }

        $driver = DB::connection()->getDriverName();
        $hoursRaw = $driver === 'sqlite'
            ? 'ROUND(SUM((strftime("%s", cham_congs.gio_ra) - strftime("%s", cham_congs.gio_vao)) / 3600.0), 1) as tong_gio_thuc_te'
            : 'ROUND(SUM(TIMESTAMPDIFF(MINUTE, cham_congs.gio_vao, cham_congs.gio_ra) / 60), 1) as tong_gio_thuc_te';

        $topStaffRows = DB::table('cham_congs')
            ->join('phan_cong_cas', 'cham_congs.phan_cong_ca_id', '=', 'phan_cong_cas.phan_cong_ca_id')
            ->join('nhan_viens', 'phan_cong_cas.nhan_vien_id', '=', 'nhan_viens.nhan_vien_id')
            ->leftJoin('tai_khoans', 'nhan_viens.tai_khoan_id', '=', 'tai_khoans.tai_khoan_id')
            ->leftJoin('role_tags', 'nhan_viens.role_tag_id', '=', 'role_tags.role_tag_id')
            ->where(function ($q) {
                $q->where('tai_khoans.vai_tro', 'STAFF')
                  ->orWhereNull('tai_khoans.vai_tro');
            })
            ->where(function ($q) {
                $q->where('tai_khoans.vai_tro', '!=', 'MANAGER')
                  ->orWhereNull('tai_khoans.vai_tro');
            })
            ->whereBetween('phan_cong_cas.ngay_lam', [$startDate, $endDate])
            ->whereNotNull('cham_congs.gio_vao')
            ->whereNotNull('cham_congs.gio_ra')
            ->select([
                'nhan_viens.nhan_vien_id',
                'nhan_viens.ho_ten',
                'role_tags.ten_role as vi_tri',
                DB::raw('COUNT(cham_congs.cham_cong_id) as so_ca_cham_cong'),
                DB::raw($hoursRaw)
            ])
            ->groupBy('nhan_viens.nhan_vien_id', 'nhan_viens.ho_ten', 'role_tags.ten_role')
            ->orderBy('tong_gio_thuc_te', 'desc')
            ->limit(5)
            ->get();

        $topStaffList = [];
        foreach ($topStaffRows as $row) {
            $topStaffList[] = [
                'ma_nv'    => 'NV' . str_pad($row->nhan_vien_id, 3, '0', STR_PAD_LEFT),
                'ho_ten'   => $row->ho_ten,
                'vi_tri'   => $row->vi_tri ?? 'Phục vụ',
                'so_ca'    => (int)$row->so_ca_cham_cong,
                'tong_gio' => (float)$row->tong_gio_thuc_te,
            ];
        }

        return [
            'period'           => $label,
            'start_date'       => $startDate,
            'end_date'         => $endDate,
            'total_staff'      => $totalStaff,
            'shifts_assigned'  => $shiftsAssigned,
            'shortage_shifts'  => $shortageShifts,
            'punctuality_rate' => $punctualityRate,
            'chart_shifts'     => $chartData,
            'top_staff'        => $topStaffList,
        ];
    }

    public function getSevenDaysSummaryReport(string $startDate, string $endDate): array
    {
        $base = $this->getWeeklyWorkforceReport($startDate, $endDate, "7 ngày qua ({$this->formatDate($startDate)} đến {$this->formatDate($endDate)})");

        $chartCompletion = [];
        $chartLate = [];
        $chartHours = [];
        $soLanTre = array_column($this->getTopLateStaff($startDate, $endDate, 1000), 'so_lan_tre', 'ma_nv');

        foreach ($base['top_staff'] as $st) {
            $chartHours[] = [
                'name'  => $st['ho_ten'],
                'hours' => $st['tong_gio'],
                'value' => $st['tong_gio'],
            ];
            $chartCompletion[] = [
                'name'   => $st['ho_ten'],
                'shifts' => $st['so_ca'],
                'value'  => $st['so_ca'],
            ];
            $chartLate[] = [
                'name'  => $st['ho_ten'],
                'late'  => $soLanTre[$st['ma_nv']] ?? 0,
                'value' => $soLanTre[$st['ma_nv']] ?? 0,
            ];
        }

        if (empty($chartHours)) {
            $staffList = $this->getStaffList('ACTIVE', 3);
            foreach ($staffList as $st) {
                $chartHours[] = ['name' => $st['ho_ten'], 'hours' => 0, 'value' => 0];
                $chartCompletion[] = ['name' => $st['ho_ten'], 'shifts' => 0, 'value' => 0];
                $chartLate[] = ['name' => $st['ho_ten'], 'late' => 0, 'value' => 0];
            }
        }

        $base['chart_completion'] = $chartCompletion;
        $base['chart_late'] = $chartLate;
        $base['chart_hours'] = $chartHours;

        return $base;
    }
}
