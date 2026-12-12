<?php

namespace App\Http\Controllers\NhanVien;

use App\Http\Controllers\Controller;
use App\Services\ChamCongService;
use Illuminate\Http\Request;

/**
 * Controller Chấm công dành cho Nhân viên (Staff):
 * - Xem ca hôm nay & cấu hình GPS cửa hàng
 * - Check-in / Check-out GPS theo giờ máy chủ
 * - Xem lịch sử chấm công cá nhân
 */
class ChamCongController extends Controller
{
    protected ChamCongService $chamCongService;

    public function __construct(ChamCongService $chamCongService)
    {
        $this->chamCongService = $chamCongService;
    }

    /**
     * GET /api/attendance/today
     */
    public function today(Request $request)
    {
        try {
            $res = $this->chamCongService->layCaHomNay($request->user());
            if (!$res['ok']) {
                return response()->json(['status' => false, 'message' => $res['message']], $res['status']);
            }

            return response()->json([
                'status'       => true,
                'message'      => $res['message'],
                'server_time'  => $res['server_time'],
                'shifts'       => $res['shifts'],
                'store_config' => $res['store_config'],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi tải ca chấm công hôm nay: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /api/attendance/check-in
     */
    public function checkIn(Request $request)
    {
        try {
            $phanCongCaId = (int)$request->input('phan_cong_ca_id', 0);
            if ($phanCongCaId <= 0) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Hôm nay bạn không có ca làm việc',
                ], 422);
            }

            $res = $this->chamCongService->thucHienCheckIn(
                $request->user(),
                $phanCongCaId,
                $request->input('lat'),
                $request->input('lng'),
                $request->input('accuracy'),
                $request->input('position_timestamp'),
                $request->input('device_id'),
                $request->file('anh')
            );

            if (!$res['ok']) {
                return response()->json([
                    'status'   => false,
                    'code'     => $res['code'] ?? null,
                    'message'  => $res['message'],
                    'distance' => $res['distance'] ?? null,
                    'radius'   => $res['radius'] ?? null,
                ], $res['status']);
            }

            return response()->json([
                'status'      => true,
                'message'     => $res['message'],
                'serverTime'  => $res['serverTime'],
                'check_in_at' => $res['check_in_at'],
                'distance'    => $res['distance'],
                'data'        => $res['data'],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi khi thực hiện check-in: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /api/attendance/check-out
     */
    public function checkOut(Request $request)
    {
        try {
            $phanCongCaId = (int)$request->input('phan_cong_ca_id', 0);
            if ($phanCongCaId <= 0) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Hôm nay bạn không có ca làm việc',
                ], 422);
            }

            $res = $this->chamCongService->thucHienCheckOut(
                $request->user(),
                $phanCongCaId,
                $request->input('lat'),
                $request->input('lng'),
                $request->input('accuracy'),
                $request->input('position_timestamp'),
                $request->input('device_id')
            );

            if (!$res['ok']) {
                return response()->json([
                    'status'   => false,
                    'code'     => $res['code'] ?? null,
                    'message'  => $res['message'],
                    'distance' => $res['distance'] ?? null,
                    'radius'   => $res['radius'] ?? null,
                ], $res['status']);
            }

            return response()->json([
                'status'           => true,
                'message'          => $res['message'],
                'serverTime'       => $res['serverTime'],
                'check_out_at'     => $res['check_out_at'],
                'workedMinutes'    => $res['workedMinutes'],
                'attendanceStatus' => $res['attendanceStatus'],
                'distance'         => $res['distance'],
                'data'             => $res['data'],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi khi thực hiện check-out: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * GET /api/attendance/my?from&to
     */
    public function myHistory(Request $request)
    {
        try {
            $res = $this->chamCongService->layLichSuCuaToi(
                $request->user(),
                $request->query('from'),
                $request->query('to')
            );

            if (!$res['ok']) {
                return response()->json(['status' => false, 'message' => $res['message']], $res['status']);
            }

            return response()->json([
                'status'  => true,
                'records' => $res['records'],
                'data'    => $res['records'],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi tải lịch sử chấm công: ' . $e->getMessage(),
            ], 500);
        }
    }
}
