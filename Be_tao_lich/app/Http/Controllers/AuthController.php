<?php

namespace App\Http\Controllers;

use App\Models\TaiKhoan;
use App\Models\NhanVien;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use App\Services\MatKhauTamService;

class AuthController extends Controller
{
    /**
     * Đăng nhập hệ thống (dùng chung cho Manager và Staff)
     * Hỗ trợ 2 hình thức:
     * 1. Đăng nhập bằng Email (nhận diện qua email hoặc field login chứa @)
     * 2. Đăng nhập bằng Mã nhân viên (VD: NV001, NV018, nv018, NV1000...)
     */
    public function login(Request $request)
    {
        $loginInput = trim($request->input('login') ?? $request->input('email') ?? '');
        $password   = $request->input('password');

        if (empty($loginInput)) {
            return response()->json([
                'status'  => false,
                'message' => 'Vui lòng nhập email hoặc mã nhân viên.',
                'errors'  => [
                    'login' => ['Vui lòng nhập email hoặc mã nhân viên.'],
                ],
            ], 422);
        }

        if (empty($password)) {
            return response()->json([
                'status'  => false,
                'message' => 'Vui lòng nhập mật khẩu.',
                'errors'  => [
                    'password' => ['Vui lòng nhập mật khẩu.'],
                ],
            ], 422);
        }

        // Giới hạn thử: tối đa 5 lần sai / 15 phút cho mỗi (tài khoản + IP)
        $limiterKey = 'login:' . mb_strtolower($loginInput) . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($limiterKey, 5)) {
            $wait = RateLimiter::availableIn($limiterKey);
            return response()->json([
                'status'  => false,
                'message' => 'Bạn đã nhập sai quá nhiều lần. Vui lòng thử lại sau ' . ceil($wait / 60) . ' phút.',
                'retry_after' => $wait,
            ], 429);
        }

        $taiKhoan = null;

