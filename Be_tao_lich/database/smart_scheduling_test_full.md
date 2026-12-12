# Bộ dữ liệu kiểm thử đầy đủ – `smart_scheduling_test_full.sql`

File SQL gồm **cấu trúc (CREATE TABLE) + dữ liệu mẫu** đủ để thử tất cả chức năng của Smart Scheduling mà không phải tự tạo dữ liệu. Dữ liệu được dựng bằng chính API của hệ thống (nên các trạng thái, thông báo, nhật ký đều hợp lệ) rồi xuất bằng `mysqldump` (MySQL 8.0).

## 1. Cách nạp

```bash
mysql -uroot -p -e "CREATE DATABASE smart_scheduling CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -uroot -p --default-character-set=utf8mb4 smart_scheduling < Be_tao_lich/database/smart_scheduling_test_full.sql
```

- File tự `DROP TABLE IF EXISTS` rồi tạo lại từng bảng → **không nạp vào DB đang có dữ liệu thật**. Nên dùng DB riêng (ví dụ `smart_scheduling_test`) và đổi `DB_DATABASE` trong `Be_tao_lich/.env`.
- Sau khi nạp **không cần** `migrate`/`seed` (bảng `migrations` đã đủ, gồm cả bảng `giai_trinh_cham_congs`).
- Chạy: Laravel `php artisan serve` (8000), dịch vụ Python `python main.py` (8010), Frontend `npm run dev` (5173).

## 2. “Hôm nay” của bộ dữ liệu

Dữ liệu dựng cho **Thứ Tư 25/11/2026**: tuần hiện tại **23–29/11** (đã công bố), tuần kế tiếp **30/11–06/12** (lịch nháp, còn hạn đăng ký lịch rảnh đến 23:59 27/11).
Các chức năng phụ thuộc thời gian thực (khung giờ check-in, đơn nghỉ khẩn cấp < 12 giờ, ca đã bắt đầu, hạn chót đăng ký) chỉ đúng như mô tả dưới đây **khi hệ điều hành đặt ngày 25/11/2026**. Nếu chạy vào ngày khác, đổi ngày máy hoặc tạo thêm ca theo giờ hiện tại.

## 3. Tài khoản (mật khẩu chung `Password@123`)

> Các tài khoản dưới đây chỉ có khi nạp file `smart_scheduling_test_full.sql`. DB đang dùng để phát triển/demo có thể dùng tài khoản khác (ví dụ không có `manager@example.com`); khi đó hỏi nhóm tài khoản Quản lý của DB đó.

| Tài khoản | Mã NV | Vai trò | Dùng để thử |
|-----------|-------|---------|-------------|
| manager@example.com | NV001 | Quản lý | Mọi chức năng quản lý |
| nhanvien1 … nhanvien14@example.com | NV002 … NV015 | Nhân viên (Pha chế / Thu ngân xen kẽ) | Chức năng nhân viên (nhanvienN = NV(N+1)) |
| phucvu1@example.com, phucvu2@example.com | NV016, NV017 | Nhân viên **Phục vụ** | Vai trò Phục vụ, ca trực mở Phục vụ |
| doimatkhau@example.com | NV021 | Nhân viên | **Bắt buộc đổi mật khẩu** lần đầu (API khác bị chặn) |
| bikhoa@example.com | NV020 | Nhân viên | Tài khoản **bị khóa** (đăng nhập bị từ chối) |
| nghiviec@example.com | NV019 | Nhân viên | Nhân viên **đã nghỉ việc** (INACTIVE) + tài khoản khóa |
| (không có tài khoản) | NV018 | Phục vụ | Thử **Cấp tài khoản** |

## 4. Dữ liệu có sẵn theo chức năng

