<?php

namespace App\Http\Controllers\NhanVien;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\NhanVien;
use App\Services\CaTrongService;

class CaTrongController extends Controller
{
    protected CaTrongService $caTrongService;

    public function __construct(CaTrongService $caTrongService)
    {
        $this->caTrongService = $caTrongService;
    }

    /**
     * Xác định nhân viên đang đăng nhập
     */
    private function resolveNhanVien(Request $request): ?NhanVien
    {
        $user = $request->user();
        if (!$user) return null;
        return $user->nhanVien ?? NhanVien::where('tai_khoan_id', $user->tai_khoan_id)->first();
    }

    /**
     * 1. GET /api/staff/open-shifts (Xem danh sách ca trực mở phù hợp cho Staff)
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();
            if (!$user) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Chưa đăng nhập hoặc phiên làm việc đã hết hạn.',
                ], 401);
            }

            $nhanVien = $this->resolveNhanVien($request);
            if (!$nhanVien) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Không tìm thấy thông tin nhân viên.',
                    'data'    => [],
                ], 403);
            }

            $list = $this->caTrongService->layDanhSachCaTrongNhanVien($nhanVien->nhan_vien_id);

            return response()->json([
                'status'  => true,
                'data'    => $list,
                'items'   => $list,
                'message' => 'Lấy danh sách ca mở thành công.',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi tải danh sách ca trực mở: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 2. GET /api/staff/open-shifts/my-claims (Xem danh sách ca nhân viên đã đăng ký nhận)
     */
    public function myClaims(Request $request)
    {
        try {
            $user = $request->user();
            if (!$user) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Chưa đăng nhập hoặc phiên làm việc đã hết hạn.',
                ], 401);
            }

            $nhanVien = $this->resolveNhanVien($request);
            if (!$nhanVien) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Không tìm thấy thông tin nhân viên.',
                    'data'    => [],
                ], 403);
            }

            $claims = $this->caTrongService->layDanhSachCaDaDangKyNhanVien($nhanVien->nhan_vien_id);

            return response()->json([
                'status'  => true,
                'data'    => $claims,
                'items'   => $claims,
                'message' => 'Lấy danh sách ca đã đăng ký thành công.',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi tải danh sách ca đã đăng ký: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 3. GET /api/staff/open-shifts/{id} (Xem chi tiết một ca mở)
     */
    public function show(Request $request, $id)
    {
        try {
            $nhanVien = $this->resolveNhanVien($request);
            $rawId = (int)preg_replace('/\D/', '', (string)$id);
            $empCode = $nhanVien ? ('NV' . str_pad($nhanVien->nhan_vien_id, 3, '0', STR_PAD_LEFT)) : null;

            $ct = \App\Models\CaTrong::with([
                'caMau',
                'roleTag',
                'phanCongCa.caMau',
                'dangKyCaTrongs.nhanVien.roleTag',
            ])->find($rawId);

            if (!$ct) {
                return response()->json(['status' => false, 'message' => 'Không tìm thấy ca trực mở.'], 404);
            }

            [$caMaus, $codeMap] = $this->caTrongService->getShiftCodeMap();
            $formatted = $this->caTrongService->formatCaTrong($ct, $caMaus, $codeMap, $empCode);

            return response()->json([
                'status' => true,
                'data'   => $formatted,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi tải chi tiết ca trực mở: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 4. POST /api/staff/open-shifts/{id}/claim (Staff gửi yêu cầu đăng ký nhận ca)
     * Ghi nhận trạng thái PENDING - TUYỆT ĐỐI KHÔNG CẬP NHẬT PHÂN CÔNG TẠI ĐÂY
     */
    public function claim(Request $request, $id = null)
    {
        try {
            $user = $request->user();
            if (!$user) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Chưa đăng nhập hoặc phiên làm việc đã hết hạn.',
                ], 401);
            }

            $nhanVien = $this->resolveNhanVien($request);
            if (!$nhanVien) {
                return response()->json(['status' => false, 'message' => 'Không tìm thấy thông tin nhân viên.'], 403);
            }

            $targetId = $id ?? $request->id ?? $request->shift_id ?? $request->ca_trong_id;
            $rawId = (int)preg_replace('/\D/', '', (string)$targetId);
            $note = $request->note ?? $request->ghi_chu ?? null;

            [$success, $message, $data, $code] = $this->caTrongService->nhanVienDangKyNhanCa(
                $nhanVien->nhan_vien_id,
                $rawId,
                $note,
                $request->input('version') !== null ? (int)$request->input('version') : null
            );

            if (!$success) {
                return response()->json(['status' => false, 'message' => $message], $code);
            }

            return response()->json([
                'status'  => true,
                'ok'      => true,
                'message' => $message,
                'shift'   => $data['shift'] ?? null,
                'data'    => $data['dang_ky'] ?? null,
            ], $code);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi khi đăng ký nhận ca: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 5. POST /api/staff/open-shifts/{id}/cancel-claim (Staff hủy yêu cầu đăng ký nhận ca khi còn PENDING)
     */
    public function cancelClaim(Request $request, $id = null)
    {
        try {
            $user = $request->user();
            if (!$user) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Chưa đăng nhập hoặc phiên làm việc đã hết hạn.',
                ], 401);
            }

            $nhanVien = $this->resolveNhanVien($request);
            if (!$nhanVien) {
                return response()->json(['status' => false, 'message' => 'Không tìm thấy thông tin nhân viên.'], 403);
            }

            $targetId = $id ?? $request->id ?? $request->shift_id ?? $request->ca_trong_id;
            $rawId = (int)preg_replace('/\D/', '', (string)$targetId);

            [$success, $message, $data, $code] = $this->caTrongService->nhanVienHuyDangKy(
                $nhanVien->nhan_vien_id,
                $rawId
            );

            return response()->json([
                'status'  => $success,
                'message' => $message,
            ], $code);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi khi hủy yêu cầu nhận ca: ' . $e->getMessage(),
            ], 500);
        }
    }
}

