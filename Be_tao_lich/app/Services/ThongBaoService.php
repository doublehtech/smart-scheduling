













<?php

namespace App\Services;

use App\Mail\ThongBaoMail;
use App\Models\NhanVien;
use App\Models\TaiKhoan;
use App\Models\ThongBao;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Tạo thông báo trong hệ thống và gửi email tới tài khoản liên quan.
 * Lỗi gửi thông báo/mail không bao giờ làm hỏng nghiệp vụ chính.
 */
class ThongBaoService
{
    /**
     * Loại thông báo KHÔNG cho tắt email (thông báo hệ thống / bảo mật).
     * Email xác thực như mật khẩu tạm, mã quên mật khẩu, xác nhận đổi email được gửi riêng, không qua cài đặt này.
     */
    public const LOAI_BAT_BUOC = ['system'];

    /** Tên cũ của loại thông báo -> tên chuẩn (tương thích cài đặt đã lưu) */
    public const BI_DANH = ['exchange' => 'shift_exchange'];

    /**
     * Danh mục cài đặt email theo vai trò: loại => [nhãn, mô tả].
     * Thông báo trong ứng dụng luôn hiển thị; cài đặt chỉ quyết định có gửi thêm email hay không.
     */
    public const LOAI_THEO_VAI_TRO = [
        'MANAGER' => [
            'leave' => ['Đơn xin nghỉ phép', 'Có đơn xin nghỉ mới, nhân viên hủy đơn, người được đề nghị đồng ý hoặc từ chối nhận thay ca.'],
            'shift_exchange' => ['Yêu cầu đổi ca', 'Hai nhân viên đã thống nhất đổi ca và cần quản lý duyệt.'],
            'open_shift' => ['Ca trực mở', 'Có nhân viên đăng ký nhận ca trực mở, cần quản lý xét duyệt.'],
            'schedule' => ['Lịch làm việc', 'Tạo lịch tự động thành công, xác nhận và công bố lịch tuần.'],
        ],
        'STAFF' => [
            'schedule' => ['Lịch làm việc', 'Quản lý công bố hoặc thay đổi lịch làm việc của bạn.'],
            'reminder' => ['Nhắc ca làm sắp bắt đầu', 'Nhắc khi ca của bạn sắp bắt đầu mà chưa chấm công.'],
            'availability' => ['Nhắc đăng ký giờ rảnh', 'Nhắc khi sắp hết hạn đăng ký giờ rảnh cho tuần tới.'],
            'leave' => ['Đơn xin nghỉ phép', 'Kết quả duyệt đơn xin nghỉ và tình trạng người nhận thay ca.'],
            'replacement' => ['Đề nghị nhận thay ca', 'Quản lý đề nghị bạn nhận thay ca của đồng nghiệp, hoặc rút lại đề nghị.'],
            'shift_exchange' => ['Yêu cầu đổi ca', 'Có người muốn đổi ca với bạn, đồng nghiệp phản hồi, quản lý duyệt hoặc từ chối.'],
            'open_shift' => ['Ca trực mở', 'Có ca trực mở mới phù hợp vị trí của bạn và kết quả đăng ký nhận ca.'],
            'payroll' => ['Chốt kỳ lương', 'Thông báo khi kỳ lương của bạn được chốt.'],
            'cham_cong' => ['Biên nhận chấm công', 'Email xác nhận mỗi lần bạn chấm công vào hoặc ra ca.'],
        ],
    ];

    /** Chuẩn hóa vai trò tài khoản về MANAGER | STAFF */
    public static function vaiTroChuan(?string $vaiTro): string
    {
        return strtoupper((string) $vaiTro) === 'MANAGER' ? 'MANAGER' : 'STAFF';
    }

    /** Danh sách loại cho phép bật/tắt của một vai trò: [loai => [nhan, mota]] */
    public static function loaiTuyChon(?string $vaiTro): array
    {
        return self::LOAI_THEO_VAI_TRO[self::vaiTroChuan($vaiTro)];
    }

    /** Tài khoản này có được gửi email cho loại thông báo $loai không (chưa tắt trong cài đặt)? */
    public static function emailDuocPhep(TaiKhoan $tk, string $loai): bool
    {
        $loai = self::BI_DANH[$loai] ?? $loai;
        if (in_array($loai, self::LOAI_BAT_BUOC, true)) {
            return true;
        }
        $tat = array_map(fn ($t) => self::BI_DANH[$t] ?? $t, (array) ($tk->tat_email_loai ?? []));
        return !in_array($loai, $tat, true);
    }

