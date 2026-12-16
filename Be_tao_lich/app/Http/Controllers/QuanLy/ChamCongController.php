<?php

namespace App\Http\Controllers\QuanLy;

use App\Http\Controllers\Controller;
use App\Services\ChamCongService;
use Illuminate\Http\Request;

/**
 * Controller Chấm công dành cho Quản lý (Manager):
 * - Xem bảng đối soát chấm công & số liệu thống kê theo từng trạng thái
 * - Điều chỉnh / tạo mới giờ chấm công
 * - Xem lịch sử các lần chỉnh sửa
 */
class ChamCongController extends Controller
{
    protected ChamCongService $chamCongService;

    public function __construct(ChamCongService $chamCongService)
    {
        $this->chamCongService = $chamCongService;
    }

    /**
     * GET /api/manager/attendance?from&to&nhan_vien_id&status
     */
    public function index(Request $request)
    {
        try {
            $res = $this->chamCongService->layDanhSachQuanLy(
                $request->query('from'),
                $request->query('to'),
                $request->query('nhan_vien_id'),
                $request->query('status')
            );

            return response()->json([
                'status'      => true,
                'from'        => $res['from'],
                'to'          => $res['to'],
                'periodLabel' => $res['periodLabel'],
                'counts'      => $res['counts'],
                'rows'        => $res['rows'],
                'employees'   => $res['employees'],
                'roles'       => $res['roles'],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi tải dữ liệu đối soát chấm công: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * PUT /api/manager/attendance/{phan_cong_ca_id}
     */
    public function adjust(Request $request, $phanCongCaId)
    {
        try {
            $rawId = (int)$phanCongCaId;
            $res = $this->chamCongService->dieuChinhChamCong(
                $request->user(),
                $rawId,
                $request->all()
            );

            if (!$res['ok']) {
                return response()->json(['status' => false, 'message' => $res['message']], $res['status']);
            }

            return response()->json([
                'status'  => true,
                'message' => $res['message'],
                'data'    => $res['row'],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi điều chỉnh chấm công: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /api/manager/attendance/{phan_cong_ca_id}/fraud   body: { ly_do }
     * Đánh dấu lần check-in là gian lận -> ca tính là vắng.
     */
    public function markFraud(Request $request, $phanCongCaId)
    {
        return $this->phanHoiGianLan(fn() => $this->chamCongService->danhDauGianLan(
            $request->user(), (int)$phanCongCaId, $request->all()
        ));
    }

    /**
     * POST /api/manager/attendance/{phan_cong_ca_id}/fraud/cancel   body: { ly_do? }
     * Hủy đánh dấu gian lận, khôi phục giờ chấm công gốc.
     */
    public function cancelFraud(Request $request, $phanCongCaId)
    {
        return $this->phanHoiGianLan(fn() => $this->chamCongService->huyDanhDauGianLan(
            $request->user(), (int)$phanCongCaId, $request->all()
        ));
    }

    private function phanHoiGianLan(callable $fn)
    {
        try {
            $res = $fn();
            if (!$res['ok']) {
                return response()->json(['status' => false, 'message' => $res['message']], $res['status']);
            }
            return response()->json([
                'status'  => true,
                'message' => $res['message'],
                'data'    => $res['row'],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi xử lý đánh dấu gian lận: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * GET /api/manager/attendance/{phan_cong_ca_id}/history
     */
    public function history($phanCongCaId)
    {
        try {
            $rawId = (int)$phanCongCaId;
            $res = $this->chamCongService->layLichSuDieuChinh($rawId);

            if (!$res['ok']) {
                return response()->json(['status' => false, 'message' => $res['message']], $res['status']);
            }

            return response()->json([
                'status'  => true,
                'history' => $res['history'],
                'data'    => $res['history'],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi tải lịch sử chỉnh sửa chấm công: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * GET /api/manager/attendance/{phan_cong_ca_id}/photo
     * Trả file ảnh check-in từ disk riêng tư cho Manager (yêu cầu xác thực Bearer token).
     */
    public function photo($phanCongCaId)
    {
        try {
            $res = $this->chamCongService->layAnhCheckIn((int)$phanCongCaId);
            if (!$res['ok']) {
                return response()->json([
                    'status'  => false,
                    'code'    => $res['code'] ?? null,
                    'message' => $res['message'],
                ], $res['status']);
            }

            if (!empty($res['url'])) {
                return redirect()->away($res['url']);
            }

            return response()->file($res['path'], [
                'Cache-Control' => 'private, no-store, max-age=0',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi tải ảnh check-in: ' . $e->getMessage(),
            ], 500);
        }
    }
}
