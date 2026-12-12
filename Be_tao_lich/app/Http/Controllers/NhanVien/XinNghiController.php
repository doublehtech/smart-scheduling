<?php

namespace App\Http\Controllers\NhanVien;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\YeuCauNghi;
use App\Models\NhanVien;
use App\Services\XinNghiService;
use App\Services\ThongBaoService;

class XinNghiController extends Controller
{
    protected XinNghiService $xinNghiService;

    public function __construct(XinNghiService $xinNghiService)
    {
        $this->xinNghiService = $xinNghiService;
    }

    /**
     * Xác định hồ sơ nhân viên từ tài khoản đang đăng nhập
     */
    private function resolveNhanVien(Request $request): ?NhanVien
    {
        $user = $request->user();
        if (!$user) return null;
        return $user->nhanVien ?? NhanVien::where('tai_khoan_id', $user->tai_khoan_id)->first();
    }

    /**
     * 1. GET /api/staff/leave-requests (Xem danh sách đơn xin nghỉ của chính tôi)
     */
    public function index(Request $request)
    {
        try {
            $nhanVien = $this->resolveNhanVien($request);
            if (!$nhanVien) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Không tìm thấy hồ sơ nhân viên tương ứng với tài khoản.',
                ], 404);
            }

            $leaves = YeuCauNghi::where('nhan_vien_id', $nhanVien->nhan_vien_id)
                ->orderByDesc('yeu_cau_nghi_id')
                ->get();

            $formatted = $leaves->map(fn($l) => $this->xinNghiService->formatLeaveRequest($l));

            return response()->json([
                'status'  => true,
                'message' => 'Lấy danh sách đơn xin nghỉ thành công.',
                'data'    => $formatted,
                'items'   => $formatted,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi tải danh sách đơn xin nghỉ: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 2. GET /api/staff/leave-requests/{id} (Xem chi tiết đơn xin nghỉ của mình)
     */
    public function show(Request $request, $id = null)
    {
        try {
            $nhanVien = $this->resolveNhanVien($request);
            if (!$nhanVien) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Không tìm thấy hồ sơ nhân viên.',
                ], 404);
            }

            $targetId = $id ?? $request->route('id') ?? $request->query('id');
            $numericId = (int)preg_replace('/\D/', '', (string)$targetId);

            $leave = YeuCauNghi::find($numericId);
            if (!$leave) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Đơn xin nghỉ phép không tồn tại.',
                ], 404);
            }

            // Bảo vệ quyền sở hữu: không cho xem đơn của nhân viên khác
            if ($leave->nhan_vien_id != $nhanVien->nhan_vien_id) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Bạn không có quyền truy cập đơn xin nghỉ của nhân viên khác.',
                ], 403);
            }

            $formatted = $this->xinNghiService->formatLeaveRequest($leave);

            return response()->json([
                'status' => true,
                'data'   => $formatted,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi lấy chi tiết đơn xin nghỉ: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 3. POST /api/staff/leave-requests (Gửi đơn xin nghỉ mới)
     */
    public function store(Request $request)
    {
        try {
            $nhanVien = $this->resolveNhanVien($request);
            if (!$nhanVien) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Không tìm thấy hồ sơ nhân viên.',
                ], 404);
            }

            // Trích xuất mã ca muốn xin nghỉ
            $rawShiftId = $request->input('shift_id')
                ?? $request->input('shiftId')
                ?? $request->input('shift.id')
                ?? $request->input('phan_cong_ca_id');

            $shiftId = (int)preg_replace('/\D/', '', (string)$rawShiftId);
            if (!$shiftId) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Vui lòng chọn ca làm việc cần xin nghỉ phép.',
                ], 422);
            }

            $reason = trim((string)($request->input('reason') ?? $request->input('ly_do') ?? ''));
            if (mb_strlen($reason) < 5) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Lý do xin nghỉ phép phải có tối thiểu 5 ký tự.',
                ], 422);
            }

            if (mb_strlen($reason) > 200) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Lý do xin nghỉ phép không được vượt quá 200 ký tự.',
                ], 422);
            }

            $note = $request->input('note') ?? $request->input('ghi_chu') ?? null;
            if ($note && mb_strlen($note) > 200) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Ghi chú thêm không được vượt quá 200 ký tự.',
                ], 422);
            }

            $leaveType = $request->input('leaveType') ?? $request->input('leave_type') ?? 'unpaid';

            // Tạo đơn xin nghỉ qua Service (đảm bảo nhân viên chỉ gửi cho chính mình)
            [$success, $msg, $data] = $this->xinNghiService->taoDon(
                $nhanVien,
                $shiftId,
                $reason,
                $note,
                $leaveType
            );

            if (!$success) {
                return response()->json([
                    'status'  => false,
                    'message' => $msg,
                ], 422);
            }

            ThongBaoService::guiChoQuanLy(
                'Có đơn xin nghỉ mới',
                ($nhanVien->ho_ten ?? 'Nhân viên') . ' vừa gửi đơn xin nghỉ. Lý do: ' . $reason,
                'leave',
                '/manager/leave'
            );

            return response()->json([
                'status'  => true,
                'message' => $msg,
                'data'    => $data,
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi tạo đơn xin nghỉ phép: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 4. POST /api/staff/leave-requests/{id}/cancel (Hủy đơn xin nghỉ phép khi đang PENDING)
     */
    public function cancel(Request $request, $id = null)
    {
        try {
            $nhanVien = $this->resolveNhanVien($request);
            if (!$nhanVien) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Không tìm thấy hồ sơ nhân viên.',
                ], 404);
            }

            $targetId = $id ?? $request->route('id') ?? $request->input('id');
            $numericId = (int)preg_replace('/\D/', '', (string)$targetId);

            if (!$numericId) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Vui lòng cung cấp mã đơn xin nghỉ cần hủy.',
                ], 422);
            }

            [$success, $msg, $data, $statusCode] = $this->xinNghiService->huyDon($numericId, $nhanVien->nhan_vien_id);

            if ($success) {
                $don = \App\Models\YeuCauNghi::find($numericId);
                $ngay = $don?->tu_ngay ? \Carbon\Carbon::parse($don->tu_ngay)->format('d/m/Y') : '';
                ThongBaoService::guiChoQuanLy(
                    'Nhân viên đã hủy đơn xin nghỉ',
                    ($nhanVien->ho_ten ?? 'Nhân viên') . ' đã hủy đơn xin nghỉ' . ($ngay ? " ngày {$ngay}" : '') . '.',
                    'leave',
                    '/manager/leave'
                );
            }

            return response()->json([
                'status'  => $success,
                'message' => $msg,
                'data'    => $data,
            ], $statusCode ?? ($success ? 200 : 422));
        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi hủy đơn xin nghỉ: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 5. GET /api/staff/leave-requests/replacement-requests (Danh sách yêu cầu nhận thay ca gửi cho nhân viên này)
     */
    public function getReplacementRequests(Request $request)
    {
        try {
            $nhanVien = $this->resolveNhanVien($request);
            if (!$nhanVien) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Không tìm thấy hồ sơ nhân viên tương ứng với tài khoản.',
                ], 404);
            }

            $list = $this->xinNghiService->layDanhSachYeuCauThayChoNhanVien($nhanVien->nhan_vien_id);

            return response()->json([
                'status'  => true,
                'message' => 'Lấy danh sách yêu cầu nhận thay ca thành công.',
                'data'    => $list,
                'items'   => $list,
                'total'   => count($list),
            ], 200);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi lấy danh sách yêu cầu nhận thay ca: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 6. POST /api/staff/leave-requests/{id}/confirm-replacement (Nhân viên xác nhận đồng ý nhận ca)
     */
    public function confirmReplacement(Request $request, $id)
    {
        try {
            $nhanVien = $this->resolveNhanVien($request);
            if (!$nhanVien) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Không tìm thấy hồ sơ nhân viên.',
                ], 404);
            }

            $numericId = (int)preg_replace('/\D/', '', (string)$id);
            if (!$numericId) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Mã đơn xin nghỉ không hợp lệ.',
                ], 422);
            }

            [$success, $msg, $data, $code] = $this->xinNghiService->xacNhanNhanThayCa($numericId, $nhanVien->nhan_vien_id);

            return response()->json([
                'status'  => $success,
                'message' => $msg,
                'data'    => $data,
            ], $code);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi khi xác nhận nhận thay ca: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 7. POST /api/staff/leave-requests/{id}/reject-replacement (Nhân viên từ chối nhận ca)
     */
    public function rejectReplacement(Request $request, $id)
    {
        try {
            $nhanVien = $this->resolveNhanVien($request);
            if (!$nhanVien) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Không tìm thấy hồ sơ nhân viên.',
                ], 404);
            }

            $numericId = (int)preg_replace('/\D/', '', (string)$id);
            if (!$numericId) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Mã đơn xin nghỉ không hợp lệ.',
                ], 422);
            }

            $reason = $request->input('reason') ?? $request->input('note') ?? 'Nhân viên bận việc không thể nhận ca';

            [$success, $msg, $data, $code] = $this->xinNghiService->tuChoiNhanThayCa($numericId, $nhanVien->nhan_vien_id, $reason);

            return response()->json([
                'status'  => $success,
                'message' => $msg,
                'data'    => $data,
            ], $code);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi khi từ chối nhận thay ca: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 8. GET /api/staff/leave-requests/my-shifts (Lấy nhanh danh sách ca làm việc sắp tới của nhân viên)
     * Tối ưu thay cho vòng lặp 5 tuần ở Frontend, sử dụng index (nhan_vien_id, ngay_lam)
     */
    public function getMyShifts(Request $request)
    {
        try {
            $nhanVien = $this->resolveNhanVien($request);
            if (!$nhanVien) {
                return response()->json(['status' => false, 'message' => 'Không tìm thấy hồ sơ nhân viên.'], 404);
            }

            $today = \Carbon\Carbon::today()->format('Y-m-d');
            $endDate = \Carbon\Carbon::today()->addDays(35)->format('Y-m-d');

            $caMaus = \App\Models\CaMau::where('trang_thai', 'ACTIVE')->get()->keyBy('ca_mau_id');
            $roleName = $nhanVien->roleTag?->ten_role ?? 'Phục vụ';

            $phanCongs = \App\Models\PhanCongCa::with(['caMau', 'lichLamViec'])
                ->where('nhan_vien_id', $nhanVien->nhan_vien_id)
                ->whereBetween('ngay_lam', [$today, $endDate])
                ->where(function ($q) {
                    $q->whereHas('lichLamViec', function ($lq) {
                        $lq->whereIn('trang_thai', ['CONFIRMED', 'PUBLISHED', 'DA_XAC_NHAN']);
                    })
                    ->orWhereNull('lich_id');
                })
                ->orderBy('ngay_lam', 'asc')
                ->get();

            $shifts = [];
            foreach ($phanCongs as $pc) {
                $cm = $pc->caMau ?? ($caMaus[$pc->ca_mau_id] ?? null);
                $startTime = $cm ? substr($cm->gio_bat_dau, 0, 5) : '06:00';
                $endTime = $cm ? substr($cm->gio_ket_thuc, 0, 5) : '12:00';

                $cCode = \App\Support\MaCa::cua($cm ? (int) $cm->ca_mau_id : null, $cm?->ten_ca, $cm?->gio_bat_dau);

                $shifts[] = [
                    'id'               => 'shift_' . $pc->phan_cong_ca_id,
                    'phan_cong_ca_id'  => $pc->phan_cong_ca_id,
                    'schedule_shift_id'=> $pc->phan_cong_ca_id,
                    'date'             => is_string($pc->ngay_lam) ? substr($pc->ngay_lam, 0, 10) : $pc->ngay_lam->format('Y-m-d'),
                    'shiftName'        => $cm ? $cm->ten_ca : ('Ca ' . $cCode),
                    'startTime'        => $startTime,
                    'endTime'          => $endTime,
                    'roleTag'          => $roleName,
                    'is_official'      => true,
                    'status'           => 'scheduled',
                ];
            }

            return response()->json([
                'status' => true,
                'data'   => $shifts,
                'shifts' => $shifts,
                'total'  => count($shifts),
            ], 200);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi khi tải danh sách ca làm việc: ' . $e->getMessage(),
            ], 500);
        }
    }
}

