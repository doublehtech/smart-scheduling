<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\NhanVienController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CaMauController;
use App\Http\Controllers\AvailabilityController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\XepLichController;
use App\Http\Controllers\CaTrongController;
use App\Http\Controllers\LichNhanVienController;
use App\Http\Controllers\NhanVien\CaTrongController as NhanVienCaTrongController;
use App\Http\Controllers\QuanLy\CaTrongController as QuanLyCaTrongController;
use App\Http\Controllers\NhanVien\DoiCaController as NhanVienDoiCaController;
use App\Http\Controllers\QuanLy\DoiCaController as QuanLyDoiCaController;
use App\Http\Controllers\NhanVien\XinNghiController as NhanVienXinNghiController;
use App\Http\Controllers\QuanLy\XinNghiController as QuanLyXinNghiController;
use App\Http\Controllers\NhanVien\HoSoController as NhanVienHoSoController;
use App\Http\Controllers\ThongBaoController;
use App\Http\Controllers\GioLamController;
use App\Http\Controllers\QuanLy\BangLuongController as QuanLyBangLuongController;
use App\Http\Controllers\QuanLy\ChatbotController as QuanLyChatbotController;
use App\Http\Controllers\QuanLy\BaoCaoController;
use App\Http\Controllers\QuanLy\DashboardController as QuanLyDashboardController;
use App\Http\Controllers\NhanVien\ChamCongController as NhanVienChamCongController;
use App\Http\Controllers\QuanLy\ChamCongController as QuanLyChamCongController;
use App\Http\Controllers\GiaiTrinhChamCongController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// ==========================================
// 1. CÁC ROUTE CÔNG KHAI (Không cần Token)
// ==========================================
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:20,1');
Route::post('/admin/login', [AuthController::class, 'login'])->middleware('throttle:20,1');
Route::get('/avatars/{file}', [NhanVienHoSoController::class, 'showAvatar']);
Route::post('/auth/confirm-email-change', [NhanVienHoSoController::class, 'confirmEmailChange'])->middleware('throttle:10,1');
Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
Route::post('/auth/verify-reset-code', [AuthController::class, 'verifyResetCode'])->middleware('throttle:10,1');
Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1');