        // 1. Kiểm tra nếu người dùng nhập Mã nhân viên (VD: NV018, nv018, NV001...)
        if (preg_match('/^NV([0-9]{3,})$/i', $loginInput, $matches)) {
            $nhanVienId = (int) $matches[1];
            $nhanVien = NhanVien::find($nhanVienId);

            if (!$nhanVien) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Mã nhân viên không tồn tại trong hệ thống.',
                ], 404);
            }

            if (!$nhanVien->tai_khoan_id) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Nhân viên chưa được liên kết tài khoản đăng nhập.',
                ], 403);
            }

            $taiKhoan = TaiKhoan::with('nhanVien')->find($nhanVien->tai_khoan_id);

            if (!$taiKhoan) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Không tìm thấy tài khoản tương ứng với nhân viên này.',
                ], 404);
            }
        } else {
            // 2. Người dùng nhập Email
            $taiKhoan = TaiKhoan::with('nhanVien')->where('email', $loginInput)->first();

            if (!$taiKhoan) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Email không tồn tại trong hệ thống.',
                ], 404);
            }
        }

        // 3. Kiểm tra mật khẩu bằng Hash::check
        if (!Hash::check($password, $taiKhoan->mat_khau)) {
            RateLimiter::hit($limiterKey, 900);
            return response()->json([
                'status'  => false,
                'message' => 'Mật khẩu không chính xác.',
            ], 401);
        }

        // 4a. Kiểm tra trạng thái nhân viên nếu có hồ sơ liên kết
        if ($taiKhoan->nhanVien && $taiKhoan->nhanVien->trang_thai === 'INACTIVE') {
            return response()->json([
                'status'  => false,
                'message' => 'Nhân viên đã nghỉ việc. Không thể đăng nhập vào hệ thống.',
            ], 403);
        }

        // 4b. Kiểm tra trạng thái tài khoản
        if ($taiKhoan->trang_thai === 'LOCKED') {
            return response()->json([
                'status'  => false,
                'message' => 'Tài khoản của bạn đã bị khóa. Vui lòng liên hệ quản lý.',
            ], 403);
        }

        // 6. Tạo Sanctum Bearer Token
        // Token hết hạn sau 3 giờ (cùng giá trị với sanctum.expiration)
        // Một tài khoản chỉ có một phiên: đăng nhập mới vô hiệu hóa mọi phiên cũ
        RateLimiter::clear($limiterKey);
        foreach ($taiKhoan->tokens()->pluck('token') as $oldHash) {
            // Đánh dấu token bị thay thế để báo "đăng nhập ở nơi khác" cho thiết bị cũ
            Cache::put('session_replaced:' . $oldHash, true, now()->addHours(24));
        }
        $taiKhoan->tokens()->delete();
        $token = $taiKhoan->createToken('token_auth', ['*'], now()->addMinutes((int) config('sanctum.expiration', 180)))->plainTextToken;
        $role = strtoupper($taiKhoan->vai_tro) === 'MANAGER' ? 'manager' : 'staff';
        if ($taiKhoan->nhanVien) {
            $taiKhoan->nhanVien->loadMissing('roleTag');
        }
        $nhanVien = $taiKhoan->nhanVien;

        $employeeCode = $nhanVien ? 'NV' . str_pad($nhanVien->nhan_vien_id, 3, '0', STR_PAD_LEFT) : null;
        $displayName = $nhanVien ? $nhanVien->ho_ten : ($role === 'manager' ? 'Quản lý' : 'Nhân viên');
        $roleTagName = ($nhanVien && $nhanVien->roleTag) ? $nhanVien->roleTag->ten_role : ($role === 'manager' ? 'Quản lý' : 'Nhân viên');
        $contractTypeDisplay = $nhanVien ? match(strtoupper(trim($nhanVien->loai_hop_dong ?? ''))) {
            'PART_TIME', 'BAN_THOI_GIAN', 'BÁN THỜI GIAN' => 'Bán thời gian',
            'FULL_TIME', 'TOAN_THOI_GIAN', 'TOÀN THỜI GIAN' => 'Toàn thời gian',
            default => $nhanVien->loai_hop_dong ?: 'Chưa cập nhật',
        } : 'Chưa cập nhật';

        $userData = [
            'id'            => $employeeCode ?? ('USR' . $taiKhoan->tai_khoan_id),
            'tai_khoan_id'  => $taiKhoan->tai_khoan_id,
            'nhan_vien_id'  => $nhanVien ? $nhanVien->nhan_vien_id : null,
            'employeeId'    => $employeeCode,
            'employeeCode'  => $employeeCode,
            'name'          => $displayName,
            'ho_ten'        => $displayName,
            'email'         => $taiKhoan->email,
            'role'          => $role,
            'vai_tro'       => $taiKhoan->vai_tro,
            'role_tag'      => $roleTagName,
            'roleTag'       => $roleTagName,
            'role_name'     => $roleTagName,
            'roles'         => [$roleTagName],
            'position'      => $roleTagName,
            'contract_type' => $contractTypeDisplay,
            'contractType'  => $contractTypeDisplay,
            'loai_hop_dong' => $contractTypeDisplay,
            'so_dien_thoai' => $nhanVien?->so_dien_thoai,
            'phone'         => $nhanVien?->so_dien_thoai,
            'dia_chi'       => $nhanVien?->dia_chi,
            'address'       => $nhanVien?->dia_chi,
            'status'        => $taiKhoan->trang_thai,
            'mustChangePassword' => (bool)$taiKhoan->must_change_password,
            'must_change_password' => (bool)$taiKhoan->must_change_password,
        ];

        return response()->json([
            'status'  => true,
            'message' => 'Đăng nhập thành công',
            'token'   => $token,
            'user'    => $userData,
            'data'    => [
                'token' => $token,
                'user'  => $userData,
            ],
        ]);
    }

    /**
     * Lấy thông tin user hiện tại qua token Sanctum
     */
    public function me(Request $request)
    {
        $taiKhoan = $request->user();

        if (!$taiKhoan) {
            return response()->json([
                'status'  => false,
                'message' => 'Chưa đăng nhập hoặc phiên làm việc đã hết hạn.',
            ], 401);
        }

        $taiKhoan->loadMissing('nhanVien');
        if ($taiKhoan->nhanVien) {
            $taiKhoan->nhanVien->loadMissing('roleTag');
        }

        if ($taiKhoan->trang_thai === 'LOCKED') {
            if ($taiKhoan->currentAccessToken()) {
                $taiKhoan->currentAccessToken()->delete();
            }
            return response()->json([
                'status'  => false,
                'message' => 'Tài khoản của bạn đã bị khóa. Vui lòng liên hệ quản lý.',
            ], 403);
        }

        if ($taiKhoan->nhanVien && $taiKhoan->nhanVien->trang_thai === 'INACTIVE') {
            if ($taiKhoan->currentAccessToken()) {
                $taiKhoan->currentAccessToken()->delete();
            }
            return response()->json([
                'status'  => false,
                'message' => 'Nhân viên đã nghỉ việc. Không thể truy cập hệ thống.',
            ], 403);
        }

        $role = strtoupper($taiKhoan->vai_tro) === 'MANAGER' ? 'manager' : 'staff';
        $nhanVien = $taiKhoan->nhanVien;
        $employeeCode = $nhanVien ? 'NV' . str_pad($nhanVien->nhan_vien_id, 3, '0', STR_PAD_LEFT) : null;
        $displayName = $nhanVien ? $nhanVien->ho_ten : ($role === 'manager' ? 'Quản lý' : 'Nhân viên');
        $roleTagName = ($nhanVien && $nhanVien->roleTag) ? $nhanVien->roleTag->ten_role : ($role === 'manager' ? 'Quản lý' : 'Nhân viên');
        $contractTypeDisplay = $nhanVien ? match(strtoupper(trim($nhanVien->loai_hop_dong ?? ''))) {
            'PART_TIME', 'BAN_THOI_GIAN', 'BÁN THỜI GIAN' => 'Bán thời gian',
            'FULL_TIME', 'TOAN_THOI_GIAN', 'TOÀN THỜI GIAN' => 'Toàn thời gian',
            default => $nhanVien->loai_hop_dong ?: 'Chưa cập nhật',
        } : 'Chưa cập nhật';

        $userData = [
            'id'            => $employeeCode ?? ('USR' . $taiKhoan->tai_khoan_id),
            'tai_khoan_id'  => $taiKhoan->tai_khoan_id,
            'nhan_vien_id'  => $nhanVien ? $nhanVien->nhan_vien_id : null,
            'employeeId'    => $employeeCode,
            'employeeCode'  => $employeeCode,
            'name'          => $displayName,
            'ho_ten'        => $displayName,
            'email'         => $taiKhoan->email,
            'role'          => $role,
            'vai_tro'       => $taiKhoan->vai_tro,
            'role_tag'      => $roleTagName,
            'roleTag'       => $roleTagName,
            'role_name'     => $roleTagName,
            'roles'         => [$roleTagName],
            'position'      => $roleTagName,
            'contract_type' => $contractTypeDisplay,
            'contractType'  => $contractTypeDisplay,
            'loai_hop_dong' => $contractTypeDisplay,
            'so_dien_thoai' => $nhanVien?->so_dien_thoai,
            'phone'         => $nhanVien?->so_dien_thoai,
            'dia_chi'       => $nhanVien?->dia_chi,
            'address'       => $nhanVien?->dia_chi,
            'status'        => $taiKhoan->trang_thai,
            'mustChangePassword' => (bool)$taiKhoan->must_change_password,
            'must_change_password' => (bool)$taiKhoan->must_change_password,
        ];

        return response()->json([
            'status' => true,
            'user'   => $userData,
            'data'   => [
                'user' => $userData,
            ],
        ]);
    }

    /**
     * Quên mật khẩu: gửi mã xác nhận 6 số qua email.
     * Luôn trả về cùng một thông điệp để không lộ email nào có tồn tại trong hệ thống.
     */
    public function forgotPassword(Request $request)
    {
        $email = strtolower(trim((string) $request->input('email', '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return response()->json([
                'status'  => false,
                'message' => 'Vui lòng nhập địa chỉ email hợp lệ.',
                'errors'  => ['email' => ['Vui lòng nhập địa chỉ email hợp lệ.']],
            ], 422);
        }

        $generic = [
            'status'  => true,
            'message' => 'Nếu email tồn tại trong hệ thống, mã xác nhận 6 số đã được gửi. Mã có hiệu lực 10 phút.',
        ];

        $taiKhoan = TaiKhoan::whereRaw('LOWER(email) = ?', [$email])->first();
        if (!$taiKhoan || strtoupper((string) $taiKhoan->trang_thai) === 'LOCKED') {
            return response()->json($generic);
        }

        // Tối đa 1 mã / 60 giây cho mỗi tài khoản
        $cool = 'forgot_cool:' . $taiKhoan->tai_khoan_id;
        if (Cache::has($cool)) {
            return response()->json($generic);
        }
        Cache::put($cool, 1, now()->addSeconds(60));

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put('forgot_code:' . $taiKhoan->tai_khoan_id, ['hash' => Hash::make($code), 'tries' => 0], now()->addMinutes(10));

        try {
            \Illuminate\Support\Facades\Mail::to($taiKhoan->email)->queue(new \App\Mail\ThongBaoMail(
                'Mã xác nhận đặt lại mật khẩu',
                "Mã xác nhận của bạn là: {$code}
Mã có hiệu lực trong 10 phút. Nếu bạn không yêu cầu, hãy bỏ qua email này."
            ));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gửi mã đặt lại mật khẩu thất bại: ' . $e->getMessage());
        }

        return response()->json($generic);
    }

    /** Kiểm tra mã 6 số. Trả về [TaiKhoan, cacheKey] nếu đúng, hoặc JsonResponse lỗi. */
    private function kiemTraMaQuenMatKhau(Request $request)
    {
        $email = strtolower(trim((string) $request->input('email', '')));
        $code = trim((string) $request->input('code', ''));
        $bad = fn ($m) => response()->json(['status' => false, 'message' => $m, 'field' => 'code'], 422);

        if (!preg_match('/^\d{6}$/', $code)) return $bad('Vui lòng nhập mã gồm 6 chữ số.');

        $tk = TaiKhoan::whereRaw('LOWER(email) = ?', [$email])->first();
        $key = $tk ? 'forgot_code:' . $tk->tai_khoan_id : null;
        $entry = $key ? Cache::get($key) : null;
        if (!$tk || !$entry) return $bad('Mã không đúng hoặc đã hết hạn. Hãy yêu cầu mã mới.');

        if ($entry['tries'] >= 5) {
            Cache::forget($key);
            return $bad('Bạn đã nhập sai quá nhiều lần. Hãy yêu cầu mã mới.');
        }
        if (!Hash::check($code, $entry['hash'])) {
            $entry['tries']++;
            Cache::put($key, $entry, now()->addMinutes(10));
            return $bad('Mã không đúng. Vui lòng kiểm tra lại.');
        }
        return [$tk, $key];
    }

    /** Bước 2: chỉ kiểm tra mã (không đổi mật khẩu, không hủy mã) */
    public function verifyResetCode(Request $request)
    {
        $r = $this->kiemTraMaQuenMatKhau($request);
        if ($r instanceof \Illuminate\Http\JsonResponse) return $r;
        return response()->json(['status' => true, 'message' => 'Mã xác nhận hợp lệ.']);
    }

    /** Bước 3: kiểm tra lại mã và đặt mật khẩu mới */
    public function resetPassword(Request $request)
    {
        $new = (string) $request->input('new_password', '');
        if (strlen($new) < 8 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) {
            return response()->json(['status' => false, 'message' => 'Mật khẩu mới phải có tối thiểu 8 ký tự, bao gồm cả chữ và số.', 'field' => 'new_password'], 422);
        }
        $r = $this->kiemTraMaQuenMatKhau($request);
        if ($r instanceof \Illuminate\Http\JsonResponse) return $r;
        [$tk, $key] = $r;

        $tk->mat_khau = Hash::make($new);
        $tk->must_change_password = false;
        $tk->save();
        $tk->tokens()->delete();
        Cache::forget($key);

        return response()->json(['status' => true, 'message' => 'Đặt lại mật khẩu thành công. Vui lòng đăng nhập bằng mật khẩu mới.']);
    }

    /**
     * Đổi mật khẩu cho người dùng hiện tại (US02)
     */
    public function changePassword(Request $request)
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'status'  => false,
                'message' => 'Chưa đăng nhập hoặc phiên làm việc đã hết hạn.',
            ], 401);
        }

        $currentPass = $request->input('current_password') ?? $request->input('currentPass') ?? $request->input('currentPassword');
        $newPass = $request->input('new_password') ?? $request->input('newPass') ?? $request->input('newPassword');
        $confirmPass = $request->input('confirm_password') ?? $request->input('confirmPass') ?? $request->input('confirmPassword') ?? $request->input('new_password_confirmation');

        if (empty($currentPass)) {
            return response()->json([
                'status'  => false,
                'message' => 'Vui lòng nhập mật khẩu hiện tại.',
                'field'   => 'currentPassword',
            ], 422);
        }

        if (empty($newPass)) {
            return response()->json([
                'status'  => false,
                'message' => 'Vui lòng nhập mật khẩu mới.',
                'field'   => 'newPassword',
            ], 422);
        }

        if (strlen($newPass) < 8 || !preg_match('/[A-Za-z]/', $newPass) || !preg_match('/\d/', $newPass)) {
            return response()->json([
                'status'  => false,
                'message' => 'Mật khẩu mới phải có tối thiểu 8 ký tự, bao gồm cả chữ và số.',
                'field'   => 'newPassword',
            ], 422);
        }

        if ($newPass === $currentPass) {
            return response()->json([
                'status'  => false,
                'message' => 'Mật khẩu mới phải khác mật khẩu hiện tại.',
                'field'   => 'newPassword',
            ], 422);
        }

        if (!empty($confirmPass) && $newPass !== $confirmPass) {
            return response()->json([
                'status'  => false,
                'message' => 'Mật khẩu xác nhận không khớp.',
                'field'   => 'confirmPassword',
            ], 422);
        }

        if (!Hash::check($currentPass, $user->mat_khau)) {
            return response()->json([
                'status'  => false,
                'message' => 'Mật khẩu hiện tại không đúng.',
                'field'   => 'currentPassword',
            ], 422);
        }

        $user->mat_khau = Hash::make($newPass);
        $user->must_change_password = false;
        $user->save();
        // Vô hiệu hóa các phiên khác, giữ phiên hiện tại
        $currentId = $user->currentAccessToken()?->id ?? null;
        $user->tokens()->when($currentId, fn ($q) => $q->where('id', '!=', $currentId))->delete();

        return response()->json([
            'status'  => true,
            'message' => 'Đổi mật khẩu thành công.',
        ]);
    }

    /**
     * Đăng xuất - Thu hồi token hiện tại
     */
    public function logout(Request $request)
    {
        $user = $request->user();

        if ($user && $user->currentAccessToken()) {
            $user->currentAccessToken()->delete();
        }

        return response()->json([
            'status'  => true,
            'message' => 'Đăng xuất thành công',
        ]);
    }
}
