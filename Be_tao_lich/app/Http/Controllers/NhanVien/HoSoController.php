<?php

namespace App\Http\Controllers\NhanVien;

use App\Http\Controllers\Controller;
use App\Models\NhanVien;
use App\Models\RoleTag;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use App\Models\TaiKhoan;

class HoSoController extends Controller
{
    /**
     * Xác định hồ sơ nhân viên từ tài khoản đang đăng nhập
     */
    private function resolveNhanVien(Request $request): ?NhanVien
    {
        $user = $request->user();
        if (!$user) {
            return null;
        }

        return $user->nhanVien ?? NhanVien::with('roleTag')->where('tai_khoan_id', $user->tai_khoan_id)->first();
    }

    /**
     * Chuyển đổi mã hợp đồng sang tên tiếng Việt hiển thị
     */
    private function formatLoaiHopDong(?string $raw): string
    {
        if (empty($raw)) {
            return 'Chưa cập nhật';
        }

        $upper = strtoupper(trim($raw));
        return match ($upper) {
            'PART_TIME', 'BAN_THOI_GIAN', 'BÁN THỜI GIAN' => 'Bán thời gian',
            'FULL_TIME', 'TOAN_THOI_GIAN', 'TOÀN THỜI GIAN' => 'Toàn thời gian',
            default => $raw,
        };
    }

    /**
     * Chuẩn hóa dữ liệu trả về của hồ sơ nhân viên
     */
    private function formatProfileData(NhanVien $nhanVien, $user): array
    {
        $nhanVien->loadMissing('roleTag');

        $roleTag = $nhanVien->roleTag;
        $roleName = $roleTag ? $roleTag->ten_role : 'Chưa cập nhật';
        $contractType = $this->formatLoaiHopDong($nhanVien->loai_hop_dong);

        return [
            'id'            => $nhanVien->ma_nhan_vien,
            'nhan_vien_id'  => $nhanVien->nhan_vien_id,
            'employee_id'   => $nhanVien->ma_nhan_vien,
            'employeeId'    => $nhanVien->ma_nhan_vien,
            'ma_nhan_vien'  => $nhanVien->ma_nhan_vien,
            'ho_ten'        => $nhanVien->ho_ten,
            'full_name'     => $nhanVien->ho_ten,
            'fullName'      => $nhanVien->ho_ten,
            'email'         => $user->email,
            'so_dien_thoai' => $nhanVien->so_dien_thoai,
            'phone'         => $nhanVien->so_dien_thoai,
            'dia_chi'       => $nhanVien->dia_chi,
            'address'       => $nhanVien->dia_chi,
            'ngay_sinh'     => $nhanVien->ngay_sinh,
            'birthDate'     => $nhanVien->ngay_sinh,
            'loai_hop_dong' => $contractType,
            'contract_type' => $contractType,
            'contractType'  => $contractType,
            'raw_loai_hop_dong' => $nhanVien->loai_hop_dong,
            'role_tag_id'   => $nhanVien->role_tag_id,
            'role_tag'      => $roleName,
            'roleTag'       => $roleName,
            'role_name'     => $roleName,
            'position'      => $roleName,
            'roles'         => [$roleName],
            'hinh_anh'      => $nhanVien->hinh_anh,
            'avatar'        => $nhanVien->hinh_anh,
            'avatar_url'    => $nhanVien->hinh_anh,
            'avatarUrl'     => $nhanVien->hinh_anh,
            'trang_thai'    => $nhanVien->trang_thai,
            'muc_luong_gio' => $nhanVien->muc_luong_gio,
        ];
    }

