<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\RangBuoc;
use App\Models\CaMau;
use App\Models\RoleTag;
use App\Models\NhuCauCa;
use Carbon\Carbon;

class ScheduleController extends Controller
{
    /**
     * Danh mục định nghĩa ràng buộc chuẩn của hệ thống
     */
    protected function getConstraintMeta(): array
    {
        return [
            'MIN_REST_HOURS' => [
                'id'           => 'rest_between_shifts',
                'title'        => 'Thời gian nghỉ tối thiểu',
                'name'         => 'Thời gian nghỉ tối thiểu giữa 2 ngày làm',
                'desc'         => 'Từ lúc hết ca hôm trước đến lúc bắt đầu ca hôm sau phải cách nhau ít nhất số giờ này (Điều 109 BLLĐ 2019, tối thiểu 12 giờ).',
                'category'     => 'hard',
                'unit'         => 'giờ',
                'defaultValue' => 12,
                'min'          => 12,
                'max'          => 24,
                'type'         => 'coffee',
                'color'        => 'orange',
            ],
            'NO_NIGHT_TO_MORNING' => [
                'id'       => 'no_clopening',
                'title'    => 'Không xếp ca tối rồi ca sáng hôm sau',
                'name'     => 'Không xếp ca tối rồi ca sáng hôm sau',
                'desc'     => 'Nhân viên đóng ca tối muộn thì hôm sau không bị xếp ca mở cửa sáng sớm.',
                'category' => 'hard',
                'type'     => 'clock',
                'color'    => 'indigo',
            ],
            'MAX_SHIFTS_PER_DAY' => [
                'id'           => 'max_shifts_per_day',
                'title'        => 'Số ca tối đa trong ngày',
                'name'         => 'Số ca tối đa trong một ngày',
                'desc'         => 'Mỗi nhân viên chỉ được phân công tối đa số ca này trong một ngày.',
                'category'     => 'hard',
                'unit'         => 'ca/ngày',
                'defaultValue' => 1,
                'min'          => 1,
                'max'          => 2,
                'type'         => 'users',
                'color'        => 'blue',
            ],
            'MAX_HOURS_PER_DAY' => [
                'id'           => 'max_hours_per_day',
                'title'        => 'Số giờ làm tối đa mỗi ngày',
                'name'         => 'Số giờ làm tối đa mỗi ngày',
                'desc'         => 'Tổng giờ làm trong một ngày không vượt quá mức này (thông thường là 8 giờ).',
                'category'     => 'hard',
                'unit'         => 'giờ/ngày',
                'defaultValue' => 8,
                'min'          => 4,
                'max'          => 10,
                'type'         => 'timer',
                'color'        => 'green',
            ],
            'MAX_HOURS_PER_WEEK' => [
                'id'           => 'max_hours_per_week',
                'title'        => 'Giới hạn giờ làm việc tuần',
                'name'         => 'Số giờ làm tối đa mỗi tuần',
                'desc'         => 'Không cho nhân viên vượt quá số giờ làm tối đa mỗi tuần (tối đa 48 giờ/tuần).',
                'category'     => 'hard',
                'unit'         => 'giờ/tuần',
                'defaultValue' => 40,
                'min'          => 20,
                'max'          => 48,
                'type'         => 'timer',
                'color'        => 'green',
            ],
            'MAX_CONSECUTIVE_DAYS' => [
                'id'           => 'max_consecutive_days',
                'title'        => 'Số ngày làm liên tiếp tối đa',
                'name'         => 'Số ngày làm liên tiếp tối đa',
                'desc'         => 'Đảm bảo mỗi tuần có ít nhất 24h nghỉ ngơi liên tục (Bộ luật Lao động).',
                'category'     => 'hard',
                'unit'         => 'ngày',
                'defaultValue' => 6,
                'min'          => 3,
                'max'          => 6,
                'type'         => 'alert',
                'color'        => 'red',
            ],
            'NO_SHIFT_ON_APPROVED_LEAVE' => [
                'id'       => 'respect_approved_leave',
                'title'    => 'Không xếp ca vào ngày nghỉ đã duyệt',
                'name'     => 'Không xếp ca vào ngày nghỉ đã duyệt',
                'desc'     => 'Nhân viên có đơn xin nghỉ đã được Manager duyệt sẽ không bị xếp ca.',
                'category' => 'hard',
                'type'     => 'alert',
                'color'    => 'red',
            ],
            'MATCH_ROLE_TAG' => [
                'id'       => 'skill_match',
                'title'    => 'Theo vai trò chuyên môn',
                'name'     => 'Đúng vai trò chuyên môn',
                'desc'     => 'Chỉ phân công nhân viên vào ca phù hợp với vai trò yêu cầu (Phục vụ, Pha chế, Thu ngân).',
                'category' => 'hard',
                'type'     => 'shield',
                'color'    => 'amber',
            ],
            'FAIR_WORKING_HOURS' => [
                'id'       => 'fair_hours_distribution',
                'title'    => 'Phân bổ giờ làm công bằng',
                'name'     => 'Phân bổ giờ làm công bằng',
                'desc'     => 'Cố gắng chia đều tổng số giờ làm việc giữa các nhân viên trong tuần để đảm bảo công bằng.',
                'category' => 'soft',
                'type'     => 'timer',
                'color'    => 'green',
            ],
            'BALANCE_WEEKEND_SHIFTS' => [
                'id'       => 'fair_weekend_distribution',
                'title'    => 'Chia đều ca cuối tuần',
                'name'     => 'Chia đều ca cuối tuần',
                'desc'     => 'Chia đều các ca Thứ 7 và Chủ nhật giữa các nhân viên trong nhóm.',
                'category' => 'soft',
                'type'     => 'calendar',
                'color'    => 'blue',
            ],
            'PREFER_STAFF_AVAILABILITY' => [
                'id'       => 'preference_matching',
                'title'    => 'Theo nguyện vọng nhân viên',
                'name'     => 'Ưu tiên nguyện vọng của nhân viên',
                'desc'     => 'Cố gắng xếp đúng ca mong muốn và thời gian rảnh mà nhân viên đã đăng ký.',
                'category' => 'soft',
                'type'     => 'calendar',
                'color'    => 'orange',
            ],
            'NO_OVERLAP' => [
                'id'       => 'no_overlap',
                'title'    => 'Không trùng ca',
                'name'     => 'Không xếp trùng ca',
                'desc'     => 'Đảm bảo nhân viên không được phân công các ca bị trùng thời gian.',
                'category' => 'hard',
                'type'     => 'clock',
                'color'    => 'indigo',
            ],
        ];
    }

