<?php

namespace App\Services;

use App\Models\CaMau;
use App\Models\ChamCong;
use App\Models\DangKyCaTrong;
use App\Models\NhanVien;
use App\Models\NhuCauCa;
use App\Models\PhanCongCa;
use App\Models\RoleTag;
use App\Models\YeuCauDoiCa;
use App\Models\YeuCauNghi;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DashboardService
{

    protected BangLuongService $bangLuongService;

    public function __construct(BangLuongService $bangLuongService)
    {
        $this->bangLuongService = $bangLuongService;
    }

    /**
     * Lấy các tùy chọn bộ lọc cho Dashboard:
     * - shifts: danh mục ca mẫu từ MySQL
     * - roleTags: danh mục vị trí công việc từ role_tags MySQL (loại trừ Quản lý)
     */
    public function getOptions(): array
    {
        $shifts = CaMau::query()
            ->where('trang_thai', 'ACTIVE')
            ->orderBy('gio_bat_dau')
            ->pluck('ten_ca')
            ->map(fn($v) => trim($v))
            ->unique()
            ->values()
            ->toArray();

        $roleTags = RoleTag::query()
            ->where('ten_role', '!=', 'Quản lý')
            ->orderBy('role_tag_id')
            ->pluck('ten_role')
            ->filter()
            ->unique()
            ->values()
            ->toArray();

        return [
            'shifts'   => $shifts,
            'roleTags' => $roleTags,
        ];
    }

    /**
     * Xác định khoảng ngày theo period và tham số from/to:
     * Hỗ trợ: week, month, last_month, quarter, year, range
     */
    public function resolvePeriod(string $period = 'month', ?string $from = null, ?string $to = null): array
    {
        $now = Carbon::now();

        switch ($period) {
            case 'week':
                $startDate = $now->copy()->startOfWeek()->toDateString();
                $endDate = $now->copy()->endOfWeek()->toDateString();
                $label = 'Tuần này (' . Carbon::parse($startDate)->format('d/m') . ' - ' . Carbon::parse($endDate)->format('d/m/Y') . ')';
                break;

            case 'last_month':
                $lastMonth = $now->copy()->subMonth();
                $startDate = $lastMonth->copy()->startOfMonth()->toDateString();
                $endDate = $lastMonth->copy()->endOfMonth()->toDateString();
                $label = 'Tháng ' . $lastMonth->format('m/Y') . ' (' . Carbon::parse($startDate)->format('d/m') . ' - ' . Carbon::parse($endDate)->format('d/m/Y') . ')';
                break;

            case 'quarter':
                $startDate = $now->copy()->firstOfQuarter()->toDateString();
                $endDate = $now->copy()->lastOfQuarter()->toDateString();
                $quarterNum = ceil($now->month / 3);
                $label = 'Quý ' . $quarterNum . '/' . $now->year . ' (' . Carbon::parse($startDate)->format('d/m') . ' - ' . Carbon::parse($endDate)->format('d/m/Y') . ')';
                break;

            case 'year':
                $startDate = $now->copy()->startOfYear()->toDateString();
                $endDate = $now->copy()->endOfYear()->toDateString();
                $label = 'Năm ' . $now->year . ' (' . Carbon::parse($startDate)->format('d/m') . ' - ' . Carbon::parse($endDate)->format('d/m/Y') . ')';
                break;

            case 'range':
                $startDate = $from ?: $now->copy()->startOfMonth()->toDateString();
                $endDate = $to ?: $now->copy()->endOfMonth()->toDateString();
                $label = 'Tùy chọn (' . Carbon::parse($startDate)->format('d/m/Y') . ' - ' . Carbon::parse($endDate)->format('d/m/Y') . ')';
                break;

            case 'month':
            default:
                $startDate = $now->copy()->startOfMonth()->toDateString();
                $endDate = $now->copy()->endOfMonth()->toDateString();
                $label = 'Tháng ' . $now->format('m/Y') . ' (' . Carbon::parse($startDate)->format('d/m') . ' - ' . Carbon::parse($endDate)->format('d/m/Y') . ')';
                break;
        }

        return [$startDate, $endDate, $label];
    }

    /**
     * Lấy danh sách nhân viên Staff thỏa mãn bộ lọc vai trò/vị trí (loại trừ Quản lý)
     */
    public function getFilteredStaff(string $roleTag = 'all'): Collection
    {
        $q = NhanVien::with('roleTag')
            ->whereHas('taiKhoan', function ($tq) {
                $tq->where('vai_tro', '!=', 'MANAGER')
                   ->where('trang_thai', 'ACTIVE');
            })
            ->where('trang_thai', 'ACTIVE');

        if ($roleTag !== 'all' && trim($roleTag) !== '') {
            $q->whereHas('roleTag', function ($rq) use ($roleTag) {
                $rq->where('ten_role', $roleTag);
            });
        }

        return $q->orderBy('ho_ten')->get();
    }

    /**
     * Tổng quan Dashboard:
     * - 5 Thẻ KPI
     * - 4 Biểu đồ
     * - Khối Cần xử lý (Todo)
     */
    public function getOverview(
        string $period = 'month',
        ?string $from = null,
        ?string $to = null,
        string $shiftName = 'all',
        string $roleTag = 'all'
    ): array {
        [$startDate, $endDate, $periodLabel] = $this->resolvePeriod($period, $from, $to);
        $staffList = $this->getFilteredStaff($roleTag);
        $staffIds = $staffList->pluck('nhan_vien_id')->toArray();
        $totalStaff = count($staffList);

        if ($totalStaff === 0) {
            return $this->buildEmptyOverview($periodLabel, $startDate, $endDate);
        }

        // Lấy danh sách phân công ca theo kỳ và nhân viên
        $pcQuery = PhanCongCa::with(['caMau', 'nhanVien.roleTag'])
            ->whereBetween('ngay_lam', [$startDate, $endDate])
            ->whereIn('trang_thai', ['ASSIGNED', 'CONFIRMED'])
            ->whereIn('nhan_vien_id', $staffIds);

        if ($shiftName !== 'all' && trim($shiftName) !== '') {
            $pcQuery->whereHas('caMau', function ($cmq) use ($shiftName) {
                $cmq->where('ten_ca', 'like', "%{$shiftName}%");
            });
        }

        $shifts = $pcQuery->get();
        $shiftIds = $shifts->pluck('phan_cong_ca_id')->toArray();
        $chamCongMap = ChamCong::whereIn('phan_cong_ca_id', $shiftIds)->get()->keyBy('phan_cong_ca_id');
        $now = Carbon::now();

        // 1. TÍNH GIỜ LÀM VÀ CHẤM CÔNG
        $scheduledHours = 0.0;
        $actualHours = 0.0;
        $completedShifts = 0;
        $lateCount = 0;
        $absentCount = 0;
        $earlyCount = 0;
        $onTimeCount = 0;
        $missingCheckoutCount = 0;
        $onLeaveCount = 0;
        $inProgressCount = 0;
        $upcomingCount = 0;

        // Bảng giờ làm theo từng nhân viên
        $hoursPerEmployeeMap = [];
        foreach ($staffList as $st) {
            $hoursPerEmployeeMap[$st->nhan_vien_id] = [
                'employeeId' => $st->nhan_vien_id,
                'name'       => $st->ho_ten,
                'roleTag'    => $st->roleTag->ten_role ?? 'Staff',
                'scheduled'  => 0.0,
                'actual'     => 0.0,
                'count'      => 0,
            ];
        }

        // Chi phí lương theo ngày (costPerBucket)
        $dailyActualHours = [];
        $dailyStaffWage = [];

        // Đơn nghỉ phép đã duyệt trong kỳ
        $approvedLeaves = YeuCauNghi::whereIn('nhan_vien_id', $staffIds)
            ->where('trang_thai', 'APPROVED')
            ->where(function ($q) use ($startDate, $endDate) {
                $q->whereBetween('tu_ngay', [$startDate, $endDate])
                  ->orWhereBetween('den_ngay', [$startDate, $endDate])
                  ->orWhere(function ($sub) use ($startDate, $endDate) {
                      $sub->where('tu_ngay', '<=', $startDate)
                          ->where('den_ngay', '>=', $endDate);
                  });
            })
            ->get();

        foreach ($shifts as $pc) {
            $cm = $pc->caMau;
            if (!$cm) continue;

            $dateStr = substr($pc->ngay_lam, 0, 10);
            $shiftStart = Carbon::parse($dateStr . ' ' . $cm->gio_bat_dau);
            $shiftEnd = Carbon::parse($dateStr . ' ' . $cm->gio_ket_thuc);
            if ($shiftEnd->lt($shiftStart)) {
                $shiftEnd->addDay();
            }

            $schHours = max(0, round($shiftStart->diffInMinutes($shiftEnd) / 60, 2));
            $scheduledHours += $schHours;

            $nvId = $pc->nhan_vien_id;
            if (isset($hoursPerEmployeeMap[$nvId])) {
                $hoursPerEmployeeMap[$nvId]['scheduled'] += $schHours;
                $hoursPerEmployeeMap[$nvId]['count'] += 1;
            }

            $cc = $chamCongMap->get($pc->phan_cong_ca_id);
            $hasCheckIn = $cc && $cc->gio_vao;
            $hasCheckOut = $cc && $cc->gio_ra;

            // Kiểm tra nghỉ phép
            $isOnLeave = $approvedLeaves->contains(function ($l) use ($nvId, $dateStr) {
                return $l->nhan_vien_id == $nvId && $l->tu_ngay <= $dateStr && $l->den_ngay >= $dateStr;
            });

            if ($isOnLeave && !$hasCheckIn) {
                $onLeaveCount++;
                continue;
            }

            if ($hasCheckIn) {
                $in = Carbon::parse($cc->gio_vao);
                $isLate = $in->gt($shiftStart->copy()->addMinutes(\App\Models\RangBuoc::gracePeriodMin()));

                if ($hasCheckOut) {
                    $out = Carbon::parse($cc->gio_ra);
                    $actHours = max(0, round($in->diffInMinutes($out) / 60, 2));
                    $actualHours += $actHours;
                    $completedShifts++;

                    if (isset($hoursPerEmployeeMap[$nvId])) {
                        $hoursPerEmployeeMap[$nvId]['actual'] += $actHours;
                    }

                    // Tích lũy chi phí theo ngày
                    $hourlyRate = (float)($pc->nhanVien->muc_luong_gio ?? 25000);
                    $dailyActualHours[$dateStr] = ($dailyActualHours[$dateStr] ?? 0.0) + $actHours;
                    $dailyStaffWage[$dateStr] = ($dailyStaffWage[$dateStr] ?? 0.0) + ($actHours * $hourlyRate);

                    $isEarly = $out->lt($shiftEnd->copy()->subMinutes(\App\Models\RangBuoc::gracePeriodMin()));
                    if ($isLate) {
                        $lateCount++;
                    } elseif ($isEarly) {
                        $earlyCount++;
                    } else {
                        $onTimeCount++;
                    }
                } else {
                    // Có vào nhưng chưa có ra
                    if ($now->gt($shiftEnd)) {
                        $missingCheckoutCount++;
                        // Tính tạm theo giờ vào đến giờ kết thúc ca
                        $actHours = max(0, round($in->diffInMinutes($shiftEnd) / 60, 2));
                        $actualHours += $actHours;
                        $completedShifts++;
                        if (isset($hoursPerEmployeeMap[$nvId])) {
                            $hoursPerEmployeeMap[$nvId]['actual'] += $actHours;
                        }
                    } else {
                        $inProgressCount++;
                    }
                    if ($isLate) {
                        $lateCount++;
                    }
                }
            } else {
                // Không có giờ vào
                if ($now->gt($shiftEnd)) {
                    $absentCount++;
                } else {
                    $upcomingCount++;
                }
            }
        }

        // Tỷ lệ đi trễ & vắng mặt (mẫu số là các ca đã diễn ra hoặc có chấm công)
        $attendanceEligible = $completedShifts + $absentCount + $missingCheckoutCount;
        $lateRate = $attendanceEligible > 0 ? round(($lateCount / $attendanceEligible) * 100, 1) : 0.0;
        $absentRate = $attendanceEligible > 0 ? round(($absentCount / $attendanceEligible) * 100, 1) : 0.0;
        $hoursPct = $scheduledHours > 0 ? round(($actualHours / $scheduledHours) * 100, 1) : 0.0;

        // 2. CHI PHÍ LƯƠNG (Từ BangLuongService)
        $payrollResult = $this->bangLuongService->tinhLuongKy($startDate, $endDate);
        $payrollCost = 0.0;

        if ($roleTag === 'all') {
            $payrollCost = (float)($payrollResult['summary']['totalCost'] ?? 0);
        } else {
            foreach ($payrollResult['details'] ?? [] as $det) {
                if (($det['roleTag'] ?? '') === $roleTag) {
                    $payrollCost += (float)($det['totalPay'] ?? 0);
                }
            }
        }

        // Nếu bảng lương chưa có snapshot và payrollCost = 0, lấy từ tích lũy dailyStaffWage
        if ($payrollCost <= 0 && !empty($dailyStaffWage)) {
            $payrollCost = array_sum($dailyStaffWage);
        }

        // 3. TỶ LỆ LẤP ĐẦY CA (Fill rate)
        $demandQuery = NhuCauCa::query()
            ->whereBetween('ngay_lam', [$startDate, $endDate]);

        if ($roleTag !== 'all' && trim($roleTag) !== '') {
            $demandQuery->whereHas('roleTag', function ($rq) use ($roleTag) {
                $rq->where('ten_role', $roleTag);
            });
        }
        if ($shiftName !== 'all' && trim($shiftName) !== '') {
            $demandQuery->whereHas('caMau', function ($cmq) use ($shiftName) {
                $cmq->where('ten_ca', 'like', "%{$shiftName}%");
            });
        }

        $fillRequired = (int)$demandQuery->sum('so_luong_can');
        $validAssignmentCount = count($shifts);
        $fillFilled = min($fillRequired, $validAssignmentCount);
        $fillRate = $fillRequired > 0 ? round(($fillFilled / $fillRequired) * 100, 1) : 0.0;

        // 4. BIỂU ĐỒ 1: Giờ theo lịch so với giờ thực tế (hoursPerEmployee)
        $hoursPerEmployee = array_values(array_filter($hoursPerEmployeeMap, function ($row) {
            return $row['scheduled'] > 0 || $row['actual'] > 0;
        }));
        usort($hoursPerEmployee, fn($a, $b) => $b['scheduled'] <=> $a['scheduled']);

        // 5. BIỂU ĐỒ 2: Chi phí lương theo ngày (costPerBucket)
        $costPerBucket = $this->buildCostBuckets($startDate, $endDate, $dailyStaffWage, $payrollCost);

        // 6. BIỂU ĐỒ 3: Tình hình chấm công (attendance doughnut chart)
        $attendance = [
            ['name' => 'On-Time', 'value' => $onTimeCount],
            ['name' => 'Late', 'value' => $lateCount],
            ['name' => 'Early-Departure', 'value' => $earlyCount],
            ['name' => 'Absent', 'value' => $absentCount],
            ['name' => 'Missing-Checkout', 'value' => $missingCheckoutCount],
            ['name' => 'On-Leave', 'value' => $onLeaveCount],
            ['name' => 'In-Progress', 'value' => $inProgressCount],
            ['name' => 'Upcoming', 'value' => $upcomingCount],
        ];

        // 7. BIỂU ĐỒ 4: Tỷ lệ lấp đầy theo từng loại ca (fillByShift)
        $fillByShift = $this->buildFillByShift($startDate, $endDate, $roleTag);

        // 8. KHỐI CẦN XỬ LÝ (Todo items)
        $pendingLeave = YeuCauNghi::whereIn('trang_thai', ['PENDING', 'CHO_DUYET'])->count();
        $pendingExchange = YeuCauDoiCa::whereIn('trang_thai', ['PENDING', 'CHO_DUYET'])->count();
        $understaffedCount = $this->countUnderstaffedShifts(14);

        $todo = [
            'pendingLeave'    => $pendingLeave,
            'pendingExchange' => $pendingExchange,
            'understaffed'    => $understaffedCount,
        ];

        return [
            'periodLabel'       => $periodLabel,
            'from'              => $startDate,
            'to'                => $endDate,
            'empty'             => count($shifts) === 0 && $fillRequired === 0,
            'cards'             => [
                'actualHours'     => round($actualHours, 1),
                'scheduledHours'  => round($scheduledHours, 1),
                'hoursPct'        => $hoursPct,
                'payrollCost'     => round($payrollCost),
                'completedShifts' => $completedShifts,
                'totalShifts'     => count($shifts),
                'lateRate'        => $lateRate,
                'lateCount'       => $lateCount,
                'absentRate'      => $absentRate,
                'absentCount'     => $absentCount,
                'fillRate'        => $fillRate,
                'fillFilled'      => $fillFilled,
                'fillRequired'    => $fillRequired,
                'totalEmployees'  => $totalStaff,
            ],
            'hoursPerEmployee'  => $hoursPerEmployee,
            'costPerBucket'     => $costPerBucket,
            'attendance'        => $attendance,
            'fillByShift'       => $fillByShift,
            'todo'              => $todo,
        ];
    }

    /**
     * Tạo các mốc chi phí lương theo thời gian (costPerBucket) cho biểu đồ Area
     */
    private function buildCostBuckets(string $startDate, string $endDate, array $dailyStaffWage, float $totalCost): array
    {
        $start = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);
        $diffDays = $start->diffInDays($end) + 1;
        $buckets = [];

        if ($diffDays <= 31) {
            // Bucket theo từng ngày
            $curr = $start->copy();
            while ($curr->lte($end)) {
                $dStr = $curr->toDateString();
                $cost = (float)($dailyStaffWage[$dStr] ?? 0.0);
                $buckets[] = [
                    'label' => $curr->format('d/m'),
                    'date'  => $dStr,
                    'cost'  => round($cost),
                ];
                $curr->addDay();
            }
        } else {
            // Bucket theo tuần hoặc tháng nếu kỳ dài (> 31 ngày)
            $curr = $start->copy();
            $weekIdx = 1;
            while ($curr->lte($end)) {
                $wEnd = $curr->copy()->endOfWeek()->min($end);
                $weekCost = 0.0;
                $scan = $curr->copy();
                while ($scan->lte($wEnd)) {
                    $dStr = $scan->toDateString();
                    $weekCost += (float)($dailyStaffWage[$dStr] ?? 0.0);
                    $scan->addDay();
                }
                $buckets[] = [
                    'label' => 'T' . $curr->format('W'),
                    'date'  => $curr->toDateString(),
                    'cost'  => round($weekCost),
                ];
                $curr = $wEnd->copy()->addDay();
                $weekIdx++;
            }
        }

        return $buckets;
    }

    /**
     * Tính tỷ lệ lấp đầy theo từng loại ca (fillByShift): Sáng, Chiều, Tối
     */
    private function buildFillByShift(string $startDate, string $endDate, string $roleTag = 'all'): array
    {
        $caMaus = CaMau::where('trang_thai', 'ACTIVE')->orderBy('gio_bat_dau')->get();
        $res = [];

        foreach ($caMaus as $cm) {
            $shiftLabel = $this->normalizeShiftName($cm->ten_ca);

            $reqQ = NhuCauCa::whereBetween('ngay_lam', [$startDate, $endDate])
                ->where('ca_mau_id', $cm->ca_mau_id);
            if ($roleTag !== 'all' && trim($roleTag) !== '') {
                $reqQ->whereHas('roleTag', fn($rq) => $rq->where('ten_role', $roleTag));
            }
            $req = (int)$reqQ->sum('so_luong_can');

            $assignedQ = PhanCongCa::whereBetween('ngay_lam', [$startDate, $endDate])
                ->where('ca_mau_id', $cm->ca_mau_id)
                ->whereIn('trang_thai', ['ASSIGNED', 'CONFIRMED']);
            if ($roleTag !== 'all' && trim($roleTag) !== '') {
                $assignedQ->whereHas('nhanVien.roleTag', fn($rq) => $rq->where('ten_role', $roleTag));
            }
            $assignedCount = $assignedQ->count();
            $filled = min($req, $assignedCount);
            $rate = $req > 0 ? round(($filled / $req) * 100, 1) : 100.0;

            $res[] = [
                'shift'    => $shiftLabel,
                'required' => $req,
                'filled'   => $filled,
                'rate'     => $rate,
            ];
        }

        return $res;
    }

    /**
     * Chuẩn hóa tên ca hiển thị trên pill / biểu đồ
     */
    public function normalizeShiftName(string $raw): string
    {
        $lower = mb_strtolower(trim($raw), 'UTF-8');
        if (str_contains($lower, 'sáng')) return 'Sáng';
        if (str_contains($lower, 'chiều')) return 'Chiều';
        if (str_contains($lower, 'tối')) return 'Tối';
        return trim($raw);
    }

    /**
     * Lấy Lịch làm việc tuần này có PHÂN TRANG THEO NHÂN VIÊN
     */
    public function getWeeklySchedule(
        ?string $weekDate = null,
        int $page = 1,
        int $perPage = 7,
        string $shiftName = 'all',
        string $roleTag = 'all'
    ): array {
        $now = $weekDate ? Carbon::parse($weekDate) : Carbon::now();
        $monday = $now->copy()->startOfWeek()->toDateString();
        $sunday = $now->copy()->endOfWeek()->toDateString();

        $weekLabel = 'Tuần ' . Carbon::parse($monday)->format('d/m/Y') . ' - ' . Carbon::parse($sunday)->format('d/m/Y');

        // Danh sách nhân viên Staff theo bộ lọc
        $staffList = $this->getFilteredStaff($roleTag);
        $totalStaff = $staffList->count();

        // Phân trang danh sách nhân viên
        $perPage = in_array($perPage, [7, 10, 15, 20]) ? $perPage : 7;
        $page = max(1, $page);
        $lastPage = max(1, (int)ceil($totalStaff / $perPage));
        $page = min($page, $lastPage);
        $offset = ($page - 1) * $perPage;

        $pageStaff = $staffList->slice($offset, $perPage)->values();
        $pageStaffIds = $pageStaff->pluck('nhan_vien_id')->toArray();

        // Lấy toàn bộ ca làm trong tuần của các nhân viên ở trang hiện tại
        $shiftsQuery = PhanCongCa::with(['caMau', 'nhanVien.roleTag'])
            ->whereBetween('ngay_lam', [$monday, $sunday])
            ->whereIn('trang_thai', ['ASSIGNED', 'CONFIRMED'])
            ->whereIn('nhan_vien_id', $pageStaffIds);

        if ($shiftName !== 'all' && trim($shiftName) !== '') {
            $shiftsQuery->whereHas('caMau', function ($cmq) use ($shiftName) {
                $cmq->where('ten_ca', 'like', "%{$shiftName}%");
            });
        }

        $shifts = $shiftsQuery->get();

        // 7 ngày trong tuần từ Thứ 2 đến Chủ nhật
        $weekDates = [];
        $curr = Carbon::parse($monday);
        for ($i = 0; $i < 7; $i++) {
            $weekDates[] = $curr->toDateString();
            $curr->addDay();
        }

        // Tạo dữ liệu ma trận lịch
        $schedule = [];
        foreach ($pageStaff as $emp) {
            $empShifts = $shifts->where('nhan_vien_id', $emp->nhan_vien_id);
            $shiftsRow = [];
            $detailsRow = [];

            foreach ($weekDates as $dStr) {
                $pc = $empShifts->firstWhere('ngay_lam', $dStr);
                if ($pc && $pc->caMau) {
                    $shiftLabel = $this->normalizeShiftName($pc->caMau->ten_ca);
                    $shiftsRow[] = $shiftLabel;
                    $detailsRow[] = [
                        'shiftId'     => $pc->phan_cong_ca_id,
                        'shiftName'   => trim($pc->caMau->ten_ca),
                        'startTime'   => substr($pc->caMau->gio_bat_dau, 0, 5),
                        'endTime'     => substr($pc->caMau->gio_ket_thuc, 0, 5),
                        'date'        => $dStr,
                        'status'      => $pc->trang_thai,
                        'roleTag'     => $emp->roleTag->ten_role ?? 'Staff',
                    ];
                } else {
                    $shiftsRow[] = null;
                    $detailsRow[] = null;
                }
            }

            $schedule[] = [
                'employee'   => $emp->ho_ten,
                'employeeId' => $emp->nhan_vien_id,
                'roleTag'    => $emp->roleTag->ten_role ?? 'Staff',
                'shifts'     => $shiftsRow,
                'details'    => $detailsRow,
            ];
        }

        return [
            'weekLabel'  => $weekLabel,
            'from'       => $monday,
            'to'         => $sunday,
            'schedule'   => $schedule,
            'pagination' => [
                'current_page' => $page,
                'per_page'     => $perPage,
                'total'        => $totalStaff,
                'last_page'    => $lastPage,
                'from'         => $totalStaff > 0 ? $offset + 1 : 0,
                'to'           => min($totalStaff, $offset + $perPage),
            ],
        ];
    }

    /**
     * Đếm số ca còn thiếu người trong $days ngày tới
     */
    public function countUnderstaffedShifts(int $days = 14): int
    {
        $today = Carbon::today()->toDateString();
        $future = Carbon::today()->addDays($days)->toDateString();

        $demands = NhuCauCa::whereBetween('ngay_lam', [$today, $future])->get();
        if ($demands->isEmpty()) {
            return 0;
        }

        $assignedCounts = PhanCongCa::whereBetween('ngay_lam', [$today, $future])
            ->whereIn('trang_thai', ['ASSIGNED', 'CONFIRMED'])
            ->select('ngay_lam', 'ca_mau_id', 'nhu_cau_ca_id', DB::raw('COUNT(*) as total'))
            ->groupBy('ngay_lam', 'ca_mau_id', 'nhu_cau_ca_id')
            ->get();

        $missingCount = 0;
        foreach ($demands as $d) {
            $daXep = $this->resolveAssignedCountForDemand($assignedCounts, $d);
            if ($d->so_luong_can > $daXep) {
                $missingCount++;
            }
        }

        return $missingCount;
    }

    /**
     * Lấy danh sách ca còn thiếu người trong $days ngày tới (có phân trang)
     */
    public function getUnderstaffedShifts(int $days = 14, int $page = 1, int $perPage = 10): array
    {
        $today = Carbon::today()->toDateString();
        $future = Carbon::today()->addDays($days)->toDateString();

        $demands = NhuCauCa::with(['caMau', 'roleTag'])
            ->whereBetween('ngay_lam', [$today, $future])
            ->orderBy('ngay_lam')
            ->orderBy('ca_mau_id')
            ->get();

        $assignedCounts = PhanCongCa::whereBetween('ngay_lam', [$today, $future])
            ->whereIn('trang_thai', ['ASSIGNED', 'CONFIRMED'])
            ->select('ngay_lam', 'ca_mau_id', 'nhu_cau_ca_id', DB::raw('COUNT(*) as total'))
            ->groupBy('ngay_lam', 'ca_mau_id', 'nhu_cau_ca_id')
            ->get();

        $rows = [];
        $daysOfWeek = [
            0 => 'Chủ nhật',
            1 => 'Thứ 2',
            2 => 'Thứ 3',
            3 => 'Thứ 4',
            4 => 'Thứ 5',
            5 => 'Thứ 6',
            6 => 'Thứ 7',
        ];

        foreach ($demands as $d) {
            $daXep = $this->resolveAssignedCountForDemand($assignedCounts, $d);
            $missing = max(0, $d->so_luong_can - $daXep);

            if ($missing > 0) {
                $dateObj = Carbon::parse($d->ngay_lam);
                $dayName = $daysOfWeek[$dateObj->dayOfWeek] ?? 'Thứ ' . ($dateObj->dayOfWeek + 1);
                $formattedDate = "{$dayName}, " . $dateObj->format('d/m/Y');

                $rows[] = [
                    'id'            => 'UND-' . $d->nhu_cau_ca_id,
                    'nhu_cau_ca_id' => $d->nhu_cau_ca_id,
                    'date'          => $d->ngay_lam,
                    'dateFormatted' => $formattedDate,
                    'shift'         => trim($d->caMau->ten_ca ?? 'Ca làm'),
                    'roleTag'       => $d->roleTag->ten_role ?? 'Tất cả vị trí',
                    'required'      => (int)$d->so_luong_can,
                    'assigned'      => $daXep,
                    'missing'       => $missing,
                    'resolved'      => false,
                ];
            }
        }

        $total = count($rows);
        $perPage = max(1, $perPage);
        $lastPage = max(1, (int)ceil($total / $perPage));
        $page = min(max(1, $page), $lastPage);
        $offset = ($page - 1) * $perPage;

        $pagedRows = array_slice($rows, $offset, $perPage);

        return [
            'rows'       => $pagedRows,
            'total'      => $total,
            'pagination' => [
                'current_page' => $page,
                'per_page'     => $perPage,
                'total'        => $total,
                'last_page'    => $lastPage,
                'from'         => $total > 0 ? $offset + 1 : 0,
                'to'           => min($total, $offset + $perPage),
            ],
        ];
    }

    /**
     * Trả về kết quả rỗng khi không có nhân sự nào khớp bộ lọc
     */
    private function buildEmptyOverview(string $periodLabel, string $startDate, string $endDate): array
    {
        return [
            'periodLabel'      => $periodLabel,
            'from'             => $startDate,
            'to'               => $endDate,
            'empty'            => true,
            'cards'            => [
                'actualHours'     => 0,
                'scheduledHours'  => 0,
                'hoursPct'        => 0,
                'payrollCost'     => 0,
                'completedShifts' => 0,
                'totalShifts'     => 0,
                'lateRate'        => 0,
                'lateCount'       => 0,
                'absentRate'      => 0,
                'absentCount'     => 0,
                'fillRate'        => 0,
                'fillFilled'      => 0,
                'fillRequired'    => 0,
                'totalEmployees'  => 0,
            ],
            'hoursPerEmployee' => [],
            'costPerBucket'    => [],
            'attendance'       => [
                ['name' => 'On-Time', 'value' => 0],
                ['name' => 'Late', 'value' => 0],
                ['name' => 'Early-Departure', 'value' => 0],
                ['name' => 'Absent', 'value' => 0],
                ['name' => 'Missing-Checkout', 'value' => 0],
                ['name' => 'On-Leave', 'value' => 0],
                ['name' => 'In-Progress', 'value' => 0],
                ['name' => 'Upcoming', 'value' => 0],
            ],
            'fillByShift'      => [],
            'todo'             => [
                'pendingLeave'    => 0,
                'pendingExchange' => 0,
                'understaffed'    => 0,
            ],
        ];
    }

    /**
     * Khớp số lượng đã xếp cho đúng bản ghi nhu_cau_ca_id (chỉ fallback khi phân công không gắn nhu_cau_ca_id).
     */
    private function resolveAssignedCountForDemand(Collection $assignedCounts, NhuCauCa $demand): int
    {
        $exact = $assignedCounts->first(function ($item) use ($demand) {
            return $item->nhu_cau_ca_id && (int)$item->nhu_cau_ca_id === (int)$demand->nhu_cau_ca_id;
        });

        if ($exact) {
            return (int)$exact->total;
        }

        $unlinked = $assignedCounts->first(function ($item) use ($demand) {
            return empty($item->nhu_cau_ca_id)
                && $item->ngay_lam == $demand->ngay_lam
                && (int)$item->ca_mau_id === (int)$demand->ca_mau_id;
        });

        return $unlinked ? (int)$unlinked->total : 0;
    }
}
