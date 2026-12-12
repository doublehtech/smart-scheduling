<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use Carbon\Carbon;
use App\Models\NhanVien;
use App\Models\CaMau;
use App\Models\RoleTag;
use App\Models\NhuCauCa;
use App\Models\TuanDangKy;
use App\Models\DangKyCaKhaDung;
use App\Models\YeuCauNghi;
use App\Services\ThongBaoService;
use App\Models\RangBuoc;
use App\Models\LichLamViec;
use App\Models\PhanCongCa;
use App\Support\MaCa;

class XepLichController extends Controller
{
    /**
     * 1. Lấy dữ liệu thực tế từ MySQL để chuẩn bị cho Solver Python OR-Tools
     */
    public function layDuLieuXepLich(string $weekMonday): array
    {
        $mon = Carbon::parse($weekMonday);
        $sun = $mon->copy()->addDays(6);
        $monDate = $mon->format('Y-m-d');
        $sunDate = $sun->format('Y-m-d');

        // A. Ca mẫu đang hoạt động
        $shifts = CaMau::where('trang_thai', 'ACTIVE')
            ->orderBy('gio_bat_dau', 'asc')
            ->get()
            ->map(function ($s) {
                $start = $s->gio_bat_dau;
                $end = $s->gio_ket_thuc;
                // Mã ca không trùng (ca đêm có mã riêng, không bị gộp với ca sáng)
                $code = MaCa::cua((int) $s->ca_mau_id, $s->ten_ca, $start);

                $sMin = (int)substr($start, 0, 2) * 60 + (int)substr($start, 3, 2);
                $eMin = (int)substr($end, 0, 2) * 60 + (int)substr($end, 3, 2);
                if ($eMin <= $sMin) $eMin += 1440;
                $duration = round(($eMin - $sMin) / 60.0, 2);

                return [
                    'id'             => (int)$s->ca_mau_id,
                    'code'           => $code,
                    'name'           => $s->ten_ca,
                    'start_time'     => $start,
                    'end_time'       => $end,
                    'duration_hours' => $duration,
                    'status'         => 'ACTIVE',
                ];
            })
            ->toArray();

        // B. Danh mục vai trò nhân viên (loại trừ Quản lý)
        $roles = RoleTag::where('trang_thai', 'ACTIVE')
            ->whereNotIn('ten_role', ['Quản lý', 'Manager'])
            ->orderBy('role_tag_id', 'asc')
            ->get()
            ->map(fn($r) => [
                'id'   => (int)$r->role_tag_id,
                'name' => $r->ten_role,
            ])
            ->toArray();

        // C. Danh sách nhân viên STAFF đang hoạt động
        $employees = NhanVien::select('nhan_viens.*')
            ->join('tai_khoans', 'nhan_viens.tai_khoan_id', '=', 'tai_khoans.tai_khoan_id')
            ->where('tai_khoans.vai_tro', 'STAFF')
            ->where('nhan_viens.trang_thai', 'ACTIVE')
            // Tài khoản bị khóa không đăng nhập / chấm công được: không đưa vào xếp lịch
            ->where('tai_khoans.trang_thai', '!=', 'LOCKED')
            ->orderBy('nhan_viens.nhan_vien_id', 'asc')
            ->get()
            ->map(function ($nv) {
                $empCode = 'NV' . str_pad($nv->nhan_vien_id, 3, '0', STR_PAD_LEFT);
                return [
                    'id'             => (int)$nv->nhan_vien_id,
                    'code'           => $empCode,
                    'name'           => $nv->ho_ten,
                    'role_tag_id'    => (int)$nv->role_tag_id,
                    'contract_type'  => $nv->loai_hop_dong ?? 'FULLTIME',
                    'max_hours_week' => 40.0,
                    'status'         => 'ACTIVE',
                ];
            })
            ->toArray();

        // D. Nhu cầu nhân sự (từ bảng nhu_cau_cas)
        $demandsQuery = NhuCauCa::whereBetween('ngay_lam', [$monDate, $sunDate])->get();

        // Nếu tuần này chưa có nhu cầu, tự động gọi ScheduleController tạo nhu cầu mặc định
        if ($demandsQuery->isEmpty()) {
            $scheduleCtrl = new ScheduleController();
            $scheduleCtrl->getInputConfig(new Request(['weekMonday' => $weekMonday]));
            $demandsQuery = NhuCauCa::whereBetween('ngay_lam', [$monDate, $sunDate])->get();
        }

        // Vai trò đang tắt: bỏ định biên cũ của vai trò đó (quản lý không còn thấy / chỉnh được trong cấu hình định biên)
        $vaiTroDangBat = collect($roles)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $demandsQuery = $demandsQuery->filter(fn ($nc) => in_array((int) $nc->role_tag_id, $vaiTroDangBat, true))->values();

        $demands = $demandsQuery->map(function ($nc) use ($mon) {
            $dayIdx = $mon->diffInDays(Carbon::parse($nc->ngay_lam));
            return [
                'date'           => $nc->ngay_lam,
                'day_index'      => (int)$dayIdx,
                'shift_id'       => (int)$nc->ca_mau_id,
                'role_tag_id'    => (int)$nc->role_tag_id,
                'required_count' => (int)$nc->so_luong_can,
            ];
        })->toArray();

        // E. Đăng ký khả năng làm việc (Rảnh / Bận)
        $tuanMap = TuanDangKy::where('tu_ngay', $weekMonday)->pluck('tuan_dang_ky_id', 'nhan_vien_id');
        $availabilities = [];

        if ($tuanMap->isNotEmpty()) {
            $dangKys = DangKyCaKhaDung::whereIn('tuan_dang_ky_id', $tuanMap->values())->get();
            $tuanToEmp = array_flip($tuanMap->toArray());

            foreach ($dangKys as $dk) {
                $empId = $tuanToEmp[$dk->tuan_dang_ky_id] ?? null;
                if ($empId) {
                    $dayIdx = (int)$dk->thu_trong_tuan - 1; // 1=T2 -> 0, ..., 7=CN -> 6
                    $st = in_array(strtoupper($dk->trang_thai), ['AVAILABLE', 'RANH']) ? 'AVAILABLE' : 'BUSY';
                    $availabilities[] = [
                        'employee_id' => (int)$empId,
                        'day_index'   => $dayIdx,
                        'shift_id'    => (int)$dk->ca_mau_id,
                        'status'      => $st,
                    ];
                }
            }
        }

        // F. Đơn nghỉ phép đã duyệt
        $leavesQuery = YeuCauNghi::whereIn('trang_thai', ['APPROVED', 'DA_DUYET'])
            ->where('tu_ngay', '<=', $sunDate)
            ->where('den_ngay', '>=', $monDate)
            ->get();

        $approvedLeaves = [];
        foreach ($leavesQuery as $al) {
            $startL = Carbon::parse(max($al->tu_ngay, $monDate));
            $endL = Carbon::parse(min($al->den_ngay, $sunDate));
            while ($startL->lte($endL)) {
                $approvedLeaves[] = [
                    'employee_id' => (int)$al->nhan_vien_id,
                    'date'        => $startL->format('Y-m-d'),
                ];
                $startL->addDay();
            }
        }

        // G. Toàn bộ 11 ràng buộc từ bảng rang_buoc
        $rbs = RangBuoc::where('ma_rang_buoc', '!=', 'GENERAL_SETTINGS')
            ->where('ma_rang_buoc', 'not like', 'WEEKLY_DEMAND_%')
            ->get();

        $constraints = [];
        foreach ($rbs as $rb) {
            $val = is_array($rb->gia_tri) ? $rb->gia_tri : json_decode($rb->gia_tri ?? '', true);
            $enabled = isset($val['enabled']) ? (bool)$val['enabled'] : true;
            $item = [
                'code'     => $rb->ma_rang_buoc,
                'name'     => $rb->ten_rang_buoc,
                'category' => strtoupper($rb->loai_rang_buoc ?? 'HARD'),
                'enabled'  => $enabled,
            ];
            if (isset($val['value'])) $item['value'] = (float)$val['value'];
            if (isset($val['weight'])) $item['weight'] = (float)$val['weight'];
            $constraints[] = $item;
        }

        // Ràng buộc mặc định (giao diện hiển thị 'bật' khi chưa từng lưu) - bổ sung nếu chưa có dòng trong DB
        $defaults = [
            'MIN_REST_HOURS'             => ['HARD', 12],
            'NO_NIGHT_TO_MORNING'        => ['HARD', null],
            'MAX_SHIFTS_PER_DAY'         => ['HARD', 1],
            'MAX_HOURS_PER_DAY'          => ['HARD', 8],
            'MAX_HOURS_PER_WEEK'         => ['HARD', 40],
            'MAX_CONSECUTIVE_DAYS'       => ['HARD', 6],
            'NO_SHIFT_ON_APPROVED_LEAVE' => ['HARD', null],
            'MATCH_ROLE_TAG'             => ['HARD', null],
            'NO_OVERLAP'                 => ['HARD', null],
            'FAIR_WORKING_HOURS'         => ['SOFT', null],
            'BALANCE_WEEKEND_SHIFTS'     => ['SOFT', null],
            'PREFER_STAFF_AVAILABILITY'  => ['SOFT', null],
        ];
        $have = array_column($constraints, 'code');
        foreach ($defaults as $code => [$cat, $val]) {
            if (!in_array($code, $have, true)) {
                $item = ['code' => $code, 'name' => $code, 'category' => $cat, 'enabled' => true];
                if ($val !== null) $item['value'] = (float)$val;
                $constraints[] = $item;
            }
        }

        return [
            'week_monday'     => $weekMonday,
            'shifts'          => $shifts,
            'roles'           => $roles,
            'employees'       => $employees,
            'demands'         => $demands,
            'availabilities'  => $availabilities,
            'approved_leaves' => $approvedLeaves,
            'constraints'     => $constraints,
            'solver_config'   => [
                'max_time_seconds' => 15.0,
                'num_workers'      => 4,
            ],
        ];
    }