    /**
     * Lấy danh sách ràng buộc đã format với dữ liệu thực từ MySQL
     */
    protected function getFormattedConstraints(): array
    {
        $meta = $this->getConstraintMeta();
        $dbRecords = RangBuoc::where('ma_rang_buoc', '!=', 'GENERAL_SETTINGS')
            ->where('ma_rang_buoc', 'not like', 'WEEKLY_DEMAND_%')
            ->get()
            ->keyBy('ma_rang_buoc');

        $result = [];

        foreach ($meta as $code => $info) {
            $dbRow = $dbRecords->get($code);
            $valData = [];
            if ($dbRow) {
                $valData = is_array($dbRow->gia_tri) ? $dbRow->gia_tri : (json_decode($dbRow->gia_tri, true) ?: []);
            }

            $enabled = true;
            if (isset($valData['enabled'])) {
                $enabled = (bool) $valData['enabled'];
            }

            $value = isset($valData['value']) ? (int) $valData['value'] : ($info['defaultValue'] ?? null);

            $item = array_merge($info, [
                'code'    => $code,
                'name'    => $dbRow ? $dbRow->ten_rang_buoc : $info['name'],
                'enabled' => $enabled,
            ]);

            if ($value !== null) {
                $item['value'] = $value;
            }

            $result[] = $item;
        }

        return $result;
    }

    /** Tên trường cũ (phucVu/phaChe/thuNgan) tương ứng với vai trò, null nếu là vai trò mới */
    protected function legacyRoleField(string $roleName): ?string
    {
        $n = mb_strtolower(trim($roleName));
        if (str_contains($n, 'phục vụ')) return 'phucVu';
        if (str_contains($n, 'pha chế')) return 'phaChe';
        if (str_contains($n, 'thu ngân')) return 'thuNgan';
        return null;
    }