| Chức năng | Dữ liệu có sẵn | Cách thử |
|-----------|----------------|----------|
| **Đăng nhập / RBAC / mật khẩu** | 6 loại tài khoản ở bảng trên; đăng nhập bằng email hoặc mã `NV002` | Đăng nhập từng tài khoản; thử nhân viên mở `/manager/...` và gọi `GET /api/employees` (403); đăng nhập sai > 20 lần/phút (429) |
| **Hồ sơ nhân viên / Role_Tag** | 21 nhân viên (4 hợp đồng PART_TIME), 5 Role_Tag (Quản lý, Pha chế, Thu ngân, Phục vụ, **Bảo vệ** – chưa dùng, xóa được) | Thêm/sửa/lọc nhân viên; Cấp tài khoản cho NV018; Đặt lại mật khẩu (mật khẩu tạm gửi qua email – với `MAIL_MAILER=log` đọc trong `storage/logs/laravel.log`); Cho nghỉ việc; xóa Role_Tag Bảo vệ (được) và Pha chế (bị chặn) |
| **Ca & ràng buộc & cài đặt chung** | Ca Sáng/Chiều/Tối đang dùng; **Ca đêm** 22:00–06:00 (x1.5, *tạm dừng*); **Ca gãy thử nghiệm** (chưa dùng, xóa được); đủ 12 ràng buộc đã lưu; vị trí cửa hàng 16.0544/108.2022, bán kính 200 m, ân hạn 5 phút, cửa sổ check-in 15 phút; ngày lễ 18/11 (x2) và 25/12 (x2) | Sửa ca, bật/tắt Ca đêm, xóa Ca gãy; đổi ràng buộc; nhập sai giá trị để xem lỗi |
| **Lịch rảnh theo tuần** | Tuần 30/11: 14 nhân viên đã đăng ký (NV003 bận T2 sáng, NV004 bận cả T3, NV007 chỉ đăng ký T2–T4), **NV016/NV017 chưa đăng ký**; các tuần 02/11–23/11 đã đăng ký đủ (để thử “Sao chép tuần trước”) | Đăng nhập nhân viên → Đăng ký lịch rảnh; tuần 23/11 đã quá hạn (chỉ xem) |
| **Tổng hợp khả năng làm việc** | Ma trận đã đăng ký/chưa đăng ký, rảnh/bận | Quản lý → Khả năng làm việc, đổi tuần |
| **Tạo lịch tự động (OR-Tools)** | Nhu cầu đã lưu cho 5 tuần (tuần 30/11 cấu hình riêng cuối tuần); tuần 07/12 và 14/12 chưa có nhu cầu/lịch rảnh | Tạo lại lịch tuần 30/11 (nháp); tuần 07/12 → lỗi “Chưa có nhân viên đăng ký”; tuần đã xác nhận → lỗi “không thể tạo lại” |
| **Xem/sửa lịch nháp & xác nhận** | Tuần 30/11 là **nháp** (60 phân công); 02/11, 09/11, 16/11, 23/11 **đã xác nhận** | Lịch đã tạo → Tuần sau: mở ô ca, thêm/xóa nhân viên (thử chọn người Bận/chồng ca để thấy lỗi), bấm **Xác nhận & Áp dụng** |
| **Lịch của nhân viên / thông báo** | Mọi nhân viên có lịch tuần hiện tại; đã có ~170 thông báo (công bố lịch, đơn nghỉ, đổi ca, ca trực mở…) | Nhân viên → Lịch của tôi; chuông thông báo, đánh dấu đã đọc |
| **Giờ làm** | Giờ theo lịch/thực tế, ngày lễ 18/11 | Quản lý → Giờ làm theo tuần/tháng; xem chi tiết từng nhân viên |
| **Đổi ca** | Yêu cầu ở đủ trạng thái: #16 Chờ đồng nghiệp (NV002→NV004), #17 Chờ quản lý duyệt (NV003→NV007), #18 Đã duyệt, #19 Bị quản lý từ chối, #20 Đồng nghiệp từ chối, #21 Đã hủy (+15 yêu cầu của seed) | NV007 mở “Yêu cầu đến”; Quản lý duyệt #17; tạo yêu cầu mới (khác Role_Tag/ca đã bắt đầu → báo lỗi) |
| **Ca trực mở** | #16 (27/11 chiều, Pha chế, 2 chỗ, thưởng 50k, chưa ai nhận); #17 (28/11 sáng, Thu ngân, **1 lượt nhận chờ duyệt** của NV003); #18 (29/11 tối, Phục vụ); #19 **đã hủy**; #20 (3 chỗ, 1 lượt đã hủy); #21 sinh từ đơn nghỉ | Nhân viên nhận/hủy nhận; Quản lý duyệt/từ chối; thử nhận sai Role_Tag, ca chồng, nhận đồng thời |
| **Nghỉ phép & thay ca** | #16 Chờ duyệt (NV002, ca 26/11), #17 Đã duyệt, #18 Bị từ chối, #19 Đã hủy, #20 Đã duyệt + **đang chờ người thay xác nhận**, #21 Đã duyệt + **người thay đã nhận** | Quản lý duyệt #16; xem **gợi ý AI** (không có key Gemini → thuật toán dự phòng); phân công thay thế; nhân viên được đề xuất xác nhận/từ chối; tạo ca trực mở từ đơn |
| **Chấm công GPS** | Ca hôm nay: NV006 (ca 190) và NV011 (ca 204) có **ca tối 17:00–21:00 chưa check-in**; cửa hàng 16.0544, 108.2022 | Đăng nhập nhanvien5 (NV006) hoặc nhanvien10 (NV011) trong 16:45–21:00 ngày 25/11, check-in gần cửa hàng / cách 500 m / không có ảnh |
| **Đối soát chấm công** | ~180 bản ghi: Đúng giờ, **Đi trễ**, **Về sớm**, **Thiếu check-out**, **Vắng** (ca không có bản ghi), **Nghỉ phép**, **Sắp diễn ra**; 2 nhân viên (NV005/NV006) dùng chung thiết bị → cảnh báo | Quản lý → Chấm công: lọc trạng thái, **Điều chỉnh** (thiếu lý do/giờ ra < giờ vào → lỗi), xem nhật ký điều chỉnh, ảnh check-in |
| **Giải trình chấm công** | 8 đơn: 5 Chờ duyệt, 1 Đã duyệt, 1 Bị từ chối, 1 Đã hủy (NV003, NV004, NV006, NV007, NV010) | Nhân viên gửi giải trình mới; Quản lý duyệt/từ chối (từ chối bắt buộc lý do) |
| **Bảng lương & chốt kỳ** | Kỳ **02–08/11 đã chốt** (18 nhân viên, tuần sạch 100% đúng giờ); các kỳ khác chưa chốt, có ca thiếu check-out | Tính lương theo tuần/tháng/khoảng ngày; thử chốt tuần 09–15/11 (bị chặn vì còn Missing-Checkout → điều chỉnh rồi chốt); chốt tháng 11 (bị chặn: chưa kết thúc); điều chỉnh/duyệt đơn trong kỳ đã chốt (bị chặn); **Mở chốt** |
| **Dashboard / Báo cáo Excel** | Dữ liệu 4 tuần, nhiều trạng thái chấm công, ca thiếu người (Phục vụ), đơn chờ duyệt | Dashboard đổi kỳ/ca/vị trí, nút **Xuất Excel**; Báo cáo → Xuất Excel (4 sheet) |
| **Thông báo / email** | Thông báo trong ứng dụng cho mọi sự kiện; email xuất ra log nếu `MAIL_MAILER=log` | Đặt `QUEUE_CONNECTION=database` + `php artisan queue:work` để thử hàng đợi; sai SMTP để thử lỗi gửi mail |
| **Trợ lý AI** | Dữ liệu thật để hỏi: ca thiếu người, ai đi trễ, nghỉ tuần này, giờ làm… | Quản lý → Trợ lý AI; nhân viên gõ `/manager/assistant` bị chuyển hướng |
| **Responsive** | — | DevTools 375/768/1440 px trên mọi trang |

## 5. Lưu ý

- Dữ liệu chứa **mật khẩu đã băm** (bcrypt) của `Password@123`; bảng `personal_access_tokens` trống (cần đăng nhập lại).
- Khóa API Gemini nằm trong `.env`, **không** nằm trong file SQL; không có khóa thì gợi ý AI/Trợ lý dùng nhánh dự phòng.
- Muốn dựng lại từ đầu thay vì dùng file này: `php artisan migrate:fresh --seed` (dữ liệu mẫu nhỏ hơn, không có các trạng thái ở trên).
- Dịch vụ Python có sửa lỗi bộ máy: khi nhu cầu một vai trò lớn hơn nhiều so với số nhân viên của vai trò đó, mô hình trước đây báo vô nghiệm (INFEASIBLE); đã nới giới hạn biến phạt trong `scheduling-service/bo_may_xep_lich/mo_hinh_xep_lich.py`. Cần chạy bản Python đã sửa để tạo lại lịch tuần 30/11.
