<?php

namespace App\Http\Controllers\QuanLy;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\CaTrongService;

class CaTrongController extends Controller
{
    protected CaTrongService $caTrongService;

    public function __construct(CaTrongService $caTrongService)
    {
        $this->caTrongService = $caTrongService;
    }

    /**
     * 1. GET /api/manager/open-shifts (Quản lý xem danh sách ca trực mở)
     */
    public function index(Request $request)
    {
        try {
            $filters = [
                'status'      => $request->query('status'),
                'role_tag_id' => $request->query('role_tag_id'),
                'week'        => $request->query('week'),
            ];

            $list = $this->caTrongService->layDanhSachCaTrongQuanLy($filters);

            return response()->json([
                'status' => true,
                'data'   => $list,
                'items'  => $list,
                'total'  => count($list),
                'message'=> 'Lấy danh sách ca trực mở thành công.',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi tải danh sách ca trực mở: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 2. GET /api/manager/open-shifts/sources (Quản lý lấy nguồn tạo ca mở)
     */
    public function getSources(Request $request)
    {
        try {
            $weekMonday = $request->query('week') ?? $request->query('weekMonday');
            $sources = $this->caTrongService->layNguonMoCa($weekMonday);

            return response()->json([
                'status' => true,
                'data'   => $sources,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi tải danh mục nguồn mở ca: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 3. GET /api/manager/open-shifts/{id} (Xem chi tiết ca trực mở)
     */
    public function show(Request $request, $id)
    {
        try {
            $rawId = (int)preg_replace('/\D/', '', (string)$id);
            $shift = $this->caTrongService->layChiTietCaTrongQuanLy($rawId);

            if (!$shift) {
                return response()->json(['status' => false, 'message' => 'Không tìm thấy ca trực mở.'], 404);
            }

            return response()->json([
                'status' => true,
                'data'   => $shift,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi tải chi tiết ca trực mở: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 4. POST /api/manager/open-shifts (Quản lý tạo ca trực mở)
     */
    public function store(Request $request)
    {
        $request->validate([
            'date'      => 'required|date_format:Y-m-d',
            'shiftCode' => 'nullable|string',
            'ca_mau_id' => 'nullable|integer',
            'role'      => 'nullable|string',
            'role_tag_id' => 'nullable|integer',
            'needed'    => 'required|integer|min:1',
            'bonus'     => 'nullable|numeric|min:0',
            'note'      => 'nullable|string|max:500',
        ]);

        try {
            $user = $request->user();
            if (!$user) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Chưa đăng nhập hoặc phiên làm việc đã hết hạn.',
                ], 401);
            }
            $managerId = $user->tai_khoan_id;

            [$success, $message, $data, $code] = $this->caTrongService->taoCaTrongQuanLy(
                $request->all(),
                $managerId
            );

            if (!$success) {
                return response()->json(['status' => false, 'message' => $message], $code);
            }

            return response()->json([
                'status'  => true,
                'message' => $message,
                'data'    => $data,
                'shift'   => $data,
            ], $code);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi tạo ca trực mở: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 5. PUT /api/manager/open-shifts/{id} (Quản lý chỉnh sửa ca trực mở)
     */
    public function update(Request $request, $id = null)
    {
        try {
            $targetId = $id ?? $request->id ?? $request->shift_id ?? $request->ca_trong_id;
            $rawId = (int)preg_replace('/\D/', '', (string)$targetId);

            [$success, $message, $data, $code] = $this->caTrongService->capNhatCaTrongQuanLy(
                $rawId,
                $request->all()
            );

            if (!$success) {
                return response()->json(['status' => false, 'message' => $message], $code);
            }

            return response()->json([
                'status'  => true,
                'message' => $message,
                'data'    => $data,
            ], $code);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi cập nhật ca trực mở: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 6. POST /api/manager/open-shifts/{id}/cancel (Quản lý hủy ca trực mở)
     */
    public function cancel(Request $request, $id = null)
    {
        try {
            $targetId = $id ?? $request->id ?? $request->shift_id ?? $request->ca_trong_id;
            $rawId = (int)preg_replace('/\D/', '', (string)$targetId);

            [$success, $message, $data, $code] = $this->caTrongService->huyCaTrongQuanLy($rawId);

            return response()->json([
                'status'  => $success,
                'action'  => 'cancelled',
                'message' => $message,
            ], $code);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi khi hủy ca trực mở: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 7. POST /api/manager/open-shifts/{id}/approve (Quản lý duyệt nhân viên nhận ca)
     * ĐÂY LÀ THỜI ĐIỂM CHÍNH THỨC CẬP NHẬT PHÂN CÔNG VÀ LỊCH LÀM VIỆC
     */
    public function approve(Request $request, $id = null)
    {
        try {
            $targetId = $id ?? $request->id ?? $request->shift_id ?? $request->ca_trong_id;
            $rawId = (int)preg_replace('/\D/', '', (string)$targetId);
            $regId = (int)($request->registration_id ?? $request->registrationId ?? $request->dang_ky_id ?? $request->claim_id);

            if (!$regId) {
                return response()->json(['status' => false, 'message' => 'Thiếu thông tin registration_id cần duyệt.'], 422);
            }

            [$success, $message, $data, $code] = $this->caTrongService->xacNhanNhanCaQuanLy(
                $rawId,
                $regId
            );

            if (!$success) {
                return response()->json(['status' => false, 'message' => $message], $code);
            }

            return response()->json([
                'status'  => true,
                'message' => $message,
                'data'    => $data,
                'shift'   => $data,
            ], $code);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi khi xác nhận nhân viên nhận ca: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 8. POST /api/manager/open-shifts/{id}/reject (Quản lý từ chối yêu cầu nhận ca)
     */
    public function reject(Request $request, $id = null)
    {
        try {
            $targetId = $id ?? $request->id ?? $request->shift_id ?? $request->ca_trong_id;
            $rawId = (int)preg_replace('/\D/', '', (string)$targetId);
            $regId = (int)($request->registration_id ?? $request->registrationId ?? $request->dang_ky_id ?? $request->claim_id);
            $reason = (string)($request->reason ?? $request->ly_do ?? '');

            if (!$regId) {
                return response()->json(['status' => false, 'message' => 'Thiếu thông tin registration_id cần từ chối.'], 422);
            }

            [$success, $message, $data, $code] = $this->caTrongService->tuChoiNhanCaQuanLy(
                $rawId,
                $regId,
                $reason
            );

            if (!$success) {
                return response()->json(['status' => false, 'message' => $message], $code);
            }

            return response()->json([
                'status'  => true,
                'message' => $message,
                'data'    => $data,
                'shift'   => $data,
            ], $code);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi khi từ chối đăng ký: ' . $e->getMessage(),
            ], 500);
        }
    }
}

