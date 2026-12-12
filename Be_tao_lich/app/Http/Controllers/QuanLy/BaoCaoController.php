<?php

namespace App\Http\Controllers\QuanLy;

use App\Http\Controllers\Controller;
use App\Services\BaoCaoService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BaoCaoController extends Controller
{
    protected BaoCaoService $baoCaoService;

    public function __construct(BaoCaoService $baoCaoService)
    {
        $this->baoCaoService = $baoCaoService;
    }

    /**
     * GET /api/manager/reports/options
     * Lấy danh sách vị trí công việc trực tiếp từ bảng role_tags trong MySQL
     */
    public function options(): JsonResponse
    {
        return response()->json([
            'status' => true,
            'roleTags' => $this->baoCaoService->getRoleTags(),
        ]);
    }

    /**
     * GET /api/manager/reports/overview
     * Lấy thẻ chỉ số tổng quan (KPIs) và dữ liệu cho 3 biểu đồ
     */
    public function overview(Request $request): JsonResponse
    {
        $period = (string)$request->query('period', 'week');
        $from = $request->query('from');
        $to = $request->query('to');
        $roleTag = (string)$request->query('roleTag', 'all');

        $data = $this->baoCaoService->getOverview($period, $from, $to, $roleTag);

        return response()->json([
            'status' => true,
            'data' => $data,
        ]);
    }

    /**
     * GET /api/manager/reports/data
     * Lấy dữ liệu bảng xem trước cho từng loại báo cáo
     */
    public function data(Request $request): JsonResponse
    {
        $type = (string)$request->query('type', 'hours');
        $period = (string)$request->query('period', 'week');
        $from = $request->query('from');
        $to = $request->query('to');
        $roleTag = (string)$request->query('roleTag', 'all');

        $data = $this->baoCaoService->getData($type, $period, $from, $to, $roleTag);

        return response()->json([
            'status' => true,
            'data' => $data,
        ]);
    }

    /**
     * GET /api/manager/reports/export-excel
     * Xuất file Excel chuyên nghiệp (4 Sheets + 3 Biểu đồ Native Excel)
     */
    public function exportExcel(Request $request): StreamedResponse
    {
        $period = (string)$request->query('period', 'week');
        $from = $request->query('from');
        $to = $request->query('to');
        $roleTag = (string)$request->query('roleTag', 'all');
        $user = $request->user();
        $userName = $user ? ($user->name ?? $user->email) : 'Quản lý';

        $spreadsheet = $this->baoCaoService->exportExcel($period, $from, $to, $roleTag, $userName);

        $nowStr = Carbon::now()->format('Y-m-d');
        $range = ($from && $to) ? "_{$from}_{$to}" : '';
        $fileName = "SMART_SCHEDULING_BAO_CAO_{$period}{$range}_{$nowStr}.xlsx";

        $response = new StreamedResponse(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->setIncludeCharts(true);
            $writer->save('php://output');
        });

        $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->headers->set('Content-Disposition', "attachment; filename=\"{$fileName}\"");
        $response->headers->set('Cache-Control', 'max-age=0');
        $response->headers->set('Pragma', 'public');

        return $response;
    }
}