    /**
     * 2. Gọi Python Scheduling Service (qua HTTP hoặc CLI fallback)
     */
    public function goiPythonSolver(array $payload): array
    {
        return $this->goiDichVuXepLich('', '--solve', $payload, 'status');
    }

    /**
     * Gọi một chức năng của scheduling-service: qua HTTP, không được thì chạy CLI.
     * $duongDan: '' (xếp lịch), '/giai-thich', '/so-sanh'; $cheDoCli: --solve | --giai-thich | --so-sanh;
     * $khoaBatBuoc: khóa phải có trong JSON kết quả để coi là hợp lệ.
     */
    public function goiDichVuXepLich(string $duongDan, string $cheDoCli, array $payload, string $khoaBatBuoc): array
    {
        $pythonServiceUrl = rtrim(config('services.scheduling.url', 'http://127.0.0.1:8010/api/v1/xep-lich'), '/') . $duongDan;
        $httpTimeout = (int) config('services.scheduling.timeout', 30);

        // 1. Thử gọi qua HTTP tới FastAPI service (với connectTimeout ngắn 3s để fallback nhanh nếu service chưa bật)
        try {
            $response = Http::connectTimeout(3)->timeout($httpTimeout)->post($pythonServiceUrl, $payload);
            if ($response->successful()) {
                $data = $response->json();
                if (is_array($data) && array_key_exists($khoaBatBuoc, $data)) {
                    return $data;
                }
                throw new \Exception('Kết quả JSON từ Python FastAPI không hợp lệ: ' . $response->body());
            }

            Log::warning("FastAPI service tại {$pythonServiceUrl} trả về HTTP {$response->status()}: " . $response->body());
        } catch (\Illuminate\Http\Client\ConnectionException $connEx) {
            Log::info("Không kết nối được tới Python FastAPI service tại {$pythonServiceUrl} (" . $connEx->getMessage() . "). Chuyển sang CLI fallback.");
        } catch (\Exception $httpException) {
            Log::warning("Lỗi khi gọi HTTP tới Python service (" . $httpException->getMessage() . "). Chuyển sang CLI fallback.");
        }

        // 2. Fallback: Chạy Python CLI trực tiếp (không import FastAPI để tránh lỗi Winsock 10106 trên Windows)
        $serviceDir = base_path('../scheduling-service');
        if (!file_exists($serviceDir . '/main.py')) {
            $serviceDir = base_path('scheduling-service');
        }

        $pythonExecutable = config('services.scheduling.python_path', 'python');
        $process = new Process([$pythonExecutable, 'main.py', $cheDoCli], $serviceDir);
        // php artisan serve (Windows) chỉ truyền một số biến môi trường cho tiến trình web:
        // thiếu SystemRoot -> lỗi Winsock; thiếu USERPROFILE/APPDATA -> Python không thấy thư viện cài theo user (pip --user).
        if (DIRECTORY_SEPARATOR === '\\') {
            $sysRoot = getenv('SystemRoot') ?: (getenv('windir') ?: 'C:\\Windows');
            $userProfile = getenv('USERPROFILE');
            if (!$userProfile && preg_match('#^([A-Za-z]:[\\\\/]Users[\\\\/][^\\\\/]+)#i', base_path(), $m)) {
                $userProfile = str_replace('/', '\\', $m[1]);
            }
            $env = ['SystemRoot' => $sysRoot, 'windir' => $sysRoot, 'PYTHONIOENCODING' => 'utf-8'];
            if ($userProfile) {
                $env['USERPROFILE'] = $userProfile;
                $env['APPDATA'] = getenv('APPDATA') ?: $userProfile . '\\AppData\\Roaming';
                $env['LOCALAPPDATA'] = getenv('LOCALAPPDATA') ?: $userProfile . '\\AppData\\Local';
            }
            $process->setEnv($env);
        }
        $process->setInput(json_encode($payload, JSON_UNESCAPED_UNICODE));
        $process->setTimeout(45);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new \Exception('Lỗi thực thi Python OR-Tools Solver (CLI fallback): ' . trim($process->getErrorOutput() . ' ' . $process->getOutput()) . ' [exit ' . $process->getExitCode() . ']');
        }