// ==========================================
// 2. CÁC ROUTE YÊU CẦU XÁC THỰC (Sanctum Token)
// ==========================================
Route::middleware('auth:sanctum')->group(function () {
    // Thông tin người dùng hiện tại
    Route::get('/user', [AuthController::class, 'me']);
    Route::get('/auth/me', [AuthController::class, 'me']);

    // Đổi mật khẩu cho tài khoản đăng nhập (US02)
    Route::post('/auth/change-password', [AuthController::class, 'changePassword']);
    Route::post('/change-password', [AuthController::class, 'changePassword']);

    // Đăng xuất thu hồi token
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    // =========================================================================
    // CÁC ROUTE NGHIỆP VỤ (Yêu cầu tài khoản đã hoàn thành đổi mật khẩu lần đầu)
    // =========================================================================
    Route::middleware('must_change_password')->group(function () {
        // ==========================================
        // 3. ĐĂNG KÝ KHẢ NĂNG LÀM VIỆC & LỊCH CỦA NHÂN VIÊN (Staff)
        // ==========================================
        Route::get('/availability/my', [AvailabilityController::class, 'getMyAvailability']);
        Route::post('/availability/my', [AvailabilityController::class, 'saveMyAvailability']);

        // --- CHẤM CÔNG GPS CỦA NHÂN VIÊN (Staff) ---
        Route::get('/attendance/today', [NhanVienChamCongController::class, 'today']);
        Route::post('/attendance/check-in', [NhanVienChamCongController::class, 'checkIn']);
        Route::post('/attendance/check-out', [NhanVienChamCongController::class, 'checkOut']);
        Route::get('/attendance/my', [NhanVienChamCongController::class, 'myHistory']);
        Route::get('/attendance/explanations', [GiaiTrinhChamCongController::class, 'mine']);
        Route::post('/attendance/explanations', [GiaiTrinhChamCongController::class, 'store']);
        Route::post('/attendance/explanations/{id}/cancel', [GiaiTrinhChamCongController::class, 'cancel']);

        // --- LỊCH CỦA TÔI (LichNhanVienController - US13) ---
        Route::prefix('staff/schedule')->group(function () {
            Route::get('/my', [LichNhanVienController::class, 'getLichCuaToi']);
            Route::get('/weekly', [LichNhanVienController::class, 'getLichCuaToi']);
        });
        Route::get('/schedule/my', [LichNhanVienController::class, 'getLichCuaToi']);
        Route::get('/schedule/my-schedule', [LichNhanVienController::class, 'getLichCuaToi']);
        Route::get('/xep-lich/ca-nhan', [LichNhanVienController::class, 'getLichCuaToi']);

        // ==========================================
        // 3.B. CA TRỰC MỞ CHO NHÂN VIÊN (Staff - US18, US19)
        // ==========================================
        Route::prefix('staff/open-shifts')->group(function () {
            Route::get('/', [NhanVienCaTrongController::class, 'index']);
            Route::get('/my-claims', [NhanVienCaTrongController::class, 'myClaims']);
            Route::get('/{id}', [NhanVienCaTrongController::class, 'show']);
            Route::post('/{id?}/claim', [NhanVienCaTrongController::class, 'claim']);
            Route::post('/claim', [NhanVienCaTrongController::class, 'claim']);
            Route::post('/{id?}/cancel-claim', [NhanVienCaTrongController::class, 'cancelClaim']);
            Route::post('/cancel-claim', [NhanVienCaTrongController::class, 'cancelClaim']);
        });

        // Alias tương thích cũ cho Frontend Staff (qua Legacy Proxy Controller)
        Route::get('/employees/open-shifts', [CaTrongController::class, 'getForEmployee']);
        Route::get('/employees/open-shifts/my-claims', [CaTrongController::class, 'myClaims']);
        Route::post('/employees/open-shifts/{id?}/claim', [CaTrongController::class, 'claim']);
        Route::post('/employees/open-shifts/claim', [CaTrongController::class, 'claim']);
        Route::post('/open-shifts/{id?}/claim', [CaTrongController::class, 'claim']);
        Route::post('/open-shifts/claim', [CaTrongController::class, 'claim']);

        // ==========================================
        // 3.C. ĐỔI CA LÀM VIỆC (Staff - US15, US16, US17)
        // ==========================================
        Route::prefix('staff/shift-exchange')->group(function () {
            Route::get('/', [NhanVienDoiCaController::class, 'index']);
            Route::get('/my-shifts', [NhanVienDoiCaController::class, 'getMyShifts']);
            Route::get('/candidates', [NhanVienDoiCaController::class, 'getCandidates']);
            Route::post('/', [NhanVienDoiCaController::class, 'store']);
            Route::post('/{id}/respond', [NhanVienDoiCaController::class, 'respond']);
            Route::post('/{id}/cancel', [NhanVienDoiCaController::class, 'cancel']);
        });
        Route::get('/shift-exchange', [NhanVienDoiCaController::class, 'index']);
        Route::get('/shift-exchange/my-shifts', [NhanVienDoiCaController::class, 'getMyShifts']);
        Route::get('/shift-exchange/candidates', [NhanVienDoiCaController::class, 'getCandidates']);
        Route::post('/shift-exchange', [NhanVienDoiCaController::class, 'store']);
        Route::post('/shift-exchange/{id?}/respond', [NhanVienDoiCaController::class, 'respond']);
        Route::post('/shift-exchange/{id?}/cancel', [NhanVienDoiCaController::class, 'cancel']);
        Route::post('/shift-exchange/respond', [NhanVienDoiCaController::class, 'respond']);
        Route::post('/shift-exchange/cancel', [NhanVienDoiCaController::class, 'cancel']);

        // ==========================================
        // 3.D. XIN NGHỈ PHÉP (Staff - US20, US21, US23)
        // ==========================================
        Route::prefix('staff/leave-requests')->group(function () {
            Route::get('/', [NhanVienXinNghiController::class, 'index']);
            Route::get('/my-shifts', [NhanVienXinNghiController::class, 'getMyShifts']);
            Route::post('/', [NhanVienXinNghiController::class, 'store']);
            Route::get('/replacement-requests', [NhanVienXinNghiController::class, 'getReplacementRequests']);
            Route::post('/{id}/confirm-replacement', [NhanVienXinNghiController::class, 'confirmReplacement']);
            Route::post('/{id}/reject-replacement', [NhanVienXinNghiController::class, 'rejectReplacement']);
            Route::get('/{id}', [NhanVienXinNghiController::class, 'show']);
            Route::post('/{id}/cancel', [NhanVienXinNghiController::class, 'cancel']);
        });
        Route::get('/leave-requests', [NhanVienXinNghiController::class, 'index']);
        Route::get('/leave-requests/my-shifts', [NhanVienXinNghiController::class, 'getMyShifts']);
        Route::get('/leave-requests/replacement-requests', [NhanVienXinNghiController::class, 'getReplacementRequests']);
        Route::post('/leave-requests', [NhanVienXinNghiController::class, 'store']);
        Route::post('/leave-requests/{id}/confirm-replacement', [NhanVienXinNghiController::class, 'confirmReplacement']);
        Route::post('/leave-requests/{id}/reject-replacement', [NhanVienXinNghiController::class, 'rejectReplacement']);
        Route::get('/leave-requests/{id}', [NhanVienXinNghiController::class, 'show']);
        Route::post('/leave-requests/{id}/cancel', [NhanVienXinNghiController::class, 'cancel']);
        Route::post('/leave-requests/cancel', [NhanVienXinNghiController::class, 'cancel']);

        // ==========================================
        // THONG BAO (moi vai tro: MANAGER + STAFF)
        // ==========================================
        Route::get('/notifications', [ThongBaoController::class, 'index']);
        Route::get('/notifications/preferences', [ThongBaoController::class, 'preferences']);
        Route::put('/notifications/preferences', [ThongBaoController::class, 'setPreference']);
        Route::post('/notifications/read-all', [ThongBaoController::class, 'markAllRead']);
        Route::post('/notifications/{id}/read', [ThongBaoController::class, 'markRead']);

        // ==========================================
        // 3.E. THÔNG TIN HỒ SƠ CÁ NHÂN (Staff Profile - US07, US02)
        // ==========================================
        Route::middleware('role:STAFF,MANAGER')->group(function () {
            Route::prefix('staff')->group(function () {
                Route::get('/profile', [NhanVienHoSoController::class, 'getProfile']);
                Route::put('/profile', [NhanVienHoSoController::class, 'updateProfile']);
                Route::match(['put', 'post'], '/change-password', [NhanVienHoSoController::class, 'changePassword']);
                Route::post('/profile/avatar', [NhanVienHoSoController::class, 'uploadAvatar']);
                Route::delete('/profile/avatar', [NhanVienHoSoController::class, 'removeAvatar']);
                Route::put('/email', [NhanVienHoSoController::class, 'updateEmail']);
            });

            Route::get('/profile', [NhanVienHoSoController::class, 'getProfile']);
            Route::put('/profile', [NhanVienHoSoController::class, 'updateProfile']);
        });

        // ==========================================
        // 4. CÁC ROUTE NGHIỆP VỤ CHO MANAGER 
        // ==========================================
        Route::middleware('role:MANAGER')->group(function () {
            // --- A. QUẢN LÝ NHÂN VIÊN ---
            // Chuẩn Action-based
            Route::prefix('admin')->group(function () {
                Route::get('/nhan-vien/next-code', [NhanVienController::class, 'getNextEmployeeCode']);
                Route::get('/nhan-vien/data', [NhanVienController::class, 'getDataNhanVien']);
                Route::post('/nhan-vien/search', [NhanVienController::class, 'searchNhanVien']);
                Route::post('/nhan-vien/create', [NhanVienController::class, 'storeNhanVien']);
                Route::post('/nhan-vien/delete', [NhanVienController::class, 'destroyNhanVien']);
                Route::post('/nhan-vien/update', [NhanVienController::class, 'updateNhanVien']);
                Route::post('/nhan-vien/change-status', [NhanVienController::class, 'changeStatusNhanVien']);
                Route::post('/nhan-vien/grant-account', [NhanVienController::class, 'grantAccountNhanVien']);
                Route::post('/nhan-vien/reset-password', [NhanVienController::class, 'resetPasswordNhanVien']);
                Route::get('/nhan-vien/future-shifts/{id}', [NhanVienController::class, 'getFutureShifts']);
                Route::get('/role-tag/data', [NhanVienController::class, 'getDataRoleTag']);

                // Quản lý Ca mẫu (Chuẩn Action-based)
                Route::get('/ca-mau/data', [CaMauController::class, 'index']);
                Route::post('/ca-mau/search', [CaMauController::class, 'index']);
                Route::post('/ca-mau/create', [CaMauController::class, 'store']);
                Route::get('/ca-mau/detail/{id}', [CaMauController::class, 'show']);
                Route::post('/ca-mau/update', [CaMauController::class, 'update']);
                Route::post('/ca-mau/change-status', [CaMauController::class, 'changeStatus']);
                Route::post('/ca-mau/delete', [CaMauController::class, 'destroy']);
            });

            // Chuẩn RESTful cho Nhân viên
            Route::get('/employees/next-code', [NhanVienController::class, 'getNextEmployeeCode']);
            Route::get('/employees', [NhanVienController::class, 'getDataNhanVien']);
            Route::post('/employees', [NhanVienController::class, 'storeNhanVien']);
            Route::put('/employees/{id}', [NhanVienController::class, 'updateNhanVien']);
            Route::patch('/employees/{id}/lock', [NhanVienController::class, 'changeStatusNhanVien']);
            Route::post('/employees/{id}/grant-account', [NhanVienController::class, 'grantAccountNhanVien']);
            Route::post('/employees/{id}/reset-password', [NhanVienController::class, 'resetPasswordNhanVien']);
            Route::delete('/employees/{id}', [NhanVienController::class, 'destroyNhanVien']);

        // --- B. QUẢN LÝ DANH MỤC CA (Chuẩn RESTful) ---
        Route::get('/shifts', [CaMauController::class, 'index']);
        Route::post('/shifts', [CaMauController::class, 'store']);
        Route::get('/shifts/{id}', [CaMauController::class, 'show']);
        Route::put('/shifts/{id}', [CaMauController::class, 'update']);
        Route::patch('/shifts/{id}', [CaMauController::class, 'update']);
        Route::patch('/shifts/{id}/status', [CaMauController::class, 'changeStatus']);
        Route::delete('/shifts/{id}', [CaMauController::class, 'destroy']);

        // Alias tương đương cho /ca-mau
        Route::get('/ca-mau', [CaMauController::class, 'index']);
        Route::post('/ca-mau', [CaMauController::class, 'store']);
        Route::get('/ca-mau/{id}', [CaMauController::class, 'show']);
        Route::put('/ca-mau/{id}', [CaMauController::class, 'update']);
        Route::delete('/ca-mau/{id}', [CaMauController::class, 'destroy']);

        // --- C. HỖ TRỢ TƯƠNG THÍCH MÀN HÌNH "CA & RÀNG BUỘC" (/shift-config) ---
        Route::get('/shift-config', [CaMauController::class, 'getShiftConfig']);
        Route::put('/shift-config', [CaMauController::class, 'saveShiftConfig']);
        Route::post('/shift-config', [CaMauController::class, 'saveShiftConfig']);

        // --- D. QUẢN LÝ DANH MỤC VAI TRÒ (Role_Tag) ---
        Route::get('/role-tags', [CaMauController::class, 'getRoleTags']);
        Route::post('/role-tags', [CaMauController::class, 'storeRoleTag']);
        Route::put('/role-tags/{id?}', [CaMauController::class, 'updateRoleTag']);
        Route::patch('/role-tags/{id}/status', [CaMauController::class, 'toggleRoleTag']);
        Route::delete('/role-tags/{id?}', [CaMauController::class, 'destroyRoleTag']);

        // --- E. TỔNG HỢP KHẢ NĂNG LÀM VIỆC (Manager) ---
        Route::get('/availability/weekly', [AvailabilityController::class, 'getWeeklyStaffAvailability']);

        // --- E2. TONG HOP GIO LAM (Manager) ---
        Route::get('/work-hours/options', [GioLamController::class, 'options']);
        Route::get('/work-hours', [GioLamController::class, 'index']);
        Route::get('/work-hours/{id}', [GioLamController::class, 'show']);

        // --- F. CẤU HÌNH ĐẦU VÀO TẠO LỊCH & NHU CẦU NHÂN SỰ ---
        Route::get('/schedule/input-config', [ScheduleController::class, 'getInputConfig']);
        Route::get('/schedule/demand', [ScheduleController::class, 'getDemand']);
        Route::post('/schedule/demand', [ScheduleController::class, 'saveDemand']);
        Route::put('/schedule/demand', [ScheduleController::class, 'saveDemand']);

        // --- G. TỰ ĐỘNG XẾP LỊCH BẰNG GOOGLE OR-TOOLS (PYTHON SCHEDULING SERVICE) ---
        Route::post('/schedule/auto-generate', [XepLichController::class, 'taoLichTuDong']);
        Route::post('/xep-lich/tao-tu-dong', [XepLichController::class, 'taoLichTuDong']);
        Route::get('/schedule/weekly', [XepLichController::class, 'layLichTheoTuan']);
        Route::get('/xep-lich/theo-tuan', [XepLichController::class, 'layLichTheoTuan']);
        Route::post('/schedule/assignments', [XepLichController::class, 'themPhanCong']);
        Route::delete('/schedule/assignments/{id}', [XepLichController::class, 'xoaPhanCong']);
        Route::post('/schedule/confirm', [XepLichController::class, 'xacNhanLich']);
        // Giải thích kết quả xếp lịch OR-Tools (vì sao đủ/thiếu, vì sao chọn A mà không chọn B)
        Route::get('/schedule/explanations', [XepLichController::class, 'giaiThichLich']);
        Route::post('/schedule/explanations/compare', [XepLichController::class, 'soSanhNhanVien']);
        Route::post('/xep-lich/xac-nhan', [XepLichController::class, 'xacNhanLich']);

        // --- H. QUẢN LÝ CA TRỰC MỞ (Manager - US18, US19) ---
        Route::prefix('manager/open-shifts')->group(function () {
            Route::get('/', [QuanLyCaTrongController::class, 'index']);
            Route::get('/sources', [QuanLyCaTrongController::class, 'getSources']);
            Route::get('/{id}', [QuanLyCaTrongController::class, 'show']);
            Route::post('/', [QuanLyCaTrongController::class, 'store']);
            Route::put('/{id?}', [QuanLyCaTrongController::class, 'update']);
            Route::delete('/{id?}', [QuanLyCaTrongController::class, 'cancel']);
            Route::post('/{id?}/cancel', [QuanLyCaTrongController::class, 'cancel']);
            Route::post('/cancel', [QuanLyCaTrongController::class, 'cancel']);
            Route::post('/{id?}/approve', [QuanLyCaTrongController::class, 'approve']);
            Route::post('/approve', [QuanLyCaTrongController::class, 'approve']);
            Route::post('/{id?}/reject', [QuanLyCaTrongController::class, 'reject']);
            Route::post('/reject', [QuanLyCaTrongController::class, 'reject']);
        });

        // Alias tương thích cũ cho Manager (qua Legacy Proxy Controller)
        Route::get('/open-shifts', [CaTrongController::class, 'index']);
        Route::get('/open-shifts/sources', [CaTrongController::class, 'getSources']);
        Route::post('/open-shifts', [CaTrongController::class, 'store']);
        Route::put('/open-shifts/{id?}', [CaTrongController::class, 'update']);
        Route::delete('/open-shifts/{id?}', [CaTrongController::class, 'cancel']);
        Route::post('/open-shifts/{id?}/cancel', [CaTrongController::class, 'cancel']);
        Route::post('/open-shifts/cancel', [CaTrongController::class, 'cancel']);
        Route::post('/open-shifts/{id?}/approve', [CaTrongController::class, 'approve']);
        Route::post('/open-shifts/approve', [CaTrongController::class, 'approve']);
        Route::post('/open-shifts/{id?}/reject', [CaTrongController::class, 'reject']);
        Route::post('/open-shifts/reject', [CaTrongController::class, 'reject']);
        Route::get('/admin/open-shifts', [CaTrongController::class, 'index']);
        Route::get('/admin/open-shifts/sources', [CaTrongController::class, 'getSources']);
        Route::post('/admin/open-shifts', [CaTrongController::class, 'store']);
        Route::put('/admin/open-shifts/{id?}', [CaTrongController::class, 'update']);
        Route::post('/admin/open-shifts/{id?}/cancel', [CaTrongController::class, 'cancel']);
        Route::post('/admin/open-shifts/{id?}/approve', [CaTrongController::class, 'approve']);
        Route::post('/admin/open-shifts/{id?}/reject', [CaTrongController::class, 'reject']);

        // --- I. QUẢN LÝ ĐỔI CA (Manager - US15, US16, US17) ---
        Route::prefix('manager/shift-exchange')->group(function () {
            Route::get('/', [QuanLyDoiCaController::class, 'index']);
            Route::get('/{id}', [QuanLyDoiCaController::class, 'show']);
            Route::post('/{id}/approve', [QuanLyDoiCaController::class, 'approve']);
            Route::post('/approve', [QuanLyDoiCaController::class, 'approve']);
            Route::post('/{id}/reject', [QuanLyDoiCaController::class, 'reject']);
            Route::post('/reject', [QuanLyDoiCaController::class, 'reject']);
        });
        Route::get('/admin/shift-exchange', [QuanLyDoiCaController::class, 'index']);
        Route::get('/admin/shift-exchange/{id}', [QuanLyDoiCaController::class, 'show']);
        Route::post('/admin/shift-exchange/{id?}/approve', [QuanLyDoiCaController::class, 'approve']);
        Route::post('/admin/shift-exchange/approve', [QuanLyDoiCaController::class, 'approve']);
        Route::post('/admin/shift-exchange/{id?}/reject', [QuanLyDoiCaController::class, 'reject']);
        Route::post('/admin/shift-exchange/reject', [QuanLyDoiCaController::class, 'reject']);

        // --- J. QUẢN LÝ ĐƠN XIN NGHỈ (Manager - US20, US21, US22) ---
        Route::prefix('manager/leave-requests')->group(function () {
            Route::get('/', [QuanLyXinNghiController::class, 'index']);
            Route::get('/employee-shifts', [QuanLyXinNghiController::class, 'employeeShifts']);
            Route::post('/', [QuanLyXinNghiController::class, 'store']);
            Route::get('/{id}', [QuanLyXinNghiController::class, 'show']);
            Route::post('/{id}/approve', [QuanLyXinNghiController::class, 'approve']);
            Route::post('/approve', [QuanLyXinNghiController::class, 'approve']);
            Route::post('/{id}/reject', [QuanLyXinNghiController::class, 'reject']);
            Route::post('/reject', [QuanLyXinNghiController::class, 'reject']);
            Route::get('/{id}/replacement-suggestions', [QuanLyXinNghiController::class, 'getReplacementSuggestions']);
            Route::post('/{id}/assign-replacement', [QuanLyXinNghiController::class, 'assignReplacement']);
            Route::post('/{id}/cancel-replacement', [QuanLyXinNghiController::class, 'cancelReplacement']);
            Route::post('/{id}/open-shift', [QuanLyXinNghiController::class, 'createOpenShift']);
        });
        Route::get('/admin/leave-requests', [QuanLyXinNghiController::class, 'index']);
        Route::get('/admin/leave-requests/{id}', [QuanLyXinNghiController::class, 'show']);
        Route::post('/admin/leave-requests/{id?}/approve', [QuanLyXinNghiController::class, 'approve']);
        Route::post('/admin/leave-requests/{id?}/reject', [QuanLyXinNghiController::class, 'reject']);
        Route::get('/admin/leave-requests/{id}/replacement-suggestions', [QuanLyXinNghiController::class, 'getReplacementSuggestions']);
        Route::post('/admin/leave-requests/{id?}/assign-replacement', [QuanLyXinNghiController::class, 'assignReplacement']);
        Route::post('/admin/leave-requests/{id?}/cancel-replacement', [QuanLyXinNghiController::class, 'cancelReplacement']);
        Route::post('/admin/leave-requests/{id?}/open-shift', [QuanLyXinNghiController::class, 'createOpenShift']);

        // --- K. QUẢN LÝ BẢNG LƯƠNG & CHỐT KỲ LƯƠNG (Manager - US27) ---
        Route::prefix('manager/payroll')->group(function () {
            Route::get('/', [QuanLyBangLuongController::class, 'index']);
            Route::get('/summary', [QuanLyBangLuongController::class, 'summary']);
            Route::get('/{id}/payslip', [QuanLyBangLuongController::class, 'payslip']);
            Route::post('/lock', [QuanLyBangLuongController::class, 'lock']);
            Route::post('/unlock', [QuanLyBangLuongController::class, 'unlock']);
        });
        Route::get('/payroll', [QuanLyBangLuongController::class, 'index']);
        Route::get('/payroll/summary', [QuanLyBangLuongController::class, 'summary']);
        Route::get('/payroll/{id}/payslip', [QuanLyBangLuongController::class, 'payslip']);
        Route::post('/payroll/lock', [QuanLyBangLuongController::class, 'lock']);
        Route::post('/payroll/unlock', [QuanLyBangLuongController::class, 'unlock']);

        // --- L. TRỢ LÝ AI CHATBOT CHO MANAGER (US31) ---
        Route::prefix('manager/assistant')->group(function () {
            Route::post('/chat', [QuanLyChatbotController::class, 'chat']);
        });
        Route::post('/assistant/chat', [QuanLyChatbotController::class, 'chat']);

        // --- M. BÁO CÁO & XUẤT EXCEL CHUYÊN NGHIỆP (US29) ---
        Route::prefix('manager/reports')->group(function () {
            Route::get('/options', [BaoCaoController::class, 'options']);
            Route::get('/overview', [BaoCaoController::class, 'overview']);
            Route::get('/data', [BaoCaoController::class, 'data']);
            Route::get('/export-excel', [BaoCaoController::class, 'exportExcel']);
        });
        Route::get('/reports/options', [BaoCaoController::class, 'options']);
        Route::get('/reports/overview', [BaoCaoController::class, 'overview']);
        Route::get('/reports/data', [BaoCaoController::class, 'data']);
        Route::get('/reports/export-excel', [BaoCaoController::class, 'exportExcel']);

        // --- N. DASHBOARD TỔNG QUAN MANAGER (US28) ---
        Route::prefix('manager/dashboard')->group(function () {
            Route::get('/options', [QuanLyDashboardController::class, 'options']);
            Route::get('/overview', [QuanLyDashboardController::class, 'overview']);
            Route::get('/weekly-schedule', [QuanLyDashboardController::class, 'weeklySchedule']);
            Route::get('/understaffed-shifts', [QuanLyDashboardController::class, 'understaffedShifts']);
        });
        Route::get('/dashboard/options', [QuanLyDashboardController::class, 'options']);
        Route::get('/dashboard/overview', [QuanLyDashboardController::class, 'overview']);
        Route::get('/dashboard/weekly-schedule', [QuanLyDashboardController::class, 'weeklySchedule']);
        Route::get('/dashboard/understaffed-shifts', [QuanLyDashboardController::class, 'understaffedShifts']);

        // --- O. ĐỐI SOÁT & ĐIỀU CHỈNH CHẤM CÔNG (Manager) ---
        Route::get('/manager/attendance/explanations', [GiaiTrinhChamCongController::class, 'index']);
        Route::post('/manager/attendance/explanations/{id}/approve', [GiaiTrinhChamCongController::class, 'approve']);
        Route::post('/manager/attendance/explanations/{id}/reject', [GiaiTrinhChamCongController::class, 'reject']);
        Route::get('/manager/attendance', [QuanLyChamCongController::class, 'index']);
        Route::put('/manager/attendance/{phan_cong_ca_id}', [QuanLyChamCongController::class, 'adjust']);
        Route::get('/manager/attendance/{phan_cong_ca_id}/history', [QuanLyChamCongController::class, 'history']);
        Route::get('/manager/attendance/{phan_cong_ca_id}/photo', [QuanLyChamCongController::class, 'photo']);
        Route::post('/manager/attendance/{phan_cong_ca_id}/fraud', [QuanLyChamCongController::class, 'markFraud']);
        Route::post('/manager/attendance/{phan_cong_ca_id}/fraud/cancel', [QuanLyChamCongController::class, 'cancelFraud']);
    });
    });
});