    /**
     * Sinh cấu hình nhu cầu nhân sự mặc định theo ca và vai trò
     */
    protected function getDefaultDemand(array $shifts, array $roles, bool $isWeekend = false): array
    {
        $demands = [];
        foreach ($shifts as $s) {
            $shiftId = $s['id'];
            $shortName = $s['shortName'] ?? $s['name'];

            $roleValues = [];
            $legacy = ['phucVu' => 0, 'phaChe' => 0, 'thuNgan' => 0];
            $total = 0;

            foreach ($roles as $r) {
                $roleName = $r['name'];
                $val = 1;
                if ($roleName === 'Phục vụ') {
                    $val = $isWeekend ? 3 : 2;
                } elseif ($roleName === 'Pha chế') {
                    $val = $isWeekend ? 2 : 1;
                } elseif ($roleName === 'Thu ngân') {
                    $val = 1;
                }
                $roleValues[$r['id']] = $val;
                if ($f = $this->legacyRoleField($roleName)) {
                    $legacy[$f] = $val;
                }
                $total += $val;
            }

            $demands[] = [
                'id'        => $s['code'] ?? "shift_{$shiftId}",
                'shiftId'   => $shiftId,
                'name'      => $s['name'] . ' (' . substr($s['startTime'], 0, 5) . ' - ' . substr($s['endTime'], 0, 5) . ')',
                'shortName' => $shortName,
                'time'      => substr($s['startTime'], 0, 5) . ' - ' . substr($s['endTime'], 0, 5),
                'phucVu'    => $legacy['phucVu'],
                'phaChe'    => $legacy['phaChe'],
                'thuNgan'   => $legacy['thuNgan'],
                'roles'     => $roleValues,
                'total'     => $total,
                'color'     => $s['color'] ?? 'blue',
            ];
        }

        return $demands;
    }

    /**
     * Số lượng cần của từng vai trò hiện có cho một ca đã lưu:
     * ưu tiên roles[role_tag_id], sau đó trường cũ theo tên vai trò, vai trò mới chưa có dữ liệu = 0.
     */
    protected function resolveRoleCounts(array $item, array $roles): array
    {
        $saved = is_array($item['roles'] ?? null) ? $item['roles'] : [];
        $counts = [];
        foreach ($roles as $r) {
            $rid = $r['id'];
            if (array_key_exists($rid, $saved) && is_numeric($saved[$rid])) {
                $counts[$rid] = max(0, (int)$saved[$rid]);
            } elseif (($f = $this->legacyRoleField($r['name'])) && isset($item[$f])) {
                $counts[$rid] = max(0, (int)$item[$f]);
            } else {
                $counts[$rid] = 0;
            }
        }
        return $counts;
    }

    /**
     * Đối chiếu danh sách nhu cầu đã lưu với danh sách ca mẫu ACTIVE trong Database:
     * - Ca đã có trong cấu hình: giữ nguyên toàn bộ số lượng nhân viên theo từng vai trò.
     * - Ca chưa có: tự động bổ sung vào cấu hình với số lượng mặc định bằng 0 cho tất cả vai trò.
     * - Ca đã ngừng hoạt động (không nằm trong activeShifts): loại bỏ.
     * - Đối chiếu bằng ca_mau_id / shiftId hoặc code ca, không phụ thuộc vào tên ca.
     */
    protected function reconcileDemandWithActiveShifts(array $activeShifts, ?array $savedDemandList, array $roles): ?array
    {
        if ($savedDemandList === null) {
            return null;
        }

        // Xây dựng map tra cứu từ cấu hình đã lưu
        $savedMap = [];
        foreach ($savedDemandList as $item) {
            $sId = $item['shiftId'] ?? null;
            if ($sId) {
                $savedMap['id_' . $sId] = $item;
            }
            $code = $item['id'] ?? null;
            if ($code) {
                $savedMap['code_' . $code] = $item;
            }
        }

        $reconciled = [];
        foreach ($activeShifts as $s) {
            $shiftId = $s['id'];
            $code = $s['code'] ?? "shift_{$shiftId}";
            $shortName = $s['shortName'] ?? $s['name'];
            $timeRange = substr($s['startTime'], 0, 5) . ' - ' . substr($s['endTime'], 0, 5);
            $fullName = $s['name'] . ' (' . $timeRange . ')';

            $existing = $savedMap['id_' . $shiftId] ?? ($savedMap['code_' . $code] ?? null);

            if ($existing) {
                // Ca đã có trong cấu hình: giữ số lượng từng vai trò; vai trò mới thêm = 0
                $rolesData = $this->resolveRoleCounts($existing, $roles);
                $legacy = ['phucVu' => 0, 'phaChe' => 0, 'thuNgan' => 0];
                foreach ($roles as $r) {
                    if ($f = $this->legacyRoleField($r['name'])) {
                        $legacy[$f] = $rolesData[$r['id']];
                    }
                }

                $reconciled[] = [
                    'id'        => $code,
                    'shiftId'   => $shiftId,
                    'name'      => $fullName,
                    'shortName' => $shortName,
                    'time'      => $timeRange,
                    'phucVu'    => $legacy['phucVu'],
                    'phaChe'    => $legacy['phaChe'],
                    'thuNgan'   => $legacy['thuNgan'],
                    'roles'     => $rolesData,
                    'total'     => array_sum($rolesData),
                    'color'     => $s['color'] ?? ($existing['color'] ?? 'blue'),
                ];
            } else {
                // Ca chưa có: tự động bổ sung vào cấu hình với số lượng mặc định bằng 0 cho tất cả vai trò
                $rolesData = [];
                foreach ($roles as $r) {
                    $rolesData[$r['id']] = 0;
                }

                $reconciled[] = [
                    'id'        => $code,
                    'shiftId'   => $shiftId,
                    'name'      => $fullName,
                    'shortName' => $shortName,
                    'time'      => $timeRange,
                    'phucVu'    => 0,
                    'phaChe'    => 0,
                    'thuNgan'   => 0,
                    'roles'     => $rolesData,
                    'total'     => 0,
                    'color'     => $s['color'] ?? 'blue',
                ];
            }
        }

        return $reconciled;
    }