        $output = json_decode($process->getOutput(), true);
        if (!is_array($output) || !array_key_exists($khoaBatBuoc, $output)) {
            throw new \Exception('Kết quả trả về từ Python Solver không hợp lệ: ' . $process->getOutput());
        }

        return $output;
    }

    /**
     * 3. API Tạo lịch tự động bằng Python OR-Tools
     * Endpoint: POST /api/schedule/auto-generate hoặc /api/xep-lich/tao-tu-dong
     */
    public function taoLichTuDong(Request $request)
    {
        $weekMonday = $request->input('weekMonday') ?? $request->input('week_monday');
        if (!$weekMonday) {
            return response()->json(['status' => false, 'message' => 'Chưa chọn tuần làm việc.'], 422);
        }
        if (!strtotime($weekMonday)) {
            return response()->json(['status' => false, 'message' => 'Ngày bắt đầu tuần (weekMonday) không hợp lệ (định dạng YYYY-MM-DD).'], 422);
        }

        $mon = Carbon::parse($weekMonday);
        $sun = $mon->copy()->addDays(6);
        $monDate = $mon->format('Y-m-d');
        $sunDate = $sun->format('Y-m-d');

        // Kiểm tra xem lịch tuần đã được xác nhận chính thức chưa
        $confirmedSchedule = LichLamViec::where('tu_ngay', '<=', $monDate)
            ->where('den_ngay', '>=', $sunDate)
            ->whereIn('trang_thai', ['CONFIRMED', 'PUBLISHED', 'DA_XAC_NHAN'])
            ->first();

        if ($confirmedSchedule) {
            return response()->json([
                'status'  => false,
                'message' => 'Lịch tuần này đã được xác nhận chính thức, không thể tạo lại.',
            ], 400);
        }

        try {
            // A. Chuẩn bị dữ liệu đầu vào thực tế từ MySQL
            $duLieuDauVao = $this->layDuLieuXepLich($weekMonday);

            if (empty($duLieuDauVao['employees'])) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Không tìm thấy nhân viên (STAFF) nào đang hoạt động trong hệ thống.',
                ], 422);
            }

            if (empty($duLieuDauVao['shifts'])) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Chưa cấu hình ca làm việc mẫu đang hoạt động.',
                ], 422);
            }

            if (empty($duLieuDauVao['demands'])) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Chưa có định biên / nhu cầu nhân sự cho tuần từ ' . Carbon::parse($monDate)->format('d/m/Y') . ' đến ' . Carbon::parse($sunDate)->format('d/m/Y') . '. Vui lòng thiết lập nhu cầu trước khi tạo lịch.',
                ], 422);
            }

            if (empty($duLieuDauVao['availabilities'])) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Chưa có nhân viên nào đăng ký lịch rảnh/bận cho tuần từ ' . Carbon::parse($monDate)->format('d/m/Y') . ' đến ' . Carbon::parse($sunDate)->format('d/m/Y') . '. Vui lòng kiểm tra và gửi đăng ký trước khi tạo lịch.',
                ], 422);
            }

            // B. Gửi sang Python OR-Tools CP-SAT
            $ketQuaSolver = $this->goiPythonSolver($duLieuDauVao);

            $status = $ketQuaSolver['status'] ?? 'UNKNOWN';

            if ($status === 'INFEASIBLE') {
                return response()->json([
                    'status'        => false,
                    'solver_status' => 'INFEASIBLE',
                    'message'       => 'Không tìm thấy phương án thỏa mãn các ràng buộc bắt buộc.',
                    'warnings'      => $ketQuaSolver['warnings'] ?? [],
                ], 422);
            }

            if (!in_array($status, ['OPTIMAL', 'FEASIBLE'])) {
                return response()->json([
                    'status'        => false,
                    'solver_status' => $status,
                    'message'       => 'Lỗi giải bài toán: ' . implode('; ', $ketQuaSolver['warnings'] ?? []),
                ], 500);
            }

            $user = $request->user();
            $managerId = $user ? $user->tai_khoan_id : 1;

            // C. Lưu lịch vào MySQL bằng Database Transaction
            DB::beginTransaction();

            // Tìm hoặc tạo mới bản ghi LichLamViec với trạng thái DRAFT
            $lich = LichLamViec::where('tu_ngay', $monDate)
                ->where('den_ngay', $sunDate)
                ->where('trang_thai', 'DRAFT')
                ->first();

            if ($lich) {
                // Xóa các phân công cũ của bản nháp để tránh trùng lặp
                PhanCongCa::where('lich_id', $lich->lich_id)->delete();
                $lich->update([
                    'phien_ban' => $lich->phien_ban + 1,
                    'updated_at'=> Carbon::now(),
                ]);
            } else {
                $lich = LichLamViec::create([
                    'tu_ngay'    => $monDate,
                    'den_ngay'   => $sunDate,
                    'phien_ban'  => 1,
                    'trang_thai' => 'DRAFT',
                    'tao_boi'    => $managerId,
                ]);
            }

            // Lấy danh sách nhu_cau_cas để gắn khóa ngoại nhu_cau_ca_id
            $nhuCauCas = NhuCauCa::whereBetween('ngay_lam', [$monDate, $sunDate])->get();
            $mapNhuCau = [];
            foreach ($nhuCauCas as $nc) {
                $mapNhuCau["{$nc->ngay_lam}_{$nc->ca_mau_id}_{$nc->role_tag_id}"] = $nc->nhu_cau_ca_id;
            }

            $assignments = $ketQuaSolver['assignments'] ?? [];
            $batchPhanCong = [];

            foreach ($assignments as $a) {
                $dateA = $a['date'];
                $shiftId = (int)$a['shift_id'];
                $roleId = (int)$a['role_tag_id'];
                // Không có nhu cầu ca tương ứng thì để NULL (khóa ngoại không cho trỏ tới id giả)
                $nhuCauId = $mapNhuCau["{$dateA}_{$shiftId}_{$roleId}"] ?? ($nhuCauCas->first()?->nhu_cau_ca_id ?? null);

                $batchPhanCong[] = [
                    'lich_id'        => $lich->lich_id,
                    'nhu_cau_ca_id'  => $nhuCauId,
                    'nhan_vien_id'   => (int)$a['employee_id'],
                    'ca_mau_id'      => $shiftId,
                    'ngay_lam'       => $dateA,
                    'trang_thai'     => 'ASSIGNED',
                    'xac_nhan'       => 0,
                    'created_at'     => Carbon::now(),
                    'updated_at'     => Carbon::now(),
                ];
            }

            if (!empty($batchPhanCong)) {
                PhanCongCa::insert($batchPhanCong);
            }

            DB::commit();

            ThongBaoService::guiChoQuanLy(
                'Tạo lịch làm việc thành công',
                "Bản nháp lịch tuần {$mon->format('d/m/Y')} - {$sun->format('d/m/Y')} đã được tạo (" . count($assignments) . " phân công). Vui lòng kiểm tra và xác nhận lịch.",
                'schedule',
                '/manager/schedule'
            );

            // D. Ma trận ô lịch (mỗi ca đang hoạt động × 7 ngày) kèm định biên để React hiển thị tức thì
            $dayKeys = ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
            [$schedulesMap] = $this->khoiTaoMaTranLich($mon, $nhuCauCas);

            // 3. Phân bổ danh sách nhân viên vào từng ca
            $shiftsById = collect($duLieuDauVao['shifts'])->keyBy('id');
            $employeesById = collect($duLieuDauVao['employees'])->keyBy('id');
            $rolesById = collect($duLieuDauVao['roles'])->keyBy('id');

            foreach ($assignments as $a) {
                $dayDiff = (int)$a['day_index'];
                $dayId = $dayKeys[$dayDiff] ?? 'T2';
                $shiftObj = $shiftsById[$a['shift_id']] ?? null;
                $cCode = $shiftObj['code'] ?? 'morning';

                $key = "{$cCode}_{$dayId}";
                $emp = $employeesById[$a['employee_id']] ?? null;
                if ($emp && isset($schedulesMap[$key])) {
                    $rName = $rolesById[$a['role_tag_id']]['name'] ?? 'Nhân viên';
                    $schedulesMap[$key]['assigned'][] = [
                        'id'           => $emp['code'],
                        'nhan_vien_id' => $emp['id'],
                        'name'         => $emp['name'],
                        'role'         => $rName,
                        'roles'        => [$rName],
                        'roleTagId'    => $a['role_tag_id'],
                    ];
                }
            }

            // 4. Tính toán trạng thái thiếu/đủ cho từng ô
            $deficientCount = 0;
            foreach ($schedulesMap as $k => &$cell) {
                $cell['assigned_count'] = count($cell['assigned']);
                $cell['missing'] = max(0, $cell['required'] - $cell['assigned_count']);
                $cell['is_satisfied'] = $cell['assigned_count'] >= $cell['required'];
                if (!$cell['is_satisfied']) {
                    $deficientCount++;
                }
            }
            unset($cell);

            // 5. Danh sách nhân viên STAFF active
            $staffList = collect($duLieuDauVao['employees'])->map(function ($e) use ($rolesById) {
                $rName = $rolesById[$e['role_tag_id']]['name'] ?? 'Nhân viên';
                return [
                    'id'           => $e['code'],
                    'nhan_vien_id' => $e['id'],
                    'name'         => $e['name'],
                    'role'         => $rName,
                    'roles'        => [$rName],
                    'roleTagId'    => $e['role_tag_id'],
                ];
            })->values()->toArray();

            return response()->json([
                'status'            => true,
                'solver_status'     => $status,
                'lich_id'           => $lich->lich_id,
                'trang_thai'        => 'DRAFT',
                'phien_ban'         => $lich->phien_ban,
                'weekMonday'        => $monDate,
                'weekSunday'        => $sunDate,
                'assignments_count' => count($assignments),
                'assignments'       => $assignments,
                'schedules'         => (object)$schedulesMap,
                'employees'         => $staffList,
                'total_required'    => array_sum(array_column($schedulesMap, 'required')),
                'deficient_shifts'  => $deficientCount,
                'unfilled_demands'  => $ketQuaSolver['unfilled_demands'] ?? [],
                'statistics'        => $ketQuaSolver['statistics'] ?? null,
                'solve_time'        => $ketQuaSolver['solve_time'] ?? 0.0,
                'warnings'          => $ketQuaSolver['warnings'] ?? [],
                'message'           => "Tạo lịch tự động bằng Google OR-Tools thành công (Bản nháp DRAFT: " . count($assignments) . " phân công).",
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi tạo lịch tự động: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 4. Lấy lịch làm việc đã tạo của một tuần
     * Endpoint: GET /api/schedule/weekly hoặc /api/xep-lich/theo-tuan
     */
    public function layLichTheoTuan(Request $request)
    {
        try {
            $weekMonday = $request->query('weekMonday') ?? $request->query('week_monday');
            if (!$weekMonday || !strtotime($weekMonday)) {
                $weekMonday = Carbon::now()->startOfWeek(Carbon::MONDAY)->format('Y-m-d');
            }

            $mon = Carbon::parse($weekMonday);
            $sun = $mon->copy()->addDays(6);
            $monDate = $mon->format('Y-m-d');
            $sunDate = $sun->format('Y-m-d');

            $lich = LichLamViec::where('tu_ngay', '<=', $monDate)
                ->where('den_ngay', '>=', $sunDate)
                ->uuTien()
                ->first();

            if (!$lich) {
                return response()->json([
                    'status'       => true,
                    'has_schedule' => false,
                    'weekMonday'   => $monDate,
                    'message'      => 'Chưa có lịch làm việc cho tuần này.',
                    'schedules'    => new \stdClass(),
                ]);
            }

            $phanCongs = PhanCongCa::with(['nhanVien.roleTag', 'caMau'])
                ->where('lich_id', $lich->lich_id)
                ->where('trang_thai', '!=', 'ON_LEAVE')
                ->get();

            if ($phanCongs->isEmpty()) {
                return response()->json([
                    'status'       => true,
                    'has_schedule' => false,
                    'weekMonday'   => $monDate,
                    'message'      => 'Lịch tuần này chưa có dữ liệu phân công ca.',
                    'schedules'    => new \stdClass(),
                ]);
            }

            // Nhóm theo khóa "<mã ca>_<ngày>" (ví dụ morning_T2, night_T3) để tương thích với React
            $dayKeys = ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
            [$schedulesMap, $caCodeMap] = $this->khoiTaoMaTranLich(
                $mon,
                NhuCauCa::whereBetween('ngay_lam', [$monDate, $sunDate])->get()
            );

            // 3. Phân bổ các phân công từ bảng phan_cong_cas
            foreach ($phanCongs as $pc) {
                $dayDiff = $mon->diffInDays(Carbon::parse($pc->ngay_lam));
                $dayId = $dayKeys[$dayDiff] ?? 'T2';
                $cCode = $caCodeMap[$pc->ca_mau_id] ?? MaCa::cua((int) $pc->ca_mau_id, $pc->caMau?->ten_ca, $pc->caMau?->gio_bat_dau);
                $key = "{$cCode}_{$dayId}";

                $nv = $pc->nhanVien;
                if ($nv && isset($schedulesMap[$key])) {
                    $empCode = 'NV' . str_pad($nv->nhan_vien_id, 3, '0', STR_PAD_LEFT);
                    $roleName = $nv->roleTag?->ten_role ?? 'Nhân viên';

                    $schedulesMap[$key]['assigned'][] = [
                        'id'           => $empCode,
                        'nhan_vien_id' => $nv->nhan_vien_id,
                        'phan_cong_ca_id' => $pc->phan_cong_ca_id,
                        'name'         => $nv->ho_ten,
                        'role'         => $roleName,
                        'roles'        => [$roleName],
                        'roleTagId'    => $nv->role_tag_id,
                    ];
                }
            }

            // 4. Tính toán trạng thái thiếu/đủ cho từng ô
            $deficientCount = 0;
            foreach ($schedulesMap as $k => &$cell) {
                $cell['assigned_count'] = count($cell['assigned']);
                $cell['missing'] = max(0, $cell['required'] - $cell['assigned_count']);
                $cell['is_satisfied'] = $cell['assigned_count'] >= $cell['required'];
                if (!$cell['is_satisfied']) {
                    $deficientCount++;
                }
            }
            unset($cell);

            // 5. Lấy danh sách nhân viên STAFF active từ MySQL để phục vụ GridView / ListView
            $activeStaffs = NhanVien::with('roleTag')
                ->where('trang_thai', 'ACTIVE')
                ->whereHas('taiKhoan', function ($q) {
                    $q->where('vai_tro', 'STAFF');
                })
                ->orderBy('nhan_vien_id', 'asc')
                ->get()
                ->map(function ($nv) {
                    $rName = $nv->roleTag?->ten_role ?? 'Phục vụ';
                    return [
                        'id'           => 'NV' . str_pad($nv->nhan_vien_id, 3, '0', STR_PAD_LEFT),
                        'nhan_vien_id' => $nv->nhan_vien_id,
                        'name'         => $nv->ho_ten,
                        'role'         => $rName,
                        'roles'        => [$rName],
                        'roleTagId'    => $nv->role_tag_id,
                        'avatar'       => null,
                    ];
                });

            return response()->json([
                'status'            => true,
                'has_schedule'      => true,
                'lich_id'           => $lich->lich_id,
                'trang_thai'        => $lich->trang_thai,
                'phien_ban'         => $lich->phien_ban,
                'weekMonday'        => $monDate,
                'weekSunday'        => $sunDate,
                'total_assignments' => $phanCongs->count(),
                'total_required'    => array_sum(array_column($schedulesMap, 'required')),
                'deficient_shifts'  => $deficientCount,
                'schedules'         => (object)$schedulesMap,
                'employees'         => $activeStaffs,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi tải lịch làm việc tuần: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 5. Xác nhận công bố lịch chính thức
     * Endpoint: POST /api/schedule/confirm hoặc /api/xep-lich/xac-nhan
     */
    public function xacNhanLich(Request $request)
    {
        try {
            $weekMonday = $request->input('weekMonday') ?? $request->input('week_monday');
            if (!$weekMonday) {
                return response()->json(['status' => false, 'message' => 'Thiếu weekMonday.'], 422);
            }

            $mon = Carbon::parse($weekMonday)->startOfWeek(Carbon::MONDAY);
            $sun = $mon->copy()->addDays(6);
            $monDate = $mon->format('Y-m-d');
            $sunDate = $sun->format('Y-m-d');

            $lich = LichLamViec::where(function ($q) use ($monDate, $sunDate) {
                    $q->where('tu_ngay', $monDate)
                      ->orWhere(function ($sub) use ($monDate, $sunDate) {
                          $sub->where('tu_ngay', '<=', $monDate)->where('den_ngay', '>=', $sunDate);
                      });
                })
                ->uuTien()
                ->first();

            if (!$lich) {
                return response()->json(['status' => false, 'message' => 'Không tìm thấy lịch tuần để xác nhận.'], 404);
            }

            if (!PhanCongCa::where('lich_id', $lich->lich_id)->exists()) {
                return response()->json(['status' => false, 'message' => 'Lịch tuần này chưa có dữ liệu phân công ca.'], 422);
            }
            if ($lich->trang_thai === 'CONFIRMED') {
                return response()->json([
                    'status'  => true,
                    'message' => 'Lịch tuần này đã được xác nhận chính thức trước đó, không gửi lại thông báo.',
                    'data'    => $lich,
                ]);
            }

            $lich->update([
                'trang_thai' => 'CONFIRMED',
                'updated_at' => Carbon::now(),
            ]);

            // Đồng bộ trạng thái toàn bộ các phân công ca thuộc lịch sang CONFIRMED
            PhanCongCa::where('lich_id', $lich->lich_id)->where('trang_thai', '!=', 'ON_LEAVE')->update([
                'trang_thai' => 'CONFIRMED',
                'xac_nhan'   => 1,
                'updated_at' => Carbon::now(),
            ]);

            $tuNgay = Carbon::parse($lich->tu_ngay)->format('d/m/Y');
            $denNgay = Carbon::parse($lich->den_ngay)->format('d/m/Y');
            $nvIds = PhanCongCa::where('lich_id', $lich->lich_id)->pluck('nhan_vien_id')->unique();
            ThongBaoService::guiChoNhanVien(
                $nvIds,
                'Lịch làm việc đã được công bố',
                "Quản lý đã xác nhận lịch làm việc chính thức tuần {$tuNgay} - {$denNgay}. Vui lòng xem ca của bạn.",
                'schedule',
                '/employees/schedule'
            );
            ThongBaoService::guiChoQuanLy(
                'Đã xác nhận lịch làm việc',
                "Lịch tuần {$tuNgay} - {$denNgay} đã được xác nhận và gửi tới nhân viên.",
                'schedule',
                '/manager/schedule'
            );

            return response()->json([
                'status'  => true,
                'message' => "Đã công bố lịch làm việc tuần {$tuNgay} - {$denNgay}. {$nvIds->count()} nhân viên đã nhận được thông báo.",
                'data'    => $lich,
            ]);
        } catch (\Exception $e) {
            return response()->json(['status' => false, 'message' => 'Lỗi xác nhận lịch: ' . $e->getMessage()], 500);
        }
    }


    /**
     * POST /api/schedule/assignments  - Quản lý thêm nhân viên vào ca của LỊCH NHÁP (chỉnh sửa thủ công)
     * Body: weekMonday, date (Y-m-d), shift_id (ca_mau_id), employee_id (NV002 hoặc 2)
     */
    public function themPhanCong(Request $request)
    {
        $date = (string)$request->input('date');
        $caId = (int)$request->input('shift_id');
        $nvId = (int)preg_replace('/\D/', '', (string)$request->input('employee_id'));
        if (!strtotime($date) || !$caId || !$nvId) {
            return response()->json(['status' => false, 'message' => 'Thiếu ngày, ca hoặc nhân viên.'], 422);
        }
        $date = Carbon::parse($date)->format('Y-m-d');
        $mon = Carbon::parse($date)->startOfWeek(Carbon::MONDAY);
        $lich = LichLamViec::where('tu_ngay', $mon->format('Y-m-d'))->uuTien()->first();
        if (!$lich) {
            return response()->json(['status' => false, 'message' => 'Chưa có lịch làm việc cho tuần này.'], 404);
        }
        if ($lich->trang_thai === 'CONFIRMED') {
            return response()->json(['status' => false, 'message' => 'Lịch tuần này đã được xác nhận chính thức, không thể chỉnh sửa.'], 422);
        }
        $nv = NhanVien::find($nvId);
        $ca = CaMau::find($caId);
        if (!$nv || $nv->trang_thai !== 'ACTIVE' || !$ca) {
            return response()->json(['status' => false, 'message' => 'Nhân viên hoặc ca không hợp lệ.'], 422);
        }
        // Tài khoản bị khóa: không đăng nhập, không chấm công được nên không được xếp ca
        if (strtoupper((string) ($nv->taiKhoan?->trang_thai ?? '')) === 'LOCKED') {
            return response()->json(['status' => false, 'message' => 'Tài khoản của nhân viên đang bị khóa, không thể xếp ca.'], 422);
        }
        // Đơn nghỉ đã duyệt
        if (YeuCauNghi::whereIn('trang_thai', ['APPROVED', 'DA_DUYET'])->where('nhan_vien_id', $nvId)->where('tu_ngay', '<=', $date)->where('den_ngay', '>=', $date)->exists()) {
            return response()->json(['status' => false, 'message' => 'Nhân viên có đơn nghỉ phép đã duyệt vào ngày này.'], 422);
        }
        // Đã đăng ký Bận
        $busy = DangKyCaKhaDung::where('ca_mau_id', $caId)->where('thu_trong_tuan', Carbon::parse($date)->dayOfWeekIso)->where('trang_thai', 'UNAVAILABLE')
            ->whereIn('tuan_dang_ky_id', TuanDangKy::where('nhan_vien_id', $nvId)->where('tu_ngay', $mon->format('Y-m-d'))->pluck('tuan_dang_ky_id'))->exists();
        if ($busy) {
            return response()->json(['status' => false, 'message' => 'Nhân viên đã đăng ký Bận ca này.'], 422);
        }
        // Trùng / chồng lấn ca trong ngày
        $start = Carbon::parse($date . ' ' . $ca->gio_bat_dau);
        $end = Carbon::parse($date . ' ' . $ca->gio_ket_thuc);
        if ($end->lte($start)) $end->addDay();
        foreach (PhanCongCa::with('caMau')->where('nhan_vien_id', $nvId)->where('ngay_lam', $date)->get() as $x) {
            if (!$x->caMau) continue;
            $s2 = Carbon::parse($date . ' ' . $x->caMau->gio_bat_dau); $e2 = Carbon::parse($date . ' ' . $x->caMau->gio_ket_thuc);
            if ($e2->lte($s2)) $e2->addDay();
            if ($s2->lt($end) && $e2->gt($start)) {
                return response()->json(['status' => false, 'message' => 'Nhân viên đã có ca làm việc chồng lấn trong ngày này.'], 422);
            }
        }
        $nc = NhuCauCa::where('ngay_lam', $date)->where('ca_mau_id', $caId)->where('role_tag_id', $nv->role_tag_id)->first();
        if (!$nc) {
            return response()->json(['status' => false, 'message' => 'Ca này không có nhu cầu cho vai trò của nhân viên.'], 422);
        }
        $pc = PhanCongCa::create([
            'lich_id' => $lich->lich_id, 'nhu_cau_ca_id' => $nc->nhu_cau_ca_id, 'nhan_vien_id' => $nvId,
            'ca_mau_id' => $caId, 'ngay_lam' => $date, 'trang_thai' => 'ASSIGNED', 'xac_nhan' => 0,
        ]);
        return response()->json(['status' => true, 'message' => 'Đã thêm nhân viên vào ca.', 'data' => $pc], 201);
    }

    /** DELETE /api/schedule/assignments/{id} - Quản lý xóa phân công khỏi LỊCH NHÁP */
    public function xoaPhanCong($id)
    {
        $pc = PhanCongCa::with('lichLamViec')->find((int)$id);
        if (!$pc) {
            return response()->json(['status' => false, 'message' => 'Không tìm thấy phân công.'], 404);
        }
        if ($pc->lichLamViec && $pc->lichLamViec->trang_thai === 'CONFIRMED') {
            return response()->json(['status' => false, 'message' => 'Lịch tuần này đã được xác nhận chính thức, không thể chỉnh sửa.'], 422);
        }
        $pc->delete();
        return response()->json(['status' => true, 'message' => 'Đã xóa nhân viên khỏi ca.']);
    }

    /**
     * Lịch đang áp dụng của tuần, theo định dạng scheduling-service: [{employee_id, day_index, shift_id, role_tag_id}]
     * (vai trò lấy từ nhu cầu ca đã gán; không có thì lấy vai trò của nhân viên)
     */
    private function phanCongHienTai(string $monDate, string $sunDate): array
    {
        $lich = LichLamViec::where('tu_ngay', '<=', $monDate)
            ->where('den_ngay', '>=', $sunDate)
            ->uuTien()
            ->first();
        if (!$lich) {
            return [];
        }

        $mon = Carbon::parse($monDate);
        return PhanCongCa::query()
            ->leftJoin('nhu_cau_cas', 'nhu_cau_cas.nhu_cau_ca_id', '=', 'phan_cong_cas.nhu_cau_ca_id')
            ->join('nhan_viens', 'nhan_viens.nhan_vien_id', '=', 'phan_cong_cas.nhan_vien_id')
            ->where('phan_cong_cas.lich_id', $lich->lich_id)
            ->where('phan_cong_cas.trang_thai', '!=', 'ON_LEAVE')
            ->whereBetween('phan_cong_cas.ngay_lam', [$monDate, $sunDate])
            ->get([
                'phan_cong_cas.nhan_vien_id', 'phan_cong_cas.ca_mau_id', 'phan_cong_cas.ngay_lam',
                DB::raw('COALESCE(nhu_cau_cas.role_tag_id, nhan_viens.role_tag_id) as vai_tro_id'),
            ])
            ->map(fn ($pc) => [
                'employee_id' => (int) $pc->nhan_vien_id,
                'day_index'   => (int) $mon->diffInDays(Carbon::parse($pc->ngay_lam)),
                'shift_id'    => (int) $pc->ca_mau_id,
                'role_tag_id' => (int) $pc->vai_tro_id,
            ])
            ->values()
            ->toArray();
    }

    /**
     * Giải thích lịch tuần đang áp dụng (kể cả đã chỉnh tay):
     * vì sao mỗi suất đủ / thiếu người, vì sao chọn người này, vì sao không chọn người kia.
     * Endpoint: GET /api/schedule/explanations?weekMonday=YYYY-MM-DD
     */
    public function giaiThichLich(Request $request)
    {
        $weekMonday = $request->query('weekMonday') ?? $request->query('week_monday');
        if (!$weekMonday || !strtotime($weekMonday)) {
            return response()->json(['status' => false, 'message' => 'Thiếu hoặc sai weekMonday (YYYY-MM-DD).'], 422);
        }
        $mon = Carbon::parse($weekMonday)->startOfWeek(Carbon::MONDAY);
        $monDate = $mon->format('Y-m-d');
        $sunDate = $mon->copy()->addDays(6)->format('Y-m-d');

        try {
            $phanCong = $this->phanCongHienTai($monDate, $sunDate);
            if (empty($phanCong)) {
                return response()->json(['status' => true, 'has_schedule' => false, 'weekMonday' => $monDate,
                    'message' => 'Tuần này chưa có lịch để giải thích.', 'explanations' => []]);
            }
            $ketQua = $this->goiDichVuXepLich('/giai-thich', '--giai-thich', [
                'du_lieu'             => $this->layDuLieuXepLich($monDate),
                'current_assignments' => $phanCong,
            ], 'explanations');

            return response()->json(array_merge(['status' => true, 'has_schedule' => true, 'weekMonday' => $monDate], $ketQua));
        } catch (\Throwable $e) {
            Log::error('Lỗi giải thích lịch: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Không tạo được phần giải thích: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Vì sao chọn nhân viên A mà không chọn B cho một suất (ngày, ca, vai trò)?
     * Endpoint: POST /api/schedule/explanations/compare
     * Body: weekMonday, date (YYYY-MM-DD), shiftId, roleTagId, chosenEmployeeId, alternativeEmployeeId
     */
    public function soSanhNhanVien(Request $request)
    {
        $data = $request->validate([
            'weekMonday'            => 'required|date',
            'date'                  => 'required|date',
            'shiftId'               => 'required|integer',
            'roleTagId'             => 'required|integer',
            'chosenEmployeeId'      => 'required|integer',
            'alternativeEmployeeId' => 'required|integer|different:chosenEmployeeId',
        ]);
        $mon = Carbon::parse($data['weekMonday'])->startOfWeek(Carbon::MONDAY);
        $monDate = $mon->format('Y-m-d');
        $sunDate = $mon->copy()->addDays(6)->format('Y-m-d');
        $dayIndex = (int) $mon->diffInDays(Carbon::parse($data['date']), false);
        if ($dayIndex < 0 || $dayIndex > 6) {
            return response()->json(['status' => false, 'message' => 'Ngày cần so sánh không thuộc tuần đã chọn.'], 422);
        }

        try {
            $ketQua = $this->goiDichVuXepLich('/so-sanh', '--so-sanh', [
                'du_lieu'                 => $this->layDuLieuXepLich($monDate),
                'current_assignments'     => $this->phanCongHienTai($monDate, $sunDate),
                'day_index'               => $dayIndex,
                'shift_id'                => (int) $data['shiftId'],
                'role_tag_id'             => (int) $data['roleTagId'],
                'chosen_employee_id'      => (int) $data['chosenEmployeeId'],
                'alternative_employee_id' => (int) $data['alternativeEmployeeId'],
            ], 'verdict');

            return response()->json(array_merge(['status' => true], $ketQua));
        } catch (\Throwable $e) {
            Log::error('Lỗi so sánh phương án xếp lịch: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Không so sánh được: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Dựng ma trận ô lịch tuần: mỗi ca đang hoạt động × 7 ngày, khóa "<mã ca>_<ngày>"
     * (mã ca không trùng nhau, xem App\Support\MaCa), rồi điền định biên từ nhu_cau_cas.
     * Trả về [schedulesMap, [ca_mau_id => mã ca]].
     */
    private function khoiTaoMaTranLich(Carbon $mon, $nhuCaus): array
    {
        $dayKeys = ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
        $caCodeMap = MaCa::bang();
        $schedulesMap = [];

        foreach (MaCa::danhSachCa() as $ca) {
            foreach ($dayKeys as $idx => $dKey) {
                $key = "{$ca['code']}_{$dKey}";
                $schedulesMap[$key] = [
                    'key'            => $key,
                    'shiftId'        => $ca['code'],
                    'caMauId'        => $ca['ca_mau_id'],
                    'dayId'          => $dKey,
                    'date'           => $mon->copy()->addDays($idx)->format('Y-m-d'),
                    'required'       => 0,
                    'total'          => 0,
                    'phucVu'         => 0,
                    'phaChe'         => 0,
                    'thuNgan'        => 0,
                    'assigned'       => [],
                    'assigned_count' => 0,
                    'missing'        => 0,
                    'is_satisfied'   => true,
                    'demand'         => [
                        'id'        => $ca['code'],
                        'caMauId'   => $ca['ca_mau_id'],
                        'name'      => "{$ca['name']} ({$ca['time']})",
                        'shortName' => $ca['short'],
                        'time'      => $ca['time'],
                        'total'     => 0,
                        'phucVu'    => 0,
                        'phaChe'    => 0,
                        'thuNgan'   => 0,
                    ],
                ];
            }
        }

        foreach ($nhuCaus as $nc) {
            $cCode = $caCodeMap[(int) $nc->ca_mau_id] ?? null;
            $dKey = $dayKeys[$mon->diffInDays(Carbon::parse($nc->ngay_lam))] ?? null;
            $cellKey = "{$cCode}_{$dKey}";
            if (!$cCode || !$dKey || !isset($schedulesMap[$cellKey])) {
                continue; // ca đã ngừng hoạt động
            }
            $soLuong = (int) $nc->so_luong_can;
            $schedulesMap[$cellKey]['required'] += $soLuong;
            $schedulesMap[$cellKey]['total'] += $soLuong;
            $schedulesMap[$cellKey]['demand']['total'] += $soLuong;

            $rId = (int) $nc->role_tag_id;
            $nhom = ($rId === 1 || $rId === 4) ? 'phucVu' : ($rId === 2 ? 'phaChe' : ($rId === 3 ? 'thuNgan' : null));
            if ($nhom) {
                $schedulesMap[$cellKey][$nhom] += $soLuong;
                $schedulesMap[$cellKey]['demand'][$nhom] += $soLuong;
            }
        }

        return [$schedulesMap, $caCodeMap];
    }
}
