<?php

namespace App\Http\Controllers\QuanLy;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\XinNghiService;
use App\Services\ThongBaoService;
use App\Models\YeuCauNghi;

class XinNghiController extends Controller
{
    protected XinNghiService $xinNghiService;

    public function __construct(XinNghiService $xinNghiService)
    {
        $this->xinNghiService = $xinNghiService;
    }

    /**
     * 1. GET /api/manager/leave-requests
     * Lấy danh sách toàn bộ đơn xin nghỉ trong hệ thống cho Quản lý (Giai đoạn 1)
     */
    public function index(Request $request)
    {
        try {
            $status = $request->query('status');
            $role = $request->query('role');
            $search = $request->query('q') ?? $request->query('search');

            $list = $this->xinNghiService->layDanhSachDonQuanLy($status, $role, $search);

            return response()->json([
                'status'  => true,
                'data'    => $list,
                'items'   => $list,
                'total'   => count($list),
                'message' => 'Lấy danh sách đơn xin nghỉ thành công.',
            ], 200);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi khi tải danh sách đơn xin nghỉ: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 2. GET /api/manager/leave-requests/{id}
     * Xem chi tiết một đơn xin nghỉ (Giai đoạn 2)
     */
    public function show(Request $request, $id)
    {
        try {
            $rawId = (int)preg_replace('/\D/', '', (string)$id);
            $detail = $this->xinNghiService->layChiTietDonQuanLy($rawId);

            if (!$detail) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Không tìm thấy đơn xin nghỉ.',
                ], 404);
            }

            return response()->json([
                'status'  => true,
                'data'    => $detail,
                'message' => 'Lấy chi tiết đơn xin nghỉ thành công.',
            ], 200);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi khi lấy chi tiết đơn: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 3.1. POST /api/manager/leave-requests/{id}/approve
     * Quản lý phê duyệt đơn xin nghỉ (Giai đoạn 3)
     */
    public function approve(Request $request, $id)
    {
        try {
            $rawId = (int)preg_replace('/\D/', '', (string)$id);
            $user = $request->user();
            $managerUserId = $user ? $user->id : 1;
            $note = $request->input('note') ?? $request->input('managerNote') ?? 'Quản lý đã duyệt đơn xin nghỉ.';

            [$success, $msg, $data, $code] = $this->xinNghiService->duyetDon($rawId, $managerUserId, $note);
            if ($success) {
                $this->thongBaoKetQua($rawId, true, (string) $note);
            }

            return response()->json([
                'status'  => $success,
                'message' => $msg,
                'data'    => $data,
            ], $code);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi khi phê duyệt đơn: ' . $e->getMessage(),
            ], 500);
        }
    }

    /** Thông báo + email kết quả duyệt đơn cho nhân viên xin nghỉ */
    private function thongBaoKetQua(int $donId, bool $duyet, string $ghiChu): void
    {
        $don = YeuCauNghi::find($donId);
        if (!$don) {
            return;
        }
        $ngay = \Carbon\Carbon::parse($don->tu_ngay)->format('d/m/Y');
        ThongBaoService::guiChoNhanVien(
            [$don->nhan_vien_id],
            $duyet ? 'Đơn xin nghỉ đã được duyệt' : 'Đơn xin nghỉ bị từ chối',
            $duyet
                ? "Đơn xin nghỉ ngày {$ngay} của bạn đã được quản lý duyệt."
                : "Đơn xin nghỉ ngày {$ngay} của bạn bị từ chối. Lý do: {$ghiChu}",
            'leave',
            '/employees/leave'
        );
    }

    /**
     * 3.2. POST /api/manager/leave-requests/{id}/reject
     * Quản lý từ chối đơn xin nghỉ (Giai đoạn 3)
     */
    public function reject(Request $request, $id)
    {
        try {
            $rawId = (int)preg_replace('/\D/', '', (string)$id);
            $user = $request->user();
            $managerUserId = $user ? $user->id : 1;
            $reason = $request->input('reason') ?? $request->input('managerNote') ?? $request->input('note');

            if (empty(trim((string)$reason))) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Vui lòng cung cấp lý do từ chối đơn xin nghỉ.',
                ], 422);
            }

            [$success, $msg, $data, $code] = $this->xinNghiService->tuChoiDon($rawId, $managerUserId, $reason);
            if ($success) {
                $this->thongBaoKetQua($rawId, false, (string) $reason);
            }

            return response()->json([
                'status'  => $success,
                'message' => $msg,
                'data'    => $data,
            ], $code);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi khi từ chối đơn: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 4. GET /api/manager/leave-requests/{id}/replacement-suggestions
     * Gợi ý ứng viên thay thế qua Gemini AI (Giai đoạn 4)
     */
    public function getReplacementSuggestions(Request $request, $id)
    {
        @set_time_limit(120); // gọi AI có thể mất vài giây
        try {
            $rawId = (int)preg_replace('/\D/', '', (string)$id);
            [$success, $errMsg, $candidates] = $this->xinNghiService->timUngVienThayThe($rawId);

            if (!$success) {
                return response()->json([
                    'status'  => false,
                    'message' => $errMsg ?: 'Không thể tìm ứng viên thay thế.',
                    'data'    => [],
                ], 404);
            }

            return response()->json([
                'status'  => true,
                'data'    => $candidates,
                'items'   => $candidates,
                'total'   => count($candidates),
                'message' => 'Đã tải danh sách ứng viên gợi ý thay thế thành công.',
            ], 200);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi khi tìm ứng viên thay thế: ' . $e->getMessage(),
                'data'    => [],
            ], 500);
        }
    }

    /**
     * 5. POST /api/manager/leave-requests/{id}/assign-replacement
     * Manager xác nhận phân công ứng viên thay thế vào ca (Giai đoạn 5)
     */
    public function assignReplacement(Request $request, $id)
    {
        try {
            $rawId = (int)preg_replace('/\D/', '', (string)$id);
            $user = $request->user();
            $managerUserId = $user ? $user->id : 1;

            $candidateInput = $request->input('replacementId')
                ?? $request->input('replacement_id')
                ?? $request->input('candidateId')
                ?? $request->input('id');

            if (empty($candidateInput)) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Chưa chọn nhân viên thay thế.',
                ], 422);
            }

            $replacementNhanVienId = (int)preg_replace('/\D/', '', (string)$candidateInput);

            [$success, $msg, $data, $code] = $this->xinNghiService->phanCongThayThe(
                $rawId,
                $managerUserId,
                $replacementNhanVienId
            );

            return response()->json([
                'status'  => $success,
                'message' => $msg,
                'data'    => $data,
            ], $code);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi khi phân công nhân viên thay thế: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 6. POST /api/manager/leave-requests/{id}/cancel-replacement
     * Quản lý rút lại đề nghị nhận thay ca để chọn ứng viên khác
     */
    public function cancelReplacement(Request $request, $id)
    {
        try {
            $rawId = (int)preg_replace('/\D/', '', (string)$id);
            $user = $request->user();
            $managerUserId = $user ? $user->id : 1;

            [$success, $msg, $data, $code] = $this->xinNghiService->rutYeuCauThayThe($rawId, $managerUserId);

            return response()->json([
                'status'  => $success,
                'message' => $msg,
                'data'    => $data,
            ], $code);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi khi rút đề nghị nhận thay ca: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 7. POST /api/manager/leave-requests/{id}/open-shift
     * Quản lý tạo ca trực mở từ đơn xin nghỉ đã duyệt
     */
    public function createOpenShift(Request $request, $id)
    {
        try {
            $rawId = (int)preg_replace('/\D/', '', (string)$id);
            [$success, $msg, $data, $code] = $this->xinNghiService->taoCaTrongTuDonNghi($rawId);

            return response()->json([
                'status'  => $success,
                'message' => $msg,
                'data'    => $data,
            ], $code);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi khi tạo ca trực mở: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * GET /api/manager/leave-requests/employee-shifts?employee_id=&date=YYYY-MM-DD
     * Các ca chính thức chưa bắt đầu của nhân viên trong ngày đó (rỗng nếu không có ca).
     */
    public function employeeShifts(Request $request)
    {
        $nhanVienId = (int) preg_replace('/\D/', '', (string) ($request->query('employee_id') ?? $request->query('nhan_vien_id')));
        $ngay = (string) $request->query('date', '');
        $nv = $nhanVienId ? \App\Models\NhanVien::find($nhanVienId) : null;
        if (!$nv || strtoupper((string) $nv->trang_thai) !== 'ACTIVE') {
            return response()->json(['status' => false, 'message' => 'Nhân viên không tồn tại hoặc đã nghỉ việc.', 'data' => []], 422);
        }
        $d = \DateTime::createFromFormat('Y-m-d', $ngay);
        if (!$d || $d->format('Y-m-d') !== $ngay) {
            return response()->json(['status' => false, 'message' => 'Ngày không hợp lệ.', 'data' => []], 422);
        }
        if ($ngay < \Carbon\Carbon::today()->toDateString()) {
            return response()->json(['status' => false, 'message' => 'Chỉ được chọn ngày từ hôm nay trở đi.', 'data' => []], 422);
        }

        $ds = $this->xinNghiService->layCaNhanVienTheoNgay($nhanVienId, $ngay);
        return response()->json(['status' => true, 'data' => $ds, 'total' => count($ds)]);
    }

    /**
     * POST /api/manager/leave-requests
     * Quản lý tạo đơn xin nghỉ HỘ nhân viên (chỉ nhân viên đang làm việc, ca chính thức chưa bắt đầu).
     */
    public function store(Request $request)
    {
        try {
            $nhanVienId = (int) preg_replace('/\D/', '', (string) ($request->input('employee_id') ?? $request->input('nhan_vien_id')));
            $nv = $nhanVienId ? \App\Models\NhanVien::find($nhanVienId) : null;
            if (!$nv || strtoupper((string) $nv->trang_thai) !== 'ACTIVE') {
                return response()->json(['status' => false, 'message' => 'Chỉ tạo đơn cho nhân viên đang làm việc.'], 422);
            }

            $shiftId = (int) preg_replace('/\D/', '', (string) ($request->input('shift_id') ?? $request->input('phan_cong_ca_id')));
            if (!$shiftId) {
                return response()->json(['status' => false, 'message' => 'Vui lòng chọn ca làm việc cần xin nghỉ.'], 422);
            }

            $reason = trim((string) ($request->input('reason') ?? ''));
            if (mb_strlen($reason) < 5 || mb_strlen($reason) > 200) {
                return response()->json(['status' => false, 'message' => 'Lý do xin nghỉ phải từ 5 đến 200 ký tự.'], 422);
            }

            [$ok, $msg, $data] = $this->xinNghiService->taoDon(
                $nv,
                $shiftId,
                $reason,
                $request->input('note'),
                (string) ($request->input('leaveType') ?? $request->input('leave_type') ?? 'unpaid')
            );
            if (!$ok) {
                return response()->json(['status' => false, 'message' => $msg], 422);
            }

            ThongBaoService::guiChoNhanVien(
                [$nv->nhan_vien_id],
                'Quản lý đã tạo đơn xin nghỉ cho bạn',
                'Quản lý vừa tạo đơn xin nghỉ giúp bạn (đang chờ duyệt). Lý do: ' . $reason,
                'leave',
                '/employees/leave'
            );

            return response()->json(['status' => true, 'message' => 'Đã tạo đơn xin nghỉ cho ' . $nv->ho_ten . '.', 'data' => $data], 201);
        } catch (\Throwable $e) {
            return response()->json(['status' => false, 'message' => 'Lỗi tạo đơn xin nghỉ: ' . $e->getMessage()], 500);
        }
    }
}

