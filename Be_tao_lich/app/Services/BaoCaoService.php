<?php

namespace App\Services;

use App\Models\BangLuong;
use App\Models\CaMau;
use App\Models\ChamCong;
use App\Models\NhanVien;
use App\Models\PhanCongCa;
use App\Models\RoleTag;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class BaoCaoService
{

    protected BangLuongService $bangLuongService;

    public function __construct(BangLuongService $bangLuongService)
    {
        $this->bangLuongService = $bangLuongService;
    }

    /**
     * Lấy danh sách vị trí công việc từ bảng role_tags trong MySQL
     */
    public function getRoleTags(): array
    {
        return RoleTag::query()
            ->where('ten_role', '!=', 'Quản lý')
            ->orderBy('role_tag_id')
            ->pluck('ten_role')
            ->filter()
            ->values()
            ->toArray();
    }

    /**
     * Xác định khoảng ngày theo period và tham số from/to
     */
    public function resolvePeriod(string $period = 'week', ?string $from = null, ?string $to = null): array
    {
        $now = Carbon::now();

        if ($period === 'today') {
            $startDate = $now->toDateString();
            $endDate = $now->toDateString();
            $label = "Hôm nay (" . $now->format('d/m/Y') . ")";
        } elseif ($period === 'month') {
            $startDate = $now->copy()->startOfMonth()->toDateString();
            $endDate = $now->copy()->endOfMonth()->toDateString();
            $label = "Tháng " . $now->format('m/Y') . " (" . Carbon::parse($startDate)->format('d/m') . " - " . Carbon::parse($endDate)->format('d/m/Y') . ")";
        } elseif ($period === 'range' && $from && $to && strtotime($from) && strtotime($to)) {
            $startDate = Carbon::parse($from)->toDateString();
            $endDate = Carbon::parse($to)->toDateString();
            $label = "Từ " . Carbon::parse($startDate)->format('d/m/Y') . " đến " . Carbon::parse($endDate)->format('d/m/Y');
        } else {
            // Mặc định là tuần này (Thứ 2 đến CN)
            $startDate = $now->copy()->startOfWeek()->toDateString();
            $endDate = $now->copy()->endOfWeek()->toDateString();
            $label = "Tuần này (" . Carbon::parse($startDate)->format('d/m') . " - " . Carbon::parse($endDate)->format('d/m/Y') . ")";
        }

        return [$startDate, $endDate, $label];
    }

    /**
     * Lấy danh sách nhân viên vai trò STAFF thỏa bộ lọc roleTag
     */
    public function getFilteredStaff(string $roleTag = 'all')
    {
        $q = NhanVien::with('roleTag')
            ->whereHas('taiKhoan', function ($sub) {
                $sub->where('vai_tro', '!=', 'MANAGER');
            })
            ->where('trang_thai', '!=', 'RESIGNED');

        if ($roleTag !== 'all' && trim($roleTag) !== '') {
            $q->whereHas('roleTag', function ($sub) use ($roleTag) {
                $sub->where('ten_role', $roleTag);
            });
        }

        return $q->orderBy('ho_ten', 'asc')->get();
    }

    /**
     * Tổng hợp thẻ chỉ số (KPIs) và 3 biểu đồ
     */
    public function getOverview(string $period = 'week', ?string $from = null, ?string $to = null, string $roleTag = 'all'): array
    {
        [$startDate, $endDate, $periodLabel] = $this->resolvePeriod($period, $from, $to);
        $staffList = $this->getFilteredStaff($roleTag);
        $staffIds = $staffList->pluck('nhan_vien_id')->toArray();

        // 1. Dữ liệu bảng lương thực tế
        $payrollResult = $this->bangLuongService->tinhLuongKy($startDate, $endDate);
        $payrollRows = $payrollResult['rows'] ?? [];

        if ($roleTag !== 'all') {
            $payrollRows = array_values(array_filter($payrollRows, function ($r) use ($roleTag) {
                return ($r['roleTag'] ?? '') === $roleTag || in_array($roleTag, (array)($r['roles'] ?? []));
            }));
        }

        $totalPayrollCost = (float) array_sum(array_column($payrollRows, 'total'));

        // Biểu đồ chi phí lương theo nhân viên
        $payrollChart = [];
        foreach ($payrollRows as $pr) {
            if (($pr['total'] ?? 0) > 0 || ($pr['actualHours'] ?? 0) > 0) {
                $payrollChart[] = [
                    'name' => $pr['name'] ?? '',
                    'total' => (float) ($pr['total'] ?? 0),
                ];
            }
        }

        // 2. Phân công ca và chấm công
        $phanCongQuery = PhanCongCa::with(['caMau', 'nhanVien.roleTag'])
            ->whereBetween('ngay_lam', [$startDate, $endDate])
            ->whereIn('trang_thai', ['ASSIGNED', 'CONFIRMED'])
            ->whereIn('nhan_vien_id', $staffIds);

        $phanCongList = $phanCongQuery->get();
        $phanCongIds = $phanCongList->pluck('phan_cong_ca_id')->toArray();

        $chamCongMap = ChamCong::whereIn('phan_cong_ca_id', $phanCongIds)->get()->keyBy('phan_cong_ca_id');

        $totalScheduledHours = 0.0;
        $totalActualHours = 0.0;
        $totalCompletedShifts = 0;
        $lateCount = 0;
        $absentCount = 0;
        $onTimeCount = 0;

        $staffHoursMap = [];
        foreach ($staffList as $st) {
            $staffHoursMap[$st->nhan_vien_id] = [
                'name' => $st->ho_ten,
                'scheduled' => 0.0,
                'actual' => 0.0,
            ];
        }

        $now = Carbon::now();

        foreach ($phanCongList as $pc) {
            $cm = $pc->caMau;
            if (!$cm) continue;

            $scheduledH = round($cm->thoi_luong_phut / 60, 2);
            $totalScheduledHours += $scheduledH;

            if (isset($staffHoursMap[$pc->nhan_vien_id])) {
                $staffHoursMap[$pc->nhan_vien_id]['scheduled'] += $scheduledH;
            }

            $cc = $chamCongMap->get($pc->phan_cong_ca_id);
            $shiftEnd = Carbon::parse($pc->ngay_lam . ' ' . $cm->gio_ket_thuc);
            if ($cm->is_overnight) {
                $shiftEnd->addDay();
            }

            if ($cc && $cc->gio_vao && $cc->gio_ra) {
                $in = Carbon::parse($cc->gio_vao);
                $out = Carbon::parse($cc->gio_ra);
                if ($out->gt($in)) {
                    $actH = round($in->diffInMinutes($out) / 60, 2);
                    $totalActualHours += $actH;
                    $totalCompletedShifts++;

                    if (isset($staffHoursMap[$pc->nhan_vien_id])) {
                        $staffHoursMap[$pc->nhan_vien_id]['actual'] += $actH;
                    }

                    $shiftStart = Carbon::parse($pc->ngay_lam . ' ' . $cm->gio_bat_dau);
                    if ($in->gt($shiftStart->copy()->addMinutes(\App\Models\RangBuoc::gracePeriodMin()))) {
                        $lateCount++;
                    } else {
                        $onTimeCount++;
                    }
                }
            } elseif ($cc && $cc->gio_vao) {
                // Đang làm hoặc thiếu giờ ra
                $totalCompletedShifts++;
                $onTimeCount++;
            } else {
                if ($now->gt($shiftEnd)) {
                    $absentCount++;
                }
            }
        }

        $totalScheduledShifts = $phanCongList->count();
        // Mẫu số thống nhất với Dashboard: các ca đã diễn ra (đã chấm công hoặc vắng mặt)
        $rateBase = $totalCompletedShifts + $absentCount;
        $lateRate = $rateBase > 0 ? round(($lateCount / $rateBase) * 100, 1) : 0.0;
        $absentRate = $rateBase > 0 ? round(($absentCount / $rateBase) * 100, 1) : 0.0;

        // Biểu đồ giờ theo nhân viên
        $hoursChart = [];
        foreach ($staffHoursMap as $sh) {
            if ($sh['scheduled'] > 0 || $sh['actual'] > 0) {
                $hoursChart[] = [
                    'name' => $sh['name'],
                    'scheduled' => round($sh['scheduled'], 1),
                    'actual' => round($sh['actual'], 1),
                ];
            }
        }

        // Biểu đồ chấm công (Pie/Doughnut)
        $attendanceChart = [
            ['name' => 'Đúng giờ', 'value' => $onTimeCount],
            ['name' => 'Đi trễ', 'value' => $lateCount],
            ['name' => 'Vắng mặt', 'value' => $absentCount],
        ];

        return [
            'periodLabel' => $periodLabel,
            'empty' => $totalScheduledShifts === 0 && count($payrollRows) === 0,
            'cards' => [
                'actualHours'    => round($totalActualHours, 1),
                'scheduledHours' => round($totalScheduledHours, 1),
                'payrollCost'    => $totalPayrollCost,
                'totalShifts'    => $totalCompletedShifts,
                'lateRate'       => $lateRate,
                'absentRate'     => $absentRate,
                'lateCount'      => $lateCount,
                'absentCount'    => $absentCount,
            ],
            'charts' => [
                'payrollPerEmployee' => $payrollChart,
                'hoursPerEmployee'   => $hoursChart,
                'attendance'         => $attendanceChart,
            ],
        ];
    }

    /**
     * Lấy dữ liệu chi tiết cho bảng xem trước theo loại báo cáo
     */
    public function getData(string $type, string $period = 'week', ?string $from = null, ?string $to = null, string $roleTag = 'all'): array
    {
        [$startDate, $endDate, $periodLabel] = $this->resolvePeriod($period, $from, $to);
        $staffList = $this->getFilteredStaff($roleTag);
        $staffIds = $staffList->pluck('nhan_vien_id')->toArray();

        switch ($type) {
            case 'roster':
                return $this->buildRosterData($startDate, $endDate, $periodLabel, $staffIds);
            case 'attendance':
                return $this->buildAttendanceData($startDate, $endDate, $periodLabel, $staffIds);
            case 'payroll':
                return $this->buildPayrollData($startDate, $endDate, $periodLabel, $roleTag);
            case 'dashboard':
                return $this->buildDashboardData($startDate, $endDate, $periodLabel, $roleTag);
            case 'hours':
            default:
                return $this->buildHoursData($startDate, $endDate, $periodLabel, $staffList);
        }
    }

    private function buildHoursData(string $startDate, string $endDate, string $periodLabel, $staffList): array
    {
        $staffIds = $staffList->pluck('nhan_vien_id')->toArray();

        $phanCongList = PhanCongCa::with(['caMau', 'nhanVien.roleTag'])
            ->whereBetween('ngay_lam', [$startDate, $endDate])
            ->whereIn('trang_thai', ['ASSIGNED', 'CONFIRMED'])
            ->whereIn('nhan_vien_id', $staffIds)
            ->get();

        $phanCongIds = $phanCongList->pluck('phan_cong_ca_id')->toArray();
        $chamCongMap = ChamCong::whereIn('phan_cong_ca_id', $phanCongIds)->get()->keyBy('phan_cong_ca_id');

        $staffData = [];
        foreach ($staffList as $st) {
            $staffData[$st->nhan_vien_id] = [
                'id' => $st->nhan_vien_id,
                'code' => 'NV' . str_pad($st->nhan_vien_id, 3, '0', STR_PAD_LEFT),
                'name' => $st->ho_ten,
                'roleTag' => $st->roleTag->ten_role ?? 'Phục vụ',
                'shiftCount' => 0,
                'scheduledHours' => 0.0,
                'actualHours' => 0.0,
                'diff' => 0.0,
                'nightHours' => 0.0,
                'holidayHours' => 0.0,
            ];
        }

        foreach ($phanCongList as $pc) {
            $cm = $pc->caMau;
            if (!$cm || !isset($staffData[$pc->nhan_vien_id])) continue;

            $staffData[$pc->nhan_vien_id]['shiftCount']++;
            $sch = round($cm->thoi_luong_phut / 60, 2);
            $staffData[$pc->nhan_vien_id]['scheduledHours'] += $sch;

            $cc = $chamCongMap->get($pc->phan_cong_ca_id);
            if ($cc && $cc->gio_vao && $cc->gio_ra) {
                $in = Carbon::parse($cc->gio_vao);
                $out = Carbon::parse($cc->gio_ra);
                if ($out->gt($in)) {
                    $act = round($in->diffInMinutes($out) / 60, 2);
                    $staffData[$pc->nhan_vien_id]['actualHours'] += $act;

                    if ($cm->he_so_luong > 1 || $cm->is_overnight) {
                        $staffData[$pc->nhan_vien_id]['nightHours'] += $act;
                    }
                }
            }
        }

        $rows = [];
        foreach ($staffData as $row) {
            if ($row['shiftCount'] > 0 || $row['actualHours'] > 0) {
                $row['scheduledHours'] = round($row['scheduledHours'], 1);
                $row['actualHours'] = round($row['actualHours'], 1);
                $row['diff'] = round($row['actualHours'] - $row['scheduledHours'], 1);
                $row['nightHours'] = round($row['nightHours'], 1);
                $row['holidayHours'] = round($row['holidayHours'], 1);
                $rows[] = $row;
            }
        }

        $footer = count($rows) ? [
            'name' => 'Tổng cộng',
            'shiftCount' => array_sum(array_column($rows, 'shiftCount')),
            'scheduledHours' => round(array_sum(array_column($rows, 'scheduledHours')), 1),
            'actualHours' => round(array_sum(array_column($rows, 'actualHours')), 1),
            'diff' => round(array_sum(array_column($rows, 'diff')), 1),
            'nightHours' => round(array_sum(array_column($rows, 'nightHours')), 1),
            'holidayHours' => round(array_sum(array_column($rows, 'holidayHours')), 1),
        ] : null;

        return [
            'title' => 'Tổng hợp giờ làm',
            'sheetName' => 'Tong hop gio lam',
            'fileBase' => 'tong-hop-gio-lam',
            'periodLabel' => $periodLabel,
            'sourcePage' => '/manager/work-hours',
            'columns' => [
                ['key' => 'name', 'label' => 'Nhân viên', 'width' => 24],
                ['key' => 'roleTag', 'label' => 'Vị trí công việc', 'width' => 18],
                ['key' => 'shiftCount', 'label' => 'Số ca', 'align' => 'right', 'format' => 'number', 'width' => 10],
                ['key' => 'scheduledHours', 'label' => 'Giờ theo lịch', 'align' => 'right', 'format' => 'hours', 'width' => 16],
                ['key' => 'actualHours', 'label' => 'Giờ thực tế', 'align' => 'right', 'format' => 'hours', 'width' => 16],
                ['key' => 'diff', 'label' => 'Chênh lệch', 'align' => 'right', 'format' => 'signed', 'width' => 14],
                ['key' => 'holidayHours', 'label' => 'Giờ ngày lễ', 'align' => 'right', 'format' => 'hours', 'width' => 14],
            ],
            'rows' => $rows,
            'footer' => $footer,
            'totalRows' => count($rows),
        ];
    }

    private function buildRosterData(string $startDate, string $endDate, string $periodLabel, array $staffIds): array
    {
        $dayNames = ['Chủ nhật', 'Thứ 2', 'Thứ 3', 'Thứ 4', 'Thứ 5', 'Thứ 6', 'Thứ 7'];

        $list = PhanCongCa::with(['caMau', 'nhanVien.roleTag'])
            ->whereBetween('ngay_lam', [$startDate, $endDate])
            ->whereIn('trang_thai', ['ASSIGNED', 'CONFIRMED'])
            ->whereIn('nhan_vien_id', $staffIds)
            ->orderBy('ngay_lam', 'asc')
            ->get();

        $rows = [];
        foreach ($list as $pc) {
            $d = Carbon::parse($pc->ngay_lam);
            $cm = $pc->caMau;
            $nv = $pc->nhanVien;
            $rows[] = [
                'id' => $pc->phan_cong_ca_id,
                'date' => $d->format('d/m/Y'),
                'weekday' => $dayNames[$d->dayOfWeek],
                'shift' => $cm->ten_ca ?? 'Ca làm',
                'time' => substr($cm->gio_bat_dau ?? '00:00', 0, 5) . ' - ' . substr($cm->gio_ket_thuc ?? '00:00', 0, 5),
                'name' => $nv->ho_ten ?? 'Nhân viên',
                'roleTag' => $nv->roleTag->ten_role ?? 'Phục vụ',
            ];
        }

        return [
            'title' => 'Lịch làm việc',
            'sheetName' => 'Lich lam viec',
            'fileBase' => 'lich-lam-viec',
            'periodLabel' => $periodLabel,
            'sourcePage' => '/manager/schedule',
            'columns' => [
                ['key' => 'date', 'label' => 'Ngày', 'width' => 14],
                ['key' => 'weekday', 'label' => 'Thứ', 'width' => 10],
                ['key' => 'shift', 'label' => 'Ca', 'width' => 12],
                ['key' => 'time', 'label' => 'Giờ làm', 'width' => 16],
                ['key' => 'name', 'label' => 'Nhân viên', 'width' => 24],
                ['key' => 'roleTag', 'label' => 'Vị trí công việc', 'width' => 18],
            ],
            'rows' => $rows,
            'totalRows' => count($rows),
        ];
    }

    private function buildAttendanceData(string $startDate, string $endDate, string $periodLabel, array $staffIds): array
    {
        $list = PhanCongCa::with(['caMau', 'nhanVien.roleTag'])
            ->whereBetween('ngay_lam', [$startDate, $endDate])
            ->whereIn('trang_thai', ['ASSIGNED', 'CONFIRMED'])
            ->whereIn('nhan_vien_id', $staffIds)
            ->orderBy('ngay_lam', 'desc')
            ->get();

        $pcIds = $list->pluck('phan_cong_ca_id')->toArray();
        $chamCongMap = ChamCong::whereIn('phan_cong_ca_id', $pcIds)->get()->keyBy('phan_cong_ca_id');
        $now = Carbon::now();

        $rows = [];
        foreach ($list as $pc) {
            $cm = $pc->caMau;
            $nv = $pc->nhanVien;
            $cc = $chamCongMap->get($pc->phan_cong_ca_id);

            $checkIn = $cc && $cc->gio_vao ? Carbon::parse($cc->gio_vao)->format('H:i') : '';
            $checkOut = $cc && $cc->gio_ra ? Carbon::parse($cc->gio_ra)->format('H:i') : '';

            $status = 'Đúng giờ';
            $lateMin = 0;
            $earlyMin = 0;

            $shiftStart = Carbon::parse($pc->ngay_lam . ' ' . $cm->gio_bat_dau);
            $shiftEnd = Carbon::parse($pc->ngay_lam . ' ' . $cm->gio_ket_thuc);
            if ($cm->is_overnight) $shiftEnd->addDay();

            if ($cc && $cc->gio_vao) {
                $in = Carbon::parse($cc->gio_vao);
                if ($in->gt($shiftStart->copy()->addMinutes(\App\Models\RangBuoc::gracePeriodMin()))) {
                    $status = 'Đi trễ';
                    $lateMin = abs((int) $in->diffInMinutes($shiftStart));
                }
                if ($cc->gio_ra) {
                    $out = Carbon::parse($cc->gio_ra);
                    if ($out->lt($shiftEnd->copy()->subMinutes(\App\Models\RangBuoc::gracePeriodMin()))) {
                        $status = ($status === 'Đi trễ') ? 'Đi trễ & Về sớm' : 'Về sớm';
                        $earlyMin = abs((int) $shiftEnd->diffInMinutes($out));
                    }
                }
            } else {
                if ($now->gt($shiftEnd)) {
                    $status = 'Vắng mặt';
                } else {
                    $status = 'Chưa chấm công';
                }
            }

            $rows[] = [
                'id' => $pc->phan_cong_ca_id,
                'code' => 'NV' . str_pad($nv->nhan_vien_id, 3, '0', STR_PAD_LEFT),
                'name' => $nv->ho_ten ?? 'Nhân viên',
                'date' => Carbon::parse($pc->ngay_lam)->format('d/m/Y'),
                'shift' => $cm->ten_ca ?? 'Ca làm',
                'scheduled' => substr($cm->gio_bat_dau ?? '00:00', 0, 5) . ' - ' . substr($cm->gio_ket_thuc ?? '00:00', 0, 5),
                'checkIn' => $checkIn,
                'checkOut' => $checkOut,
                'lateMin' => $lateMin,
                'earlyMin' => $earlyMin,
                'status' => $status,
            ];
        }

        return [
            'title' => 'Đối soát chấm công',
            'sheetName' => 'Doi soat cham cong',
            'fileBase' => 'doi-soat-cham-cong',
            'periodLabel' => $periodLabel,
            'sourcePage' => '/manager/attendance',
            'columns' => [
                ['key' => 'name', 'label' => 'Nhân viên', 'width' => 24],
                ['key' => 'code', 'label' => 'Mã NV', 'width' => 10],
                ['key' => 'date', 'label' => 'Ngày', 'width' => 12],
                ['key' => 'shift', 'label' => 'Ca', 'width' => 12],
                ['key' => 'scheduled', 'label' => 'Giờ theo lịch', 'width' => 16],
                ['key' => 'checkIn', 'label' => 'Giờ vào', 'width' => 10],
                ['key' => 'checkOut', 'label' => 'Giờ ra', 'width' => 10],
                ['key' => 'lateMin', 'label' => 'Phút trễ', 'align' => 'right', 'format' => 'number', 'width' => 10],
                ['key' => 'earlyMin', 'label' => 'Phút về sớm', 'align' => 'right', 'format' => 'number', 'width' => 12],
                ['key' => 'status', 'label' => 'Trạng thái', 'width' => 16],
            ],
            'rows' => $rows,
            'totalRows' => count($rows),
        ];
    }

    private function buildPayrollData(string $startDate, string $endDate, string $periodLabel, string $roleTag): array
    {
        $payrollResult = $this->bangLuongService->tinhLuongKy($startDate, $endDate);
        $payrollRows = $payrollResult['rows'] ?? [];

        if ($roleTag !== 'all') {
            $payrollRows = array_values(array_filter($payrollRows, function ($r) use ($roleTag) {
                return ($r['roleTag'] ?? '') === $roleTag || in_array($roleTag, (array)($r['roles'] ?? []));
            }));
        }

        $rows = array_map(function ($r) {
            return [
                'id' => $r['employeeId'] ?? 0,
                'code' => $r['code'] ?? (preg_match('/^NV/i', (string)($r['employeeId'] ?? '')) ? strtoupper($r['employeeId']) : 'NV' . str_pad($r['employeeId'] ?? 0, 3, '0', STR_PAD_LEFT)),
                'name' => $r['name'] ?? '',
                'roleTag' => $r['roleTag'] ?? 'Phục vụ',
                'contractType' => $r['contractType'] ?? 'Part-time',
                'shiftCount' => $r['shiftCount'] ?? 0,
                'actualHours' => $r['actualHours'] ?? 0.0,
                'basePay' => (float)($r['basePay'] ?? 0),
                'shiftCoefPay' => (float)($r['shiftCoefPay'] ?? 0),
                'holidayPay' => (float)($r['holidayPay'] ?? 0),
                'openShiftBonus' => (float)($r['openShiftBonus'] ?? 0),
                'total' => (float)($r['total'] ?? 0),
            ];
        }, $payrollRows);

        $footer = count($rows) ? [
            'name' => 'Tổng cộng',
            'shiftCount' => array_sum(array_column($rows, 'shiftCount')),
            'actualHours' => round(array_sum(array_column($rows, 'actualHours')), 1),
            'basePay' => array_sum(array_column($rows, 'basePay')),
            'shiftCoefPay' => array_sum(array_column($rows, 'shiftCoefPay')),
            'holidayPay' => array_sum(array_column($rows, 'holidayPay')),
            'openShiftBonus' => array_sum(array_column($rows, 'openShiftBonus')),
            'total' => array_sum(array_column($rows, 'total')),
        ] : null;

        return [
            'title' => 'Bảng lương',
            'sheetName' => 'Bang luong',
            'fileBase' => 'bang-luong',
            'periodLabel' => $periodLabel,
            'sourcePage' => '/manager/payroll',
            'columns' => [
                ['key' => 'name', 'label' => 'Họ tên', 'width' => 24],
                ['key' => 'code', 'label' => 'Mã NV', 'width' => 10],
                ['key' => 'roleTag', 'label' => 'Vị trí công việc', 'width' => 18],
                ['key' => 'contractType', 'label' => 'Hợp đồng', 'width' => 14],
                ['key' => 'shiftCount', 'label' => 'Số ca', 'align' => 'right', 'format' => 'number', 'width' => 10],
                ['key' => 'actualHours', 'label' => 'Giờ thực tế', 'align' => 'right', 'format' => 'hours', 'width' => 14],
                ['key' => 'basePay', 'label' => 'Lương giờ thường', 'align' => 'right', 'format' => 'money', 'width' => 18],
                ['key' => 'shiftCoefPay', 'label' => 'Phụ trội hệ số ca', 'align' => 'right', 'format' => 'money', 'width' => 18],
                ['key' => 'holidayPay', 'label' => 'Lương ngày lễ', 'align' => 'right', 'format' => 'money', 'width' => 16],
                ['key' => 'openShiftBonus', 'label' => 'Thưởng ca mở', 'align' => 'right', 'format' => 'money', 'width' => 16],
                ['key' => 'total', 'label' => 'Tổng thực nhận', 'align' => 'right', 'format' => 'money', 'width' => 20],
            ],
            'rows' => $rows,
            'footer' => $footer,
            'totalRows' => count($rows),
        ];
    }

    private function buildDashboardData(string $startDate, string $endDate, string $periodLabel, string $roleTag): array
    {
        $overview = $this->getOverview('range', $startDate, $endDate, $roleTag);
        $cards = $overview['cards'];

        $metrics = [
            ['id' => 'm1', 'metric' => 'Tổng giờ theo lịch', 'value' => $cards['scheduledHours'], 'unit' => 'giờ'],
            ['id' => 'm2', 'metric' => 'Tổng giờ thực tế', 'value' => $cards['actualHours'], 'unit' => 'giờ'],
            ['id' => 'm3', 'metric' => 'Tổng chi phí lương', 'value' => $cards['payrollCost'], 'unit' => 'VNĐ'],
            ['id' => 'm4', 'metric' => 'Tổng số ca hoàn thành', 'value' => $cards['totalShifts'], 'unit' => 'ca'],
            ['id' => 'm5', 'metric' => 'Tỷ lệ đi trễ', 'value' => $cards['lateRate'], 'unit' => '%'],
            ['id' => 'm6', 'metric' => 'Tỷ lệ vắng', 'value' => $cards['absentRate'], 'unit' => '%'],
        ];

        return [
            'title' => 'Dashboard',
            'sheetName' => 'Chi so',
            'fileBase' => 'dashboard',
            'periodLabel' => $periodLabel,
            'sourcePage' => '/manager/dashboard',
            'columns' => [
                ['key' => 'metric', 'label' => 'Chỉ số', 'width' => 28],
                ['key' => 'value', 'label' => 'Giá trị', 'align' => 'right', 'format' => 'number', 'width' => 18],
                ['key' => 'unit', 'label' => 'Đơn vị', 'width' => 10],
            ],
            'rows' => $metrics,
            'totalRows' => count($metrics),
        ];
    }

    /**
     * Xuất file Excel chuyên nghiệp với PhpSpreadsheet:
     * - Sheet 1: Tổng quan báo cáo (Thẻ chỉ số + 3 Biểu đồ Native Excel)
     * - Sheet 2: Chi tiết giờ làm (có công thức SUM)
     * - Sheet 3: Chi tiết chi phí lương (dữ liệu tính lương chuẩn, không lộ dữ liệu nhạy cảm)
     * - Sheet 4: Chi tiết chấm công (đối soát chi tiết)
     */
    public function exportExcel(string $period = 'week', ?string $from = null, ?string $to = null, string $roleTag = 'all', ?string $userName = 'Quản lý'): Spreadsheet
    {
        [$startDate, $endDate, $periodLabel] = $this->resolvePeriod($period, $from, $to);
        $roleLabel = ($roleTag === 'all' || trim($roleTag) === '') ? 'Tất cả vị trí công việc' : $roleTag;

        // Lấy dữ liệu 4 phần
        $overview = $this->getOverview($period, $from, $to, $roleTag);
        $staffList = $this->getFilteredStaff($roleTag);
        $hoursData = $this->buildHoursData($startDate, $endDate, $periodLabel, $staffList);
        $payrollData = $this->buildPayrollData($startDate, $endDate, $periodLabel, $roleTag);
        $attendanceData = $this->buildAttendanceData($startDate, $endDate, $periodLabel, $staffList->pluck('nhan_vien_id')->toArray());

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getDefaultStyle()->getFont()->setName('Segoe UI')->setSize(10);

        // =========================================================================
        // SHEET 1: TỔNG QUAN BÁO CÁO (KPIs + 3 NATIVE EXCEL CHARTS)
        // =========================================================================
        $s1 = $spreadsheet->getActiveSheet();
        $s1->setTitle('Tong quan bao cao');

        // Tiêu đề báo cáo
        $s1->mergeCells('A1:V1');
        $s1->setCellValue('A1', 'SMART SCHEDULING – MANAGEMENT REPORT');
        $s1->getStyle('A1')->getFont()->setSize(16)->setBold(true)->getColor()->setARGB('FFFFFFFF');
        $s1->getStyle('A1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF1E293B');
        $s1->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $s1->getRowDimension(1)->setRowHeight(40);

        // Thông tin chung
        $s1->setCellValue('A3', 'Thời gian báo cáo:');
        $s1->setCellValue('B3', $periodLabel);
        $s1->setCellValue('A4', 'Vị trí công việc:');
        $s1->setCellValue('B4', $roleLabel);
        $s1->setCellValue('D3', 'Ngày xuất báo cáo:');
        $s1->setCellValue('E3', Carbon::now()->format('d/m/Y H:i:s'));
        $s1->setCellValue('D4', 'Người lập báo cáo:');
        $s1->setCellValue('E4', $userName ?: 'Quản lý hệ thống');

        $s1->getStyle('A3:A4')->getFont()->setBold(true);
        $s1->getStyle('D3:D4')->getFont()->setBold(true);

        // Bảng thẻ chỉ số (KPIs)
        $kpiHeaders = ['Tổng giờ làm thực tế', 'Tổng giờ làm theo lịch', 'Tổng chi phí lương', 'Tổng số ca hoàn thành', 'Tỷ lệ đi trễ', 'Tỷ lệ vắng'];
        $c = $overview['cards'];
        $kpiValues = [
            $c['actualHours'],
            $c['scheduledHours'],
            $c['payrollCost'],
            $c['totalShifts'],
            $c['lateRate'] / 100.0,
            $c['absentRate'] / 100.0,
        ];

        for ($col = 0; $col < 6; $col++) {
            $colLetter = chr(ord('A') + $col);
            $s1->setCellValue($colLetter . '7', $kpiHeaders[$col]);
            $s1->setCellValue($colLetter . '8', $kpiValues[$col]);
        }

        // Định dạng KPI Table
        $s1->getStyle('A7:F7')->getFont()->setBold(true)->setSize(10)->getColor()->setARGB('FF1E293B');
        $s1->getStyle('A7:F7')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFF1F5F9');
        $s1->getStyle('A7:F7')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $s1->getStyle('A8:F8')->getFont()->setBold(true)->setSize(13)->getColor()->setARGB('FF0F172A');
        $s1->getStyle('A8:F8')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $s1->getRowDimension(7)->setRowHeight(24);
        $s1->getRowDimension(8)->setRowHeight(28);

        $s1->getStyle('A8:B8')->getNumberFormat()->setFormatCode('#,##0.0 "giờ"');
        $s1->getStyle('C8')->getNumberFormat()->setFormatCode('#,##0 "VNĐ"');
        $s1->getStyle('D8')->getNumberFormat()->setFormatCode('#,##0 "ca"');
        $s1->getStyle('E8:F8')->getNumberFormat()->setFormatCode('0.0%');

        $s1->getStyle('A7:F8')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFE2E8F0');

        // Bảng dữ liệu chấm công cho biểu đồ Doughnut đặt tại V25:W28
        $s1->setCellValue('U25', 'Trạng thái');
        $s1->setCellValue('V25', 'Số ca');
        $s1->setCellValue('U26', 'Đúng giờ');
        $s1->setCellValue('V26', max(0, $overview['charts']['attendance'][0]['value'] ?? 0));
        $s1->setCellValue('U27', 'Đi trễ');
        $s1->setCellValue('V27', max(0, $overview['charts']['attendance'][1]['value'] ?? 0));
        $s1->setCellValue('U28', 'Vắng mặt');
        $s1->setCellValue('V28', max(0, $overview['charts']['attendance'][2]['value'] ?? 0));

        // =========================================================================
        // SHEET 2: CHI TIẾT GIỜ LÀM (Chi tiet gio lam)
        // =========================================================================
        $s2 = $spreadsheet->createSheet();
        $s2->setTitle('Chi tiet gio lam');

        $s2->mergeCells('A1:I1');
        $s2->setCellValue('A1', 'CHI TIẾT GIỜ LÀM VIỆC THEO NHÂN VIÊN (' . mb_strtoupper($periodLabel, 'UTF-8') . ')');
        $s2->getStyle('A1')->getFont()->setSize(13)->setBold(true)->getColor()->setARGB('FF1E293B');
        $s2->getRowDimension(1)->setRowHeight(28);

        $hoursCols = ['Mã NV', 'Tên nhân viên', 'Vị trí công việc', 'Số ca', 'Giờ theo lịch', 'Giờ thực tế', 'Chênh lệch', 'Giờ ngày lễ'];
        for ($i = 0; $i < count($hoursCols); $i++) {
            $colLetter = chr(ord('A') + $i);
            $s2->setCellValue($colLetter . '3', $hoursCols[$i]);
        }
        $s2->getStyle('A3:H3')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
        $s2->getStyle('A3:H3')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF2563EB');
        $s2->getStyle('A3:H3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $rowIdx = 4;
        foreach ($hoursData['rows'] as $hr) {
            $s2->setCellValue('A' . $rowIdx, $hr['code']);
            $s2->setCellValue('B' . $rowIdx, $hr['name']);
            $s2->setCellValue('C' . $rowIdx, $hr['roleTag']);
            $s2->setCellValue('D' . $rowIdx, $hr['shiftCount']);
            $s2->setCellValue('E' . $rowIdx, $hr['scheduledHours']);
            $s2->setCellValue('F' . $rowIdx, $hr['actualHours']);
            $s2->setCellValue('G' . $rowIdx, "=F{$rowIdx}-E{$rowIdx}");
            $s2->setCellValue('H' . $rowIdx, $hr['holidayHours']);

            if ($rowIdx % 2 === 1) {
                $s2->getStyle("A{$rowIdx}:H{$rowIdx}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFF8FAFC');
            }
            $rowIdx++;
        }

        $lastHoursDataRow = max(4, $rowIdx - 1);

        // Dòng tổng cộng
        $s2->setCellValue('A' . $rowIdx, 'Tổng cộng');
        $s2->mergeCells("A{$rowIdx}:C{$rowIdx}");
        $s2->setCellValue('D' . $rowIdx, "=SUM(D4:D{$lastHoursDataRow})");
        $s2->setCellValue('E' . $rowIdx, "=SUM(E4:E{$lastHoursDataRow})");
        $s2->setCellValue('F' . $rowIdx, "=SUM(F4:F{$lastHoursDataRow})");
        $s2->setCellValue('G' . $rowIdx, "=SUM(G4:G{$lastHoursDataRow})");
        $s2->setCellValue('H' . $rowIdx, "=SUM(H4:H{$lastHoursDataRow})");

        $s2->getStyle("A{$rowIdx}:H{$rowIdx}")->getFont()->setBold(true);
        $s2->getStyle("A{$rowIdx}:H{$rowIdx}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFE2E8F0');
        $s2->getStyle("D4:D{$rowIdx}")->getNumberFormat()->setFormatCode('#,##0');
        $s2->getStyle("E4:F{$rowIdx}")->getNumberFormat()->setFormatCode('#,##0.0 "giờ"');
        $s2->getStyle("G4:G{$rowIdx}")->getNumberFormat()->setFormatCode('+0.0;-0.0;0.0');
        $s2->getStyle("H4:H{$rowIdx}")->getNumberFormat()->setFormatCode('#,##0.0 "giờ"');
        $s2->getStyle("A3:H{$rowIdx}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFCBD5E1');

        foreach (range('A', 'H') as $col) {
            $s2->getColumnDimension($col)->setAutoSize(true);
        }

        // =========================================================================
        // SHEET 3: CHI TIẾT CHI PHÍ LƯƠNG (Chi tiet chi phi luong)
        // =========================================================================
        $s3 = $spreadsheet->createSheet();
        $s3->setTitle('Chi tiet chi phi luong');

        $s3->mergeCells('A1:I1');
        $s3->setCellValue('A1', 'CHI TIẾT CHI PHÍ LƯƠNG NHÂN VIÊN (' . strtoupper($periodLabel) . ')');
        $s3->getStyle('A1')->getFont()->setSize(13)->setBold(true)->getColor()->setARGB('FF1E293B');
        $s3->getRowDimension(1)->setRowHeight(28);

        $payrollCols = ['Mã NV', 'Tên nhân viên', 'Vị trí công việc', 'Số ca làm', 'Lương giờ thường', 'Phụ trội hệ số ca', 'Tiền ngày lễ', 'Thưởng ca mở', 'Tổng chi phí lương'];
        for ($i = 0; $i < count($payrollCols); $i++) {
            $colLetter = chr(ord('A') + $i);
            $s3->setCellValue($colLetter . '3', $payrollCols[$i]);
        }
        $s3->getStyle('A3:I3')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
        $s3->getStyle('A3:I3')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF0D9488');
        $s3->getStyle('A3:I3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $rowIdx = 4;
        foreach ($payrollData['rows'] as $pr) {
            $s3->setCellValue('A' . $rowIdx, $pr['code']);
            $s3->setCellValue('B' . $rowIdx, $pr['name']);
            $s3->setCellValue('C' . $rowIdx, $pr['roleTag']);
            $s3->setCellValue('D' . $rowIdx, $pr['shiftCount']);
            $s3->setCellValue('E' . $rowIdx, $pr['basePay']);
            $s3->setCellValue('F' . $rowIdx, $pr['shiftCoefPay'] ?? 0);
            $s3->setCellValue('G' . $rowIdx, $pr['holidayPay']);
            $s3->setCellValue('H' . $rowIdx, $pr['openShiftBonus']);
            $s3->setCellValue('I' . $rowIdx, "=E{$rowIdx}+F{$rowIdx}+G{$rowIdx}+H{$rowIdx}");

            if ($rowIdx % 2 === 1) {
                $s3->getStyle("A{$rowIdx}:I{$rowIdx}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFF0FDFA');
            }
            $rowIdx++;
        }

        $lastPayrollDataRow = max(4, $rowIdx - 1);

        // Dòng tổng cộng
        $s3->setCellValue('A' . $rowIdx, 'Tổng cộng');
        $s3->mergeCells("A{$rowIdx}:C{$rowIdx}");
        $s3->setCellValue('D' . $rowIdx, "=SUM(D4:D{$lastPayrollDataRow})");
        $s3->setCellValue('E' . $rowIdx, "=SUM(E4:E{$lastPayrollDataRow})");
        $s3->setCellValue('F' . $rowIdx, "=SUM(F4:F{$lastPayrollDataRow})");
        $s3->setCellValue('G' . $rowIdx, "=SUM(G4:G{$lastPayrollDataRow})");
        $s3->setCellValue('H' . $rowIdx, "=SUM(H4:H{$lastPayrollDataRow})");
        $s3->setCellValue('I' . $rowIdx, "=SUM(I4:I{$lastPayrollDataRow})");

        $s3->getStyle("A{$rowIdx}:I{$rowIdx}")->getFont()->setBold(true);
        $s3->getStyle("A{$rowIdx}:I{$rowIdx}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFE2E8F0');
        $s3->getStyle("D4:D{$rowIdx}")->getNumberFormat()->setFormatCode('#,##0');
        $s3->getStyle("E4:I{$rowIdx}")->getNumberFormat()->setFormatCode('#,##0 "VNĐ"');
        $s3->getStyle("A3:I{$rowIdx}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFCBD5E1');

        foreach (range('A', 'I') as $col) {
            $s3->getColumnDimension($col)->setAutoSize(true);
        }

        // =========================================================================
        // SHEET 4: CHI TIẾT CHẤM CÔNG (Chi tiet cham cong)
        // =========================================================================
        $s4 = $spreadsheet->createSheet();
        $s4->setTitle('Chi tiet cham cong');

        $s4->mergeCells('A1:H1');
        $s4->setCellValue('A1', 'CHI TIẾT ĐỐI SOÁT CHẤM CÔNG VÀ GIỜ LÀM (' . strtoupper($periodLabel) . ')');
        $s4->getStyle('A1')->getFont()->setSize(13)->setBold(true)->getColor()->setARGB('FF1E293B');
        $s4->getRowDimension(1)->setRowHeight(28);

        $attCols = ['Mã NV', 'Tên nhân viên', 'Ngày làm', 'Ca làm', 'Giờ vào', 'Giờ ra', 'Trạng thái chấm công', 'Số phút trễ'];
        for ($i = 0; $i < count($attCols); $i++) {
            $colLetter = chr(ord('A') + $i);
            $s4->setCellValue($colLetter . '3', $attCols[$i]);
        }
        $s4->getStyle('A3:H3')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
        $s4->getStyle('A3:H3')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF4F46E5');
        $s4->getStyle('A3:H3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $rowIdx = 4;
        foreach ($attendanceData['rows'] as $ar) {
            $s4->setCellValue('A' . $rowIdx, $ar['code']);
            $s4->setCellValue('B' . $rowIdx, $ar['name']);
            $s4->setCellValue('C' . $rowIdx, $ar['date']);
            $s4->setCellValue('D' . $rowIdx, $ar['shift']);
            $s4->setCellValue('E' . $rowIdx, $ar['checkIn'] ?: '—');
            $s4->setCellValue('F' . $rowIdx, $ar['checkOut'] ?: '—');
            $s4->setCellValue('G' . $rowIdx, $ar['status']);
            $s4->setCellValue('H' . $rowIdx, $ar['lateMin']);

            if ($rowIdx % 2 === 1) {
                $s4->getStyle("A{$rowIdx}:H{$rowIdx}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFEEF2FF');
            }
            $rowIdx++;
        }

        $lastAttDataRow = max(4, $rowIdx - 1);
        $s4->getStyle("H4:H{$lastAttDataRow}")->getNumberFormat()->setFormatCode('#,##0');
        $s4->getStyle("A3:H{$lastAttDataRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFCBD5E1');

        foreach (range('A', 'H') as $col) {
            $s4->getColumnDimension($col)->setAutoSize(true);
        }

        // =========================================================================
        // GẮN 3 BIỂU ĐỒ NATIVE EXCEL VÀO SHEET 1 (TỔNG QUAN)
        // =========================================================================
        $numPayrollItems = max(1, count($payrollData['rows']));
        $numHoursItems = max(1, count($hoursData['rows']));

        // 1. Biểu đồ cột: Chi phí lương theo nhân viên (liên kết sang Sheet 3)
        if ($lastPayrollDataRow >= 4 && count($payrollData['rows']) > 0) {
            $cat1 = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, '\'Chi tiet chi phi luong\'!$B$4:$B$' . $lastPayrollDataRow, null, $numPayrollItems)];
            $val1 = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, '\'Chi tiet chi phi luong\'!$H$4:$H$' . $lastPayrollDataRow, null, $numPayrollItems)];
            $series1 = new DataSeries(
                DataSeries::TYPE_BARCHART,
                DataSeries::GROUPING_CLUSTERED,
                [0],
                [],
                $cat1,
                $val1
            );
            $series1->setPlotDirection(DataSeries::DIRECTION_COL);
            $chart1 = new Chart(
                'chart_payroll',
                new Title('Chi phí lương theo nhân viên (VNĐ)'),
                null,
                new PlotArea(null, [$series1])
            );
            $chart1->setTopLeftPosition('A11');
            $chart1->setBottomRightPosition('G25');
            $s1->addChart($chart1);
        }

        // 2. Biểu đồ cột nhóm: Giờ làm theo lịch và giờ làm thực tế của từng nhân viên (liên kết sang Sheet 2)
        if ($lastHoursDataRow >= 4 && count($hoursData['rows']) > 0) {
            $cat2 = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, '\'Chi tiet gio lam\'!$B$4:$B$' . $lastHoursDataRow, null, $numHoursItems)];
            $val2 = [
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, '\'Chi tiet gio lam\'!$E$4:$E$' . $lastHoursDataRow, null, $numHoursItems),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, '\'Chi tiet gio lam\'!$F$4:$F$' . $lastHoursDataRow, null, $numHoursItems),
            ];
            $labels2 = [
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, '\'Chi tiet gio lam\'!$E$3', null, 1),
                new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, '\'Chi tiet gio lam\'!$F$3', null, 1),
            ];
            $series2 = new DataSeries(
                DataSeries::TYPE_BARCHART,
                DataSeries::GROUPING_CLUSTERED,
                range(0, count($val2) - 1),
                $labels2,
                $cat2,
                $val2
            );
            $series2->setPlotDirection(DataSeries::DIRECTION_COL);
            $chart2 = new Chart(
                'chart_hours',
                new Title('Giờ làm theo lịch so với giờ thực tế'),
                new Legend(Legend::POSITION_TOPRIGHT),
                new PlotArea(null, [$series2])
            );
            $chart2->setTopLeftPosition('H11');
            $chart2->setBottomRightPosition('O25');
            $s1->addChart($chart2);
        }

        // 3. Biểu đồ Doughnut: Tình hình chấm công
        $totalAttShifts = ($overview['cards']['totalShifts'] ?? 0) + ($overview['cards']['absentCount'] ?? 0);
        if ($totalAttShifts > 0) {
            $cat3 = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, '\'Tong quan bao cao\'!$U$26:$U$28', null, 3)];
            $val3 = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, '\'Tong quan bao cao\'!$V$26:$V$28', null, 3)];
            $series3 = new DataSeries(
                DataSeries::TYPE_DOUGHNUTCHART,
                null,
                [0],
                [],
                $cat3,
                $val3
            );
            $chart3 = new Chart(
                'chart_attendance',
                new Title('Tình hình chấm công'),
                new Legend(Legend::POSITION_RIGHT),
                new PlotArea(null, [$series3])
            );
            $chart3->setTopLeftPosition('P11');
            $chart3->setBottomRightPosition('V25');
            $s1->addChart($chart3);
        }

        // Tự căn chỉnh độ rộng cột Sheet 1
        foreach (range('A', 'F') as $col) {
            $s1->getColumnDimension($col)->setWidth(22);
        }
        $s1->getColumnDimension('G')->setWidth(4);
        foreach (range('H', 'N') as $col) {
            $s1->getColumnDimension($col)->setWidth(18);
        }
        $s1->getColumnDimension('O')->setWidth(4);
        foreach (range('P', 'V') as $col) {
            $s1->getColumnDimension($col)->setWidth(16);
        }

        // Trở về Sheet 1 khi người dùng mở file
        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }
}

