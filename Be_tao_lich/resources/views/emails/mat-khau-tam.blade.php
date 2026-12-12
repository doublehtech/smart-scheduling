<!doctype html>
<html lang="vi">
<body style="font-family:Arial,sans-serif;background:#f4f6f8;padding:24px;">
  <div style="max-width:560px;margin:auto;background:#fff;border-radius:8px;padding:24px;">
    <h2 style="margin-top:0;color:#1f2937;">
      @if($lyDo === 'quen_mat_khau') Mật khẩu tạm thời của bạn
      @elseif($lyDo === 'dat_lai') Mật khẩu của bạn đã được đặt lại
      @else Chào mừng đến với Smart Scheduling
      @endif
    </h2>
    <p style="color:#374151;line-height:1.6;">Xin chào <b>{{ $hoTen }}</b>,</p>
    <p style="color:#374151;line-height:1.6;">
      @if($lyDo === 'quen_mat_khau') Hệ thống nhận được yêu cầu cấp lại mật khẩu cho tài khoản này.
      @elseif($lyDo === 'dat_lai') Quản lý đã đặt lại mật khẩu cho tài khoản của bạn.
      @else Tài khoản đăng nhập của bạn đã được tạo.
      @endif
      Hãy dùng thông tin dưới đây để đăng nhập:
    </p>
    <table style="background:#f1f5f9;border-radius:6px;padding:12px 16px;width:100%;color:#0f172a;">
      <tr><td style="padding:4px 0;color:#64748b;">Tài khoản</td><td style="padding:4px 0;"><b>{{ $email }}</b></td></tr>
      <tr><td style="padding:4px 0;color:#64748b;">Mật khẩu tạm</td><td style="padding:4px 0;font-family:Consolas,monospace;font-size:16px;"><b>{{ $matKhauTam }}</b></td></tr>
    </table>
    <p style="color:#b45309;line-height:1.6;">Vì lý do bảo mật, bạn sẽ <b>bắt buộc đổi mật khẩu</b> ngay trong lần đăng nhập đầu tiên.</p>
    <p><a href="{{ $loginUrl }}" style="display:inline-block;background:#0f172a;color:#fff;padding:10px 18px;border-radius:6px;text-decoration:none;">Đăng nhập</a></p>
    @if($lyDo === 'quen_mat_khau')
      <p style="color:#6b7280;font-size:13px;">Nếu bạn không yêu cầu, hãy bỏ qua email này và báo cho Quản lý.</p>
    @endif
    <hr style="border:none;border-top:1px solid #e5e7eb;">
    <p style="color:#9ca3af;font-size:12px;">Email tự động từ hệ thống Smart Scheduling. Vui lòng không chia sẻ mật khẩu cho bất kỳ ai.</p>
  </div>
</body>
</html>
