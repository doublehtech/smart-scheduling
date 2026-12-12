<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Http\Controllers\QuanLy\CaTrongController as QuanLyCaTrongController;
use App\Http\Controllers\NhanVien\CaTrongController as NhanVienCaTrongController;

/**
 * Controller tương thích ngược (Legacy Controller Proxy)
 * 
 * Đóng vai trò Proxy chuyển tiếp trong suốt (transparent proxy) sang Controller tương ứng:
 * - QuanLy\CaTrongController: Cho các tác vụ Quản lý (/open-shifts, /open-shifts/*)
 * - NhanVien\CaTrongController: Cho các tác vụ Nhân viên (/employees/open-shifts, /open-shifts/{id}/claim)
 * 
 * TUYỆT ĐỐI:
 * - Không tự phân biệt Manager/Staff bằng logic thủ công.
 * - Không tự truy vấn thông tin nhân viên hoặc tài khoản.
 * - Không tự phân tích/xử lý request, ID hay định dạng response.
 * - Không có bất kỳ fallback tài khoản mặc định (ID = 1).
 */
class CaTrongController extends Controller
{
    protected QuanLyCaTrongController $quanLyController;
    protected NhanVienCaTrongController $nhanVienController;

    public function __construct(
        QuanLyCaTrongController $quanLyController,
        NhanVienCaTrongController $nhanVienController
    ) {
        $this->quanLyController = $quanLyController;
        $this->nhanVienController = $nhanVienController;
    }

    /**
     * GET /api/open-shifts (Legacy Manager List)
     */
    public function index(Request $request)
    {
        return $this->quanLyController->index($request);
    }

    /**
     * GET /api/employees/open-shifts (Legacy Staff List)
     */
    public function getForEmployee(Request $request)
    {
        return $this->nhanVienController->index($request);
    }

    /**
     * GET /api/employees/open-shifts/my-claims (Legacy Staff Claims)
     */
    public function myClaims(Request $request)
    {
        return $this->nhanVienController->myClaims($request);
    }

    /**
     * GET /api/open-shifts/sources (Legacy Manager Sources)
     */
    public function getSources(Request $request)
    {
        return $this->quanLyController->getSources($request);
    }

    /**
     * GET /api/open-shifts/{id} (Legacy Manager Detail)
     */
    public function show(Request $request, $id)
    {
        return $this->quanLyController->show($request, $id);
    }

    /**
     * POST /api/open-shifts (Legacy Manager Create)
     */
    public function store(Request $request)
    {
        return $this->quanLyController->store($request);
    }

    /**
     * PUT /api/open-shifts/{id} (Legacy Manager Update)
     */
    public function update(Request $request, $id = null)
    {
        return $this->quanLyController->update($request, $id);
    }

    /**
     * POST /api/open-shifts/{id}/cancel (Legacy Manager Cancel)
     */
    public function cancel(Request $request, $id = null)
    {
        return $this->quanLyController->cancel($request, $id);
    }

    /**
     * POST /api/employees/open-shifts/{id}/claim hoặc /api/open-shifts/{id}/claim (Legacy Staff Claim)
     */
    public function claim(Request $request, $id = null)
    {
        return $this->nhanVienController->claim($request, $id);
    }

    /**
     * POST /api/employees/open-shifts/{id}/cancel-claim (Legacy Staff Cancel Claim)
     */
    public function cancelClaim(Request $request, $id = null)
    {
        return $this->nhanVienController->cancelClaim($request, $id);
    }

    /**
     * POST /api/open-shifts/{id}/approve (Legacy Manager Approve Claim)
     */
    public function approve(Request $request, $id = null)
    {
        return $this->quanLyController->approve($request, $id);
    }

    /**
     * POST /api/open-shifts/{id}/reject (Legacy Manager Reject Claim)
     */
    public function reject(Request $request, $id = null)
    {
        return $this->quanLyController->reject($request, $id);
    }
}
