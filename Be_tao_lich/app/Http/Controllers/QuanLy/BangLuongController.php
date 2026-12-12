<?php

namespace App\Http\Controllers\QuanLy;

use App\Http\Controllers\Controller;
use App\Services\BangLuongService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class BangLuongController extends Controller
{
    protected BangLuongService $bangLuongService;

    public function __construct(BangLuongService $bangLuongService)
    {
        $this->bangLuongService = $bangLuongService;
    }

    /**
     * Xác định khoảng ngày từ Request (hỗ trợ month, week, range)
     */
    private function resolveRange(Request $request): array
    {
        $month = $request->query('month') ?? $request->input('month');
        $from = $request->query('from') ?? $request->input('from');
        $to = $request->query('to') ?? $request->input('to');
        $period = $request->query('period') ?? $request->input('period') ?? 'month';
        $periodKey = $request->query('periodKey') ?? $request->input('periodKey');

        if ($month && preg_match('/^\d{4}-\d{2}$/', $month)) {
            $startDate = Carbon::parse($month . '-01')->startOfMonth()->format('Y-m-d');
            $endDate = Carbon::parse($month . '-01')->endOfMonth()->format('Y-m-d');
            return [$startDate, $endDate, $month];
        }

        if ($from && $to && strtotime($from) && strtotime($to)) {
            $startDate = Carbon::parse($from)->format('Y-m-d');
            $endDate = Carbon::parse($to)->format('Y-m-d');
            $key = $periodKey ?: $this->bangLuongService->resolvePeriodKey($startDate, $endDate);
            return [$startDate, $endDate, $key];
        }

        // Mặc định tháng hiện tại
        $now = Carbon::now();
        $startDate = $now->copy()->startOfMonth()->format('Y-m-d');
        $endDate = $now->copy()->endOfMonth()->format('Y-m-d');
        return [$startDate, $endDate, $now->format('Y-m')];
    }

    /**
     * GET /api/manager/payroll/summary
     * Lấy tổng hợp bảng lương theo kỳ
     */
    public function summary(Request $request)
    {
        try {
            [$from, $to, $periodKey] = $this->resolveRange($request);
            $data = $this->bangLuongService->tinhLuongKy($from, $to, $periodKey);

            return response()->json($data);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi tải dữ liệu bảng lương: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * GET /api/manager/payroll (Alias cho summary)
     */
    public function index(Request $request)
    {
        return $this->summary($request);
    }

    /**
     * GET /api/manager/payroll/{id}/payslip
     * Chi tiết phiếu lương của 1 nhân viên
     */
    public function payslip(Request $request, $id)
    {
        try {
            $rawId = (int)preg_replace('/\D/', '', (string)$id);
            if ($rawId <= 0) {
                return response()->json(['status' => false, 'message' => 'Mã nhân viên không hợp lệ.'], 400);
            }

            [$from, $to, $periodKey] = $this->resolveRange($request);
            $data = $this->bangLuongService->getEmployeePayslip($rawId, $from, $to, $periodKey);

            return response()->json($data);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi tải chi tiết phiếu lương: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /api/manager/payroll/lock
     * Chốt kỳ lương (Manager) - Lưu snapshot an toàn bằng Database Transaction
     */
    public function lock(Request $request)
    {
        try {
            [$from, $to, $periodKey] = $this->resolveRange($request);
            $user = $request->user();
            $managerTaiKhoanId = $user ? $user->tai_khoan_id : 1;

            $result = $this->bangLuongService->chotKyLuong($from, $to, $managerTaiKhoanId, $periodKey);

            if (!$result['status']) {
                return response()->json($result, 422);
            }

            return response()->json($result, 200);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi chốt kỳ lương: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /api/manager/payroll/unlock
     * Mở chốt kỳ lương (Manager)
     */
    public function unlock(Request $request)
    {
        try {
            [$from, $to, $periodKey] = $this->resolveRange($request);
            $result = $this->bangLuongService->moChotKyLuong($from, $to, $periodKey);
            return response()->json($result, $result['status'] ? 200 : 422);
        } catch (\Throwable $e) {
            return response()->json(['status' => false, 'message' => 'Lỗi mở chốt kỳ lương: ' . $e->getMessage()], 500);
        }
    }
}
