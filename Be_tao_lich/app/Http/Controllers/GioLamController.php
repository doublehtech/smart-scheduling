<?php

namespace App\Http\Controllers;

use App\Models\ChamCong;
use App\Models\NhanVien;
use App\Models\PhanCongCa;
use App\Models\RoleTag;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Tổng hợp giờ làm (Manager): giờ theo lịch so với giờ thực tế (chấm công).
 *   - Giờ theo lịch = tổng thời lượng các ca đã phân công (ASSIGNED/CONFIRMED) trong kỳ
 *   - Giờ thực tế   = tổng (giờ ra - giờ vào) của các lượt chấm công đã đủ giờ vào + giờ ra
 *   - Giờ ca đêm    = giờ thực tế của các ca có hệ số lương > 1
 *   - Ca "vắng mặt" = ca đã kết thúc nhưng không có chấm công giờ vào
 */
class GioLamController extends Controller
{
    private const VALID_STATUS = ['ASSIGNED', 'CONFIRMED'];

    private function range(Request $request): array
    {
        $from = $request->input('from');
        $to = $request->input('to');
        if (!$from || !$to || !strtotime($from) || !strtotime($to)) {
            $from = Carbon::now()->startOfWeek()->format('Y-m-d');
            $to = Carbon::now()->endOfWeek()->format('Y-m-d');
        }
        $f = Carbon::parse($from)->format('Y-m-d');
        $t = Carbon::parse($to)->format('Y-m-d');
        if ($f > $t) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json(['status' => false, 'message' => 'Khoảng ngày không hợp lệ: ngày bắt đầu phải trước hoặc bằng ngày kết thúc.'], 422));
        }
        return [$f, $t];
    }

    /** Số giờ (theo lịch) của ca nằm trong khung ban đêm 22:00 - 06:00 */
    private function gioBanDem(Carbon $start, Carbon $end): float
    {
        $min = 0;
        for ($c = $start->copy(); $c->lt($end); $c->addMinute()) {
            $h = (int) $c->format('G');
            if ($h >= 22 || $h < 6) {
                $min++;
            }
        }
        return round($min / 60, 2);
    }

    /** Thời điểm bắt đầu / kết thúc của một ca phân công */
    private function khungGio(PhanCongCa $pc): array
    {
        $ngay = Carbon::parse($pc->ngay_lam)->format('Y-m-d');
        $start = Carbon::parse($ngay . ' ' . $pc->caMau->gio_bat_dau);
        $end = Carbon::parse($ngay . ' ' . $pc->caMau->gio_ket_thuc);
        if ($pc->caMau->is_overnight) {
            $end->addDay();
        }
        return [$start, $end];
    }

    /** Tính chi tiết 1 ca: giờ lịch, giờ thực tế, trạng thái */
    private function tinhCa(PhanCongCa $pc, $chamCong, Carbon $now): array
    {
        $cm = $pc->caMau;
        [$start, $end] = $this->khungGio($pc);
        $scheduled = round($cm->thoi_luong_phut / 60, 2);
        $coef = max(1.0, (float) ($cm->he_so_luong ?? 1));

        $vao = $chamCong && $chamCong->gio_vao ? Carbon::parse($chamCong->gio_vao) : null;
        $ra = $chamCong && $chamCong->gio_ra ? Carbon::parse($chamCong->gio_ra) : null;

        $actual = 0.0;
        $status = 'On-Time';
        $absent = false;
        $missing = false;
        $upcoming = false;

        if ($vao && $ra && $ra->gt($vao)) {
            $actual = round($vao->diffInMinutes($ra) / 60, 2);
            if ($vao->gt($start->copy()->addMinutes(\App\Models\RangBuoc::gracePeriodMin()))) {
                $status = 'Late';
            } elseif ($ra->lt($end->copy()->subMinutes(\App\Models\RangBuoc::gracePeriodMin()))) {
                $status = 'Early-Departure';
            }
        } elseif ($vao) {
            // Có giờ vào nhưng chưa có giờ ra
            $missing = $end->lte($now);
            $status = $missing ? 'Missing-Checkout' : 'On-Time';
        } elseif ($end->lte($now)) {
            $absent = true;
            $status = 'Absent';
        } else {
            $upcoming = true;
            $status = 'Upcoming';
        }

        return [
            'scheduled' => $scheduled,
            'actual' => $actual,
            'coef' => $coef,
            'night' => $coef > 1,
            'status' => $status,
            'absent' => $absent,
            'missing' => $missing,
            'upcoming' => $upcoming,
            'vao' => $vao,
            'ra' => $ra,
            'start' => $start,
            'end' => $end,
        ];
    }

    private function layCa(string $from, string $to, ?int $nhanVienId = null)
    {
        $q = PhanCongCa::with('caMau')
            ->whereBetween('ngay_lam', [$from, $to])
            ->whereIn('trang_thai', self::VALID_STATUS);
        if ($nhanVienId) {
            $q->where('nhan_vien_id', $nhanVienId);
        }
        $list = $q->orderBy('ngay_lam')->get()->filter(fn($pc) => $pc->caMau)->values();

        // Gộp chấm công theo ca phân công (lấy bản ghi mới nhất)
        $cc = ChamCong::whereIn('phan_cong_ca_id', $list->pluck('phan_cong_ca_id'))
            ->orderBy('cham_cong_id')
            ->get()
            ->keyBy('phan_cong_ca_id');

        return [$list, $cc];
    }

    /** GET /api/work-hours/options : danh sách nhân viên + vai trò cho bộ lọc */
    public function options()
    {
        $nvs = NhanVien::with('roleTag')->where('trang_thai', '!=', 'RESIGNED')->orderBy('nhan_vien_id')->get();
        $employees = $nvs->map(fn($nv) => [
            'id' => $nv->ma_nhan_vien,
            'name' => $nv->ho_ten,
            'roleTag' => $nv->roleTag->ten_role ?? '',
        ])->values();
        $roleTags = RoleTag::where('ten_role', '!=', 'Quản lý')->orderBy('role_tag_id')->pluck('ten_role')->filter()->values();

        return response()->json(['status' => true, 'employees' => $employees, 'roleTags' => $roleTags]);
    }

    /** GET /api/work-hours?from=&to=&employeeId=&roleTag= */
    public function index(Request $request)
    {
        try {
            [$from, $to] = $this->range($request);
            [$list, $cc] = $this->layCa($from, $to);
            $now = Carbon::now();

            $nvs = NhanVien::with('roleTag')->where('trang_thai', '!=', 'RESIGNED')->get()->keyBy('nhan_vien_id');
            $employeeId = $request->input('employeeId');
            $roleTag = $request->input('roleTag');

            $rows = [];
            foreach ($list->groupBy('nhan_vien_id') as $nvId => $shifts) {
                $nv = $nvs->get($nvId);
                if (!$nv) {
                    continue;
                }
                $role = $nv->roleTag->ten_role ?? '';
                if ($employeeId && $employeeId !== 'all' && $nv->ma_nhan_vien !== $employeeId) {
                    continue;
                }
                if ($roleTag && $roleTag !== 'all' && $role !== $roleTag) {
                    continue;
                }

                $sched = $actual = $night = $holidayH = 0.0;
                $holidayDates = collect(app(\App\Services\BangLuongService::class)->getHolidaySettings()['holidays'] ?? [])->pluck('date')->all();
                $absent = $late = 0;
                foreach ($shifts as $pc) {
                    $t = $this->tinhCa($pc, $cc->get($pc->phan_cong_ca_id), $now);
                    $sched += $t['scheduled'];
                    $actual += $t['actual'];
                    $night += $this->gioBanDem($t['start'], $t['end']);
                    if (in_array($t['start']->format('Y-m-d'), $holidayDates, true)) {
                        $holidayH += $t['scheduled'];
                    }
                    if ($t['absent']) {
                        $absent++;
                    }
                    if ($t['status'] === 'Late') {
                        $late++;
                    }
                }

                $rows[] = [
                    'id' => $nv->ma_nhan_vien,
                    'employeeId' => $nv->ma_nhan_vien,
                    'nhanVienId' => $nv->nhan_vien_id,
                    'name' => $nv->ho_ten,
                    'avatar' => $nv->hinh_anh,
                    'roleTag' => $role,
                    'contract' => strtoupper((string) $nv->loai_hop_dong) === 'FULL_TIME' ? 'Full-time' : 'Part-time',
                    'shiftCount' => $shifts->count(),
                    'scheduledHours' => round($sched, 1),
                    'actualHours' => round($actual, 1),
                    'nightHours' => round($night, 1),
                    'holidayHours' => round($holidayH, 1),
                    'absentCount' => $absent,
                    'lateCount' => $late,
                ];
            }
            usort($rows, fn($a, $b) => strcmp($a['employeeId'], $b['employeeId']));

            return response()->json([
                'status' => true,
                'from' => $from,
                'to' => $to,
                'rows' => $rows,
            ]);
        } catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json(['status' => false, 'message' => 'Lỗi tổng hợp giờ làm: ' . $e->getMessage()], 500);
        }
    }

    /** GET /api/work-hours/{maNhanVien}?from=&to= : chi tiết từng ca */
    public function show(Request $request, $id)
    {
        try {
            [$from, $to] = $this->range($request);
            $nvId = (int) preg_replace('/\D/', '', (string) $id);
            [$list, $cc] = $this->layCa($from, $to, $nvId);
            $now = Carbon::now();

            $shifts = [];
            foreach ($list as $pc) {
                $t = $this->tinhCa($pc, $cc->get($pc->phan_cong_ca_id), $now);
                $actualText = $t['vao']
                    ? $t['vao']->format('H:i') . ' - ' . ($t['ra'] ? $t['ra']->format('H:i') : '--:--')
                    : '—';
                $shifts[] = [
                    'id' => $pc->phan_cong_ca_id,
                    'date' => Carbon::parse($pc->ngay_lam)->format('d/m/Y'),
                    'iso' => Carbon::parse($pc->ngay_lam)->format('Y-m-d'),
                    'shiftName' => $pc->caMau->ten_ca,
                    'scheduled' => substr($pc->caMau->gio_bat_dau, 0, 5) . ' - ' . substr($pc->caMau->gio_ket_thuc, 0, 5),
                    'actual' => $actualText,
                    'scheduledHours' => $t['scheduled'],
                    'actualHours' => $t['actual'],
                    'status' => $t['status'],
                    'absent' => $t['absent'],
                    'missing' => $t['missing'],
                    'coefficient' => $t['coef'],
                ];
            }

            return response()->json(['status' => true, 'shifts' => $shifts]);
        } catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json(['status' => false, 'message' => 'Lỗi tải chi tiết giờ làm: ' . $e->getMessage()], 500);
        }
    }
}
