<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Biên nhận chấm công</title>
</head>
<body style="font-family: Arial, sans-serif; color: #0F172A; line-height: 1.5; background: #F4F7F9; padding: 20px;">
    <div style="max-width: 520px; margin: 0 auto; background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 12px; padding: 20px;">
        <h2 style="margin: 0 0 12px; font-size: 18px; color: #0F172A;">
            Biên nhận {{ $thongTin['loai'] ?? 'Check-in' }}
        </h2>
        <p style="margin: 0 0 12px;">Xin chào <strong>{{ $thongTin['ho_ten'] ?? 'Nhân viên' }}</strong>,</p>
        <table style="width: 100%; border-collapse: collapse; font-size: 14px;">
            <tr>
                <td style="padding: 6px 0; color: #64748B;">Ca làm việc:</td>
                <td style="padding: 6px 0; font-weight: 600;">{{ $thongTin['ten_ca'] ?? '—' }}</td>
            </tr>
            <tr>
                <td style="padding: 6px 0; color: #64748B;">Loại thao tác:</td>
                <td style="padding: 6px 0; font-weight: 600;">{{ $thongTin['loai'] ?? '—' }}</td>
            </tr>
            <tr>
                <td style="padding: 6px 0; color: #64748B;">Giờ ghi nhận:</td>
                <td style="padding: 6px 0; font-weight: 600;">{{ $thongTin['gio_ghi_nhan'] ?? '—' }}</td>
            </tr>
            <tr>
                <td style="padding: 6px 0; color: #64748B;">Khoảng cách tới cửa hàng:</td>
                <td style="padding: 6px 0; font-weight: 600;">{{ $thongTin['khoang_cach'] ?? 0 }} m</td>
            </tr>
            <tr>
                <td style="padding: 6px 0; color: #64748B;">Trạng thái:</td>
                <td style="padding: 6px 0; font-weight: 600;">{{ $thongTin['trang_thai_vi'] ?? '—' }}</td>
            </tr>
        </table>
        <p style="margin: 16px 0 0; padding: 10px 12px; background: #FFFBEB; border: 1px solid #FDE68A; border-radius: 8px; font-size: 13px; color: #92400E;">
            Nếu không phải bạn thực hiện, hãy báo Manager ngay.
        </p>
    </div>
</body>
</html>