    /**
     * 1. GET /api/staff/profile
     * Lấy thông tin hồ sơ của nhân viên đang đăng nhập
     */
    public function getProfile(Request $request)
    {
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
                'message' => 'Không tìm thấy hồ sơ nhân viên tương ứng với tài khoản này.',
            ], 404);
        }

        $data = $this->formatProfileData($nhanVien, $user);

        return response()->json([
            'status'  => true,
            'message' => 'Lấy thông tin cá nhân thành công.',
            'data'    => $data,
            'profile' => $data,
            'user'    => $data,
        ]);
    }

    /**
     * 2. PUT /api/staff/profile
     * Cập nhật số điện thoại và địa chỉ của nhân viên đang đăng nhập
     */
    public function updateProfile(Request $request)
    {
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
                'message' => 'Không tìm thấy hồ sơ nhân viên để cập nhật.',
            ], 404);
        }

        // 1. Kiểm tra số điện thoại
        $rawPhone = $request->input('phone') ?? $request->input('so_dien_thoai') ?? '';
        $cleanPhone = preg_replace('/[\s().-]/', '', trim((string) $rawPhone));

        if (empty($cleanPhone)) {
            return response()->json([
                'status'  => false,
                'message' => 'Vui lòng nhập số điện thoại.',
                'field'   => 'phone',
                'errors'  => ['phone' => ['Vui lòng nhập số điện thoại.']],
            ], 422);
        }

        // Định dạng số điện thoại Việt Nam: 10 chữ số, bắt đầu bằng 0 hoặc +84 và các đầu số 3, 5, 7, 8, 9
        if (!preg_match('/^(?:0|\+84)(?:3|5|7|8|9)\d{8}$/', $cleanPhone)) {
            return response()->json([
                'status'  => false,
                'message' => 'Số điện thoại không hợp lệ (gồm 10 số Việt Nam, ví dụ: 0912345678).',
                'field'   => 'phone',
                'errors'  => ['phone' => ['Số điện thoại không đúng định dạng hợp lệ.']],
            ], 422);
        }

        $formattedPhone = str_starts_with($cleanPhone, '+84')
            ? '0' . substr($cleanPhone, 3)
            : $cleanPhone;

        // 2. Kiểm tra địa chỉ
        $address = trim((string) ($request->input('address') ?? $request->input('dia_chi') ?? ''));
        if (mb_strlen($address) > 255) {
            return response()->json([
                'status'  => false,
                'message' => 'Địa chỉ không được vượt quá 255 ký tự.',
                'field'   => 'address',
                'errors'  => ['address' => ['Địa chỉ vượt quá giới hạn độ dài của hệ thống (255 ký tự).']],
            ], 422);
        }

        // 3. Thực hiện lưu bằng Transaction để đảm bảo tính toàn vẹn
        DB::beginTransaction();
        try {
            // Chỉ cập nhật đúng 2 trường: số điện thoại và địa chỉ
            $nhanVien->so_dien_thoai = $formattedPhone;
            $nhanVien->dia_chi = $address !== '' ? $address : null;

            // Nếu có avatar URL dạng chuỗi an toàn
            if ($request->has('avatar_url') || $request->has('avatar')) {
                $avatarVal = $request->input('avatar_url') ?? $request->input('avatar');
                if (is_string($avatarVal) && (str_starts_with($avatarVal, 'http') || str_starts_with($avatarVal, '/'))) {
                    $nhanVien->hinh_anh = $avatarVal;
                }
            }

            $nhanVien->save();
            DB::commit();

            $updatedData = $this->formatProfileData($nhanVien, $user);

            return response()->json([
                'status'  => true,
                'message' => 'Cập nhật thông tin cá nhân thành công.',
                'data'    => $updatedData,
                'profile' => $updatedData,
                'user'    => $updatedData,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi cập nhật thông tin: ' . $e->getMessage(),
            ], 500);
        }
    }

    /** Xóa file avatar cũ do hệ thống lưu (chỉ xóa file thuộc /api/avatars/) */
    private function xoaAvatarCu(?string $url): void
    {
        if ($url && preg_match('#/api/avatars/([A-Za-z0-9._-]+)$#', $url, $m)) {
            Storage::disk('local')->delete('avatars/' . $m[1]);
        }
    }

    /**
     * POST /api/staff/profile/avatar (multipart, field "avatar")
     * Tải ảnh đại diện (JPG/PNG, tối đa 2MB)
     */
    public function uploadAvatar(Request $request)
    {
        $nhanVien = $this->resolveNhanVien($request);
        if (!$nhanVien) {
            return response()->json(['status' => false, 'message' => 'Không tìm thấy hồ sơ nhân viên.'], 404);
        }

        $request->validate([
            'avatar' => 'required|file|mimes:jpg,jpeg,png|mimetypes:image/jpeg,image/png|max:2048',
        ], [
            'avatar.required' => 'Vui lòng chọn ảnh đại diện.',
            'avatar.mimes' => 'Ảnh đại diện phải có định dạng JPG hoặc PNG.',
            'avatar.mimetypes' => 'Ảnh đại diện phải có định dạng JPG hoặc PNG.',
            'avatar.max' => 'Dung lượng ảnh đại diện tối đa là 2 MB.',
        ]);

        $file = $request->file('avatar');
        $name = 'nv' . $nhanVien->nhan_vien_id . '_' . bin2hex(random_bytes(6)) . '.' . ($file->getMimeType() === 'image/png' ? 'png' : 'jpg');
        $file->storeAs('avatars', $name, 'local');

        $this->xoaAvatarCu($nhanVien->hinh_anh);
        $nhanVien->hinh_anh = '/api/avatars/' . $name;
        $nhanVien->save();

        $data = $this->formatProfileData($nhanVien, $request->user());
        return response()->json([
            'status' => true,
            'message' => 'Cập nhật ảnh đại diện thành công.',
            'data' => $data, 'profile' => $data, 'user' => $data,
        ]);
    }

    /** DELETE /api/staff/profile/avatar */
    public function removeAvatar(Request $request)
    {
        $nhanVien = $this->resolveNhanVien($request);
        if (!$nhanVien) {
            return response()->json(['status' => false, 'message' => 'Không tìm thấy hồ sơ nhân viên.'], 404);
        }
        $this->xoaAvatarCu($nhanVien->hinh_anh);
        $nhanVien->hinh_anh = null;
        $nhanVien->save();

        $data = $this->formatProfileData($nhanVien, $request->user());
        return response()->json([
            'status' => true,
            'message' => 'Đã gỡ ảnh đại diện.',
            'data' => $data, 'profile' => $data, 'user' => $data,
        ]);
    }

    /** GET /api/avatars/{file} - phục vụ ảnh đại diện (không cần storage:link) */
    public function showAvatar(string $file)
    {
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $file) || !Storage::disk('local')->exists('avatars/' . $file)) {
            abort(404);
        }
        return response()->file(Storage::disk('local')->path('avatars/' . $file), [
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * PUT /api/staff/email
     * Đổi email đăng nhập (yêu cầu nhập lại mật khẩu hiện tại)
     */
    public function updateEmail(Request $request)
    {
        $user = $request->user();
        $email = strtolower(trim((string) $request->input('email', '')));
        $password = (string) $request->input('current_password', $request->input('password', ''));

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
            return response()->json(['status' => false, 'message' => 'Email không hợp lệ.', 'field' => 'email', 'errors' => ['email' => ['Email không hợp lệ.']]], 422);
        }
        if ($password === '') {
            return response()->json(['status' => false, 'message' => 'Vui lòng nhập mật khẩu hiện tại để xác nhận đổi email.', 'field' => 'password', 'errors' => ['password' => ['Vui lòng nhập mật khẩu hiện tại.']]], 422);
        }
        if (!Hash::check($password, $user->mat_khau)) {
            return response()->json(['status' => false, 'message' => 'Mật khẩu hiện tại không đúng.', 'field' => 'password', 'errors' => ['password' => ['Mật khẩu hiện tại không đúng.']]], 422);
        }
        if (strtolower((string) $user->email) === $email) {
            return response()->json(['status' => false, 'message' => 'Email mới trùng với email hiện tại.', 'field' => 'email', 'errors' => ['email' => ['Email mới trùng với email hiện tại.']]], 422);
        }
        if (TaiKhoan::whereRaw('LOWER(email) = ?', [$email])->where('tai_khoan_id', '!=', $user->tai_khoan_id)->exists()) {
            return response()->json(['status' => false, 'message' => 'Email này đã được sử dụng bởi tài khoản khác.', 'field' => 'email', 'errors' => ['email' => ['Email đã được sử dụng.']]], 422);
        }

        // Không đổi ngay: gửi liên kết xác nhận tới EMAIL HIỆN TẠI, bấm vào mới áp dụng email mới
        $token = bin2hex(random_bytes(24));
        $hash = hash('sha256', $token);
        $pendingKey = 'email_change_pending:' . $user->tai_khoan_id;
        if ($old = Cache::get($pendingKey)) {
            Cache::forget('email_change:' . $old); // vô hiệu liên kết cũ
        }
        Cache::put('email_change:' . $hash, ['tai_khoan_id' => $user->tai_khoan_id, 'new_email' => $email], now()->addMinutes(30));
        Cache::put($pendingKey, $hash, now()->addMinutes(30));

        try {
            Mail::to($user->email)->queue(new \App\Mail\ThongBaoMail(
                'Xác nhận đổi email đăng nhập',
                "Hệ thống nhận được yêu cầu đổi email đăng nhập của bạn sang: {$email}\nBấm nút bên dưới để xác nhận. Liên kết có hiệu lực 30 phút. Nếu không phải bạn yêu cầu, hãy bỏ qua email này và đổi mật khẩu ngay.",
                '/confirm-email?token=' . $token
            ));
        } catch (\Throwable $e) {
            Cache::forget('email_change:' . $hash);
            Cache::forget($pendingKey);
            \Illuminate\Support\Facades\Log::warning('Gửi mail xác nhận đổi email thất bại: ' . $e->getMessage());
            return response()->json(['status' => false, 'message' => 'Không thể xếp email xác nhận vào hàng đợi. Vui lòng thử lại sau.'], 500);
        }

        return response()->json([
            'status' => true,
            'pending' => true,
            'message' => 'Đã gửi liên kết xác nhận tới email hiện tại của bạn. Hãy mở email và bấm xác nhận trong 30 phút để hoàn tất đổi email.',
        ]);
    }

    /**
     * POST /api/auth/confirm-email-change {token}  (công khai - bấm từ liên kết trong email)
     */
    public function confirmEmailChange(Request $request)
    {
        $token = (string) $request->input('token', '');
        if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
            return response()->json(['status' => false, 'message' => 'Liên kết xác nhận không hợp lệ.'], 422);
        }
        $hash = hash('sha256', $token);
        $data = Cache::get('email_change:' . $hash);
        if (!$data) {
            return response()->json(['status' => false, 'message' => 'Liên kết đã hết hạn hoặc đã được sử dụng. Hãy gửi yêu cầu đổi email mới.'], 410);
        }

        $tk = TaiKhoan::find($data['tai_khoan_id']);
        if (!$tk) {
            return response()->json(['status' => false, 'message' => 'Tài khoản không tồn tại.'], 404);
        }
        if (TaiKhoan::whereRaw('LOWER(email) = ?', [strtolower($data['new_email'])])->where('tai_khoan_id', '!=', $tk->tai_khoan_id)->exists()) {
            Cache::forget('email_change:' . $hash);
            return response()->json(['status' => false, 'message' => 'Email mới đã được sử dụng bởi tài khoản khác.'], 422);
        }

        $tk->email = $data['new_email'];
        $tk->save();
        Cache::forget('email_change:' . $hash);
        Cache::forget('email_change_pending:' . $tk->tai_khoan_id);

        return response()->json(['status' => true, 'message' => 'Đổi email thành công. Hãy dùng email mới để đăng nhập.', 'email' => $tk->email]);
    }

    /**
     * 3. PUT/POST /api/staff/change-password
     * Đổi mật khẩu cho nhân viên đang đăng nhập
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

        $currentPass = (string) ($request->input('current_password') ?? $request->input('currentPass') ?? $request->input('currentPassword') ?? '');
        $newPass = (string) ($request->input('new_password') ?? $request->input('newPass') ?? $request->input('newPassword') ?? '');
        $confirmPass = (string) ($request->input('confirm_password') ?? $request->input('confirmPass') ?? $request->input('confirmPassword') ?? $request->input('new_password_confirmation') ?? '');

        // 1. Kiểm tra mật khẩu hiện tại
        if (empty($currentPass)) {
            return response()->json([
                'status'  => false,
                'message' => 'Vui lòng nhập mật khẩu hiện tại.',
                'field'   => 'currentPassword',
                'errors'  => ['current_password' => ['Vui lòng nhập mật khẩu hiện tại.']],
            ], 422);
        }

        // 2. Kiểm tra mật khẩu mới
        if (empty($newPass)) {
            return response()->json([
                'status'  => false,
                'message' => 'Vui lòng nhập mật khẩu mới.',
                'field'   => 'newPassword',
                'errors'  => ['new_password' => ['Vui lòng nhập mật khẩu mới.']],
            ], 422);
        }

        // Chính sách bảo mật: tối thiểu 8 ký tự, gồm cả chữ và số
        if (strlen($newPass) < 8 || !preg_match('/[A-Za-z]/', $newPass) || !preg_match('/\d/', $newPass)) {
            return response()->json([
                'status'  => false,
                'message' => 'Mật khẩu mới phải có tối thiểu 8 ký tự, bao gồm cả chữ và số.',
                'field'   => 'newPassword',
                'errors'  => ['new_password' => ['Mật khẩu mới không đáp ứng chính sách bảo mật (tối thiểu 8 ký tự, gồm chữ và số).']],
            ], 422);
        }

        // Mật khẩu mới phải khác mật khẩu hiện tại
        if ($newPass === $currentPass) {
            return response()->json([
                'status'  => false,
                'message' => 'Mật khẩu mới phải khác mật khẩu hiện tại.',
                'field'   => 'newPassword',
                'errors'  => ['new_password' => ['Mật khẩu mới không được trùng với mật khẩu hiện tại.']],
            ], 422);
        }

        // 3. Kiểm tra mật khẩu xác nhận
        if (empty($confirmPass)) {
            return response()->json([
                'status'  => false,
                'message' => 'Vui lòng xác nhận mật khẩu mới.',
                'field'   => 'confirmPassword',
                'errors'  => ['confirm_password' => ['Vui lòng xác nhận mật khẩu mới.']],
            ], 422);
        }

        if ($newPass !== $confirmPass) {
            return response()->json([
                'status'  => false,
                'message' => 'Mật khẩu xác nhận không khớp.',
                'field'   => 'confirmPassword',
                'errors'  => ['confirm_password' => ['Mật khẩu xác nhận không khớp.']],
            ], 422);
        }

        // 4. Xác thực mật khẩu hiện tại bằng Hash::check
        if (!Hash::check($currentPass, $user->mat_khau)) {
            return response()->json([
                'status'  => false,
                'message' => 'Mật khẩu hiện tại không chính xác.',
                'field'   => 'currentPassword',
                'errors'  => ['current_password' => ['Mật khẩu hiện tại không chính xác.']],
            ], 422);
        }

        // 5. Hash mật khẩu mới và lưu vào Database
        DB::beginTransaction();
        try {
            $user->mat_khau = Hash::make($newPass);
            $user->must_change_password = false;
            $user->save();
            DB::commit();
            // Vô hiệu hóa các phiên khác, giữ phiên hiện tại
            $currentId = $user->currentAccessToken()?->id ?? null;
            $user->tokens()->when($currentId, fn ($q) => $q->where('id', '!=', $currentId))->delete();

            return response()->json([
                'status'  => true,
                'message' => 'Đổi mật khẩu thành công.',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status'  => false,
                'message' => 'Lỗi lưu mật khẩu mới: ' . $e->getMessage(),
            ], 500);
        }
    }
}