    /**
     * 1. GET /api/schedule/input-config
     * Cung cấp toàn bộ dữ liệu đầu vào: Ràng buộc, Ca mẫu, RoleTag, Nhu cầu nhân sự tuần
     */
    public function getInputConfig(Request $request)
    {
        try {
            $weekMonday = $request->query('weekMonday');
            if (!$weekMonday || !strtotime($weekMonday)) {
                $weekMonday = Carbon::now()->startOfWeek(Carbon::MONDAY)->format('Y-m-d');
            }

            // 1. Ràng buộc từ MySQL
            $constraints = $this->getFormattedConstraints();

            // 2. Ca mẫu hoạt động từ MySQL
            $shifts = CaMau::where('trang_thai', 'ACTIVE')
                ->orderBy('gio_bat_dau', 'asc')
                ->get()
                ->map(function ($s) {
                    // Mã ca không trùng nhau (ca đêm có mã riêng, không bị gộp với ca sáng)
                    $code = \App\Support\MaCa::cua((int) $s->ca_mau_id, $s->ten_ca, $s->gio_bat_dau);
                    $shortName = \App\Support\MaCa::nhanNgan($code, $s->ten_ca);
                    $color = \App\Support\MaCa::mau($code);

                    return [
                        'id'         => $s->ca_mau_id,
                        'code'       => $code,
                        'name'       => trim($s->ten_ca),
                        'shortName'  => $shortName,
                        'startTime'  => $s->gio_bat_dau,
                        'endTime'    => $s->gio_ket_thuc,
                        'multiplier' => (float)$s->he_so_luong,
                        'status'     => strtolower($s->trang_thai),
                        'color'      => $color,
                    ];
                })
                ->toArray();

            // 3. Danh mục RoleTag của nhân viên (loại trừ Quản lý)
            $roles = RoleTag::where('trang_thai', 'ACTIVE')
                ->whereNotIn('ten_role', ['Quản lý', 'Manager'])
                ->orderBy('role_tag_id', 'asc')
                ->get()
                ->map(function ($r) {
                    return [
                        'id'   => $r->role_tag_id,
                        'name' => $r->ten_role,
                        'desc' => $r->mo_ta,
                    ];
                })
                ->toArray();

            // 4. Lấy cấu hình nhu cầu của tuần (từ rang_buoc hoặc nhu_cau_cas)
            $demandKey = "WEEKLY_DEMAND_{$weekMonday}";
            $savedDemandMeta = RangBuoc::where('ma_rang_buoc', $demandKey)->first();

            $useSameConfigForWeekend = true;
            $weekdayDemand = null;
            $weekendDemand = null;
            $saturdayDemand = null;
            $sundayDemand = null;

            if ($savedDemandMeta && !empty($savedDemandMeta->gia_tri)) {
                $val = is_array($savedDemandMeta->gia_tri) ? $savedDemandMeta->gia_tri : json_decode($savedDemandMeta->gia_tri, true);
                $useSameConfigForWeekend = isset($val['useSameConfigForWeekend']) ? (bool)$val['useSameConfigForWeekend'] : true;
                $weekdayDemand = $val['weekdayDemand'] ?? null;
                $weekendDemand = $val['weekendDemand'] ?? null;
                $saturdayDemand = $val['saturdayDemand'] ?? null;
                $sundayDemand = $val['sundayDemand'] ?? null;
            }

            // Đối chiếu (Reconcile) danh sách nhu cầu với danh sách ca mẫu ACTIVE:
            // - Ca đã có trong cấu hình: giữ nguyên toàn bộ số lượng từng vai trò
            // - Ca chưa có: bổ sung với số lượng = 0
            // - Ca ngừng hoạt động: tự động loại bỏ
            if (is_array($weekdayDemand)) {
                $weekdayDemand = $this->reconcileDemandWithActiveShifts($shifts, $weekdayDemand, $roles);
            } else {
                $weekdayDemand = $this->getDefaultDemand($shifts, $roles, false);
            }

            if (is_array($weekendDemand)) {
                $weekendDemand = $this->reconcileDemandWithActiveShifts($shifts, $weekendDemand, $roles);
            } else {
                $weekendDemand = $this->getDefaultDemand($shifts, $roles, true);
            }

            if (is_array($saturdayDemand)) {
                $saturdayDemand = $this->reconcileDemandWithActiveShifts($shifts, $saturdayDemand, $roles);
            }

            if (is_array($sundayDemand)) {
                $sundayDemand = $this->reconcileDemandWithActiveShifts($shifts, $sundayDemand, $roles);
            }

            return response()->json([
                'status'       => true,
                'weekMonday'   => $weekMonday,
                'constraints'  => $constraints,
                'shifts'       => $shifts,
                'roles'        => $roles,
                'demandConfig' => [
                    'weekMonday'              => $weekMonday,
                    'useSameConfigForWeekend' => $useSameConfigForWeekend,
                    'weekdayDemand'           => $weekdayDemand,
                    'weekendDemand'           => $weekendDemand,
                    'saturdayDemand'          => $saturdayDemand,
                    'sundayDemand'            => $sundayDemand,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi lấy cấu hình đầu vào tạo lịch: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 2. GET /api/schedule/demand
     * Lấy cấu hình nhu cầu nhân sự cho một tuần cụ thể
     */
    public function getDemand(Request $request)
    {
        try {
            $weekMonday = $request->query('weekMonday');
            if (!$weekMonday || !strtotime($weekMonday)) {
                $weekMonday = Carbon::now()->startOfWeek(Carbon::MONDAY)->format('Y-m-d');
            }

            // Sử dụng getInputConfig để đảm bảo đồng nhất cơ chế đối chiếu ca mẫu ACTIVE
            $inputResp = $this->getInputConfig($request);
            $data = $inputResp->getData(true);

            return response()->json([
                'status' => true,
                'data'   => $data['demandConfig'] ?? [],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi tải nhu cầu nhân sự: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 3. POST /api/schedule/demand
     * Lưu cấu hình nhu cầu nhân sự tuần vào rang_buoc và cập nhật trực tiếp nhu_cau_cas
     */
    public function saveDemand(Request $request)
    {
        $weekMonday = $request->input('weekMonday');
        if (!$weekMonday || !strtotime($weekMonday)) {
            return response()->json([
                'status'  => false,
                'message' => 'Ngày bắt đầu tuần (weekMonday) không hợp lệ (định dạng YYYY-MM-DD).',
            ], 422);
        }

        $useSameConfigForWeekend = (bool)$request->input('useSameConfigForWeekend', true);
        $weekdayDemand = $request->input('weekdayDemand');
        $weekendDemand = $request->input('weekendDemand');
        $saturdayDemand = $request->input('saturdayDemand');
        $sundayDemand = $request->input('sundayDemand');

        if (!is_array($weekdayDemand) || empty($weekdayDemand)) {
            return response()->json([
                'status'  => false,
                'message' => 'Dữ liệu nhu cầu nhân sự ngày thường không được để trống.',
            ], 422);
        }

        // Kiểm tra hợp lệ các số lượng (theo từng vai trò, kể cả vai trò mới)
        $allLists = array_filter([$weekdayDemand, $weekendDemand, $saturdayDemand, $sundayDemand], 'is_array');
        foreach ($allLists as $list) {
            foreach ($list as $item) {
                $values = array_merge(
                    [$item['phucVu'] ?? 0, $item['phaChe'] ?? 0, $item['thuNgan'] ?? 0],
                    is_array($item['roles'] ?? null) ? array_values($item['roles']) : []
                );
                foreach ($values as $v) {
                    if (!is_numeric($v) || $v < 0 || $v > 50) {
                        return response()->json([
                            'status'  => false,
                            'message' => 'Số lượng nhân viên cho mỗi vai trò phải từ 0 đến 50 và không được âm.',
                        ], 422);
                    }
                }
            }
        }

        DB::beginTransaction();
        try {
            $demandKey = "WEEKLY_DEMAND_{$weekMonday}";

            $metaPayload = [
                'useSameConfigForWeekend' => $useSameConfigForWeekend,
                'weekdayDemand'           => $weekdayDemand,
                'weekendDemand'           => $weekendDemand,
                'saturdayDemand'          => $saturdayDemand,
                'sundayDemand'            => $sundayDemand,
                'updated_at'              => Carbon::now()->toIso8601String(),
            ];

            RangBuoc::updateOrCreate(
                ['ma_rang_buoc' => $demandKey],
                [
                    'ten_rang_buoc'  => "Cấu hình nhu cầu nhân sự tuần {$weekMonday}",
                    'loai_rang_buoc' => 'SOFT',
                    'gia_tri'        => $metaPayload,
                ]
            );

            // Cập nhật bảng nhu_cau_cas cho 7 ngày của tuần: mỗi vai trò đang hoạt động (trừ Quản lý) một dòng / ca / ngày
            $roleList = RoleTag::where('trang_thai', 'ACTIVE')
                ->whereNotIn('ten_role', ['Quản lý', 'Manager'])
                ->orderBy('role_tag_id')
                ->get()
                ->map(fn ($r) => ['id' => $r->role_tag_id, 'name' => $r->ten_role])
                ->toArray();

            $mon = Carbon::parse($weekMonday);
            $sun = $mon->copy()->addDays(6);

            // Xóa các bản ghi cũ của tuần đó
            NhuCauCa::whereBetween('ngay_lam', [$mon->format('Y-m-d'), $sun->format('Y-m-d')])->delete();

            $shifts = CaMau::where('trang_thai', 'ACTIVE')->get()->keyBy('ca_mau_id');

            // 7 ngày trong tuần: 0=T2, 1=T3, 2=T4, 3=T5, 4=T6, 5=T7, 6=CN
            for ($dayIdx = 0; $dayIdx < 7; $dayIdx++) {
                $currentDate = $mon->copy()->addDays($dayIdx)->format('Y-m-d');
                $isWeekend = ($dayIdx === 5 || $dayIdx === 6);

                $activeDemandList = $weekdayDemand;

                if ($isWeekend) {
                    if ($useSameConfigForWeekend) {
                        // Chế độ A: Dùng chung cấu hình ngày thường cho cuối tuần
                        $activeDemandList = $weekdayDemand;
                    } else {
                        // Chế độ B: Thiết lập cuối tuần riêng
                        if ($dayIdx === 5 && is_array($saturdayDemand) && !empty($saturdayDemand)) {
                            $activeDemandList = $saturdayDemand;
                        } elseif ($dayIdx === 6 && is_array($sundayDemand) && !empty($sundayDemand)) {
                            $activeDemandList = $sundayDemand;
                        } elseif (is_array($weekendDemand) && !empty($weekendDemand)) {
                            $activeDemandList = $weekendDemand;
                        }
                    }
                }

                foreach ($activeDemandList as $dItem) {
                    $shiftId = $dItem['shiftId'] ?? null;
                    if (!$shiftId) {
                        // Khớp theo code / tên ca
                        $code = $dItem['id'] ?? '';
                        $timThay = array_search($code, \App\Support\MaCa::bang(), true);
                        if ($timThay !== false) {
                            $shiftId = $timThay;
                        }
                    }

                    if (!$shiftId || !$shifts->has($shiftId)) {
                        continue;
                    }

                    $roleCounts = $this->resolveRoleCounts($dItem, $roleList);

                    foreach ($roleCounts as $roleTagId => $count) {
                        NhuCauCa::create([
                            'ca_mau_id'    => $shiftId,
                            'ngay_lam'     => $currentDate,
                            'so_luong_can' => $count,
                            'role_tag_id'  => $roleTagId,
                            'ghi_chu'      => "Nhu cầu tuần {$weekMonday} - " . ($isWeekend ? ($useSameConfigForWeekend ? 'Cuối tuần (dùng chung)' : 'Cuối tuần (riêng)') : 'Ngày thường'),
                        ]);
                    }
                }
            }

            DB::commit();

            return response()->json([
                'status'  => true,
                'message' => 'Lưu cấu hình nhu cầu nhân sự thành công',
                'data'    => $metaPayload,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi lưu cấu hình nhu cầu nhân sự: ' . $e->getMessage(),
            ], 500);
        }
    }
}

