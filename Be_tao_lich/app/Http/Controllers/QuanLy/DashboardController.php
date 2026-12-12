<?php

namespace App\Http\Controllers\QuanLy;

use App\Http\Controllers\Controller;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class DashboardController extends Controller
{
    protected DashboardService $dashboardService;

    public function __construct(DashboardService $dashboardService)
    {
        $this->dashboardService = $dashboardService;
    }

    /**
     * GET /api/manager/dashboard/options
     * Lấy danh sách ca mẫu và danh sách vị trí công việc từ MySQL
     */
    public function options(Request $request): JsonResponse
    {
        try {
            $data = $this->dashboardService->getOptions();

            return response()->json([
                'status'   => true,
                'shifts'   => $data['shifts'],
                'roleTags' => $data['roleTags'],
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi khi tải danh mục Dashboard: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * GET /api/manager/dashboard/overview
     * Lấy 5 thẻ KPI, 4 biểu đồ và danh sách todo
     */
    public function overview(Request $request): JsonResponse
    {
        try {
            $period = (string)$request->query('period', 'month');
            $from = $request->query('from');
            $to = $request->query('to');
            $shiftName = (string)$request->query('shiftName', 'all');
            $roleTag = (string)$request->query('roleTag', 'all');

            $data = $this->dashboardService->getOverview($period, $from, $to, $shiftName, $roleTag);

            return response()->json([
                'status' => true,
                'data'   => $data,
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi khi tải tổng quan Dashboard: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * GET /api/manager/dashboard/weekly-schedule
     * Lịch làm việc tuần này có PHÂN TRANG NHÂN VIÊN
     */
    public function weeklySchedule(Request $request): JsonResponse
    {
        try {
            $week = $request->query('week');
            $page = (int)$request->query('page', 1);
            $perPage = (int)$request->query('per_page', 7);
            $shiftName = (string)$request->query('shiftName', 'all');
            $roleTag = (string)$request->query('roleTag', 'all');

            $data = $this->dashboardService->getWeeklySchedule($week, $page, $perPage, $shiftName, $roleTag);

            return response()->json([
                'status'     => true,
                'weekLabel'  => $data['weekLabel'],
                'from'       => $data['from'],
                'to'         => $data['to'],
                'schedule'   => $data['schedule'],
                'pagination' => $data['pagination'],
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi khi tải lịch làm việc tuần: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * GET /api/manager/dashboard/understaffed-shifts
     * Danh sách ca còn thiếu người trong 14 ngày tới (có phân trang)
     */
    public function understaffedShifts(Request $request): JsonResponse
    {
        try {
            $days = (int)$request->query('days', 14);
            $page = (int)$request->query('page', 1);
            $perPage = (int)$request->query('per_page', 10);

            $data = $this->dashboardService->getUnderstaffedShifts($days, $page, $perPage);

            return response()->json([
                'status'     => true,
                'rows'       => $data['rows'],
                'total'      => $data['total'],
                'pagination' => $data['pagination'],
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi khi tải danh sách ca thiếu người: ' . $e->getMessage(),
            ], 500);
        }
    }
}

