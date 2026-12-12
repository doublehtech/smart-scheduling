<!doctype html>
<html lang="vi">
<body style="font-family:Arial,sans-serif;background:#f4f6f8;padding:24px;">
  <div style="max-width:560px;margin:auto;background:#fff;border-radius:8px;padding:24px;">
    <h2 style="margin-top:0;color:#1f2937;">{{ $tieuDe }}</h2>
    <p style="color:#374151;line-height:1.6;white-space:pre-line;">{{ $noiDung }}</p>
    @if($url)
      <p><a href="{{ $url }}" style="display:inline-block;background:#2563eb;color:#fff;padding:10px 18px;border-radius:6px;text-decoration:none;">Xem chi tiết</a></p>
    @endif
    <hr style="border:none;border-top:1px solid #e5e7eb;">
    <p style="color:#9ca3af;font-size:12px;">Email tự động từ hệ thống Smart Scheduling.</p>
  </div>
</body>
</html>