    /** Gửi cho danh sách tai_khoan_id. $khoaNhac: khóa chống gửi trùng (mỗi tài khoản chỉ nhận 1 lần). */
    public static function guiChoTaiKhoan(iterable $taiKhoanIds, string $tieuDe, string $noiDung, string $loai = 'system', ?string $duongDan = null, ?string $khoaNhac = null): void
    {
        try {
            $ids = collect($taiKhoanIds)->filter()->unique()->values();
            if ($ids->isEmpty()) {
                return;
            }
            $tks = TaiKhoan::whereIn('tai_khoan_id', $ids)->where('trang_thai', '!=', 'LOCKED')->get();
            foreach ($tks as $tk) {
                if ($khoaNhac && ThongBao::where('tai_khoan_id', $tk->tai_khoan_id)->where('khoa_nhac', $khoaNhac)->exists()) {
                    continue;
                }
                $tb = ThongBao::create([
                    'khoa_nhac' => $khoaNhac,
                    'tai_khoan_id' => $tk->tai_khoan_id,
                    'tieu_de' => $tieuDe,
                    'noi_dung' => $noiDung,
                    'loai' => $loai,
                    'duong_dan' => $duongDan,
                ]);
                // Người dùng đã tắt email cho loại này thì chỉ giữ thông báo trong ứng dụng, không gửi mail
                if ($tk->email && self::emailDuocPhep($tk, $loai)) {
                    try {
                        // Đưa vào hàng đợi (queue): không chặn request, lỗi SMTP được tự thử lại
                        Mail::to($tk->email)->queue(new ThongBaoMail($tieuDe, $noiDung, $duongDan));
                        $tb->update(['da_gui_mail' => true]);
                    } catch (\Throwable $e) {
                        Log::warning('Gửi mail thông báo thất bại: ' . $e->getMessage());
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::error('Tạo thông báo thất bại: ' . $e->getMessage());
        }
    }

    /** Gửi cho tất cả quản lý */
    public static function guiChoQuanLy(string $tieuDe, string $noiDung, string $loai = 'system', ?string $duongDan = null): void
    {
        $ids = TaiKhoan::whereRaw('UPPER(vai_tro) = ?', ['MANAGER'])->pluck('tai_khoan_id');
        self::guiChoTaiKhoan($ids, $tieuDe, $noiDung, $loai, $duongDan);
    }

    /** Gửi cho các nhân viên (nhan_vien_id) */
    public static function guiChoNhanVien(iterable $nhanVienIds, string $tieuDe, string $noiDung, string $loai = 'system', ?string $duongDan = null, ?string $khoaNhac = null): void
    {
        $ids = NhanVien::whereIn('nhan_vien_id', collect($nhanVienIds)->filter()->all())->pluck('tai_khoan_id');
        self::guiChoTaiKhoan($ids, $tieuDe, $noiDung, $loai, $duongDan, $khoaNhac);
    }

    /** Gửi cho nhân viên đang hoạt động thuộc một vai trò (role_tag_id), có thể loại trừ vài nhân viên */
    public static function guiChoNhanVienTheoVaiTro(?int $roleTagId, string $tieuDe, string $noiDung, string $loai = 'system', ?string $duongDan = null, array $loaiTru = []): void
    {
        $q = NhanVien::where('trang_thai', 'ACTIVE');
        if ($roleTagId) {
            $q->where('role_tag_id', $roleTagId);
        }
        if ($loaiTru) {
            $q->whereNotIn('nhan_vien_id', $loaiTru);
        }
        self::guiChoNhanVien($q->pluck('nhan_vien_id'), $tieuDe, $noiDung, $loai, $duongDan);
    }

    /** Gửi cho toàn bộ nhân viên (không phải quản lý) */
    public static function guiChoTatCaNhanVien(string $tieuDe, string $noiDung, string $loai = 'system', ?string $duongDan = null): void
    {
        $ids = TaiKhoan::whereRaw('UPPER(vai_tro) != ?', ['MANAGER'])->pluck('tai_khoan_id');
        self::guiChoTaiKhoan($ids, $tieuDe, $noiDung, $loai, $duongDan);
    }
}
