# Kịch bản demo chính – Smart Scheduling (C1SE.57)

Ngày bảo vệ trong dữ liệu: **Thứ Năm 17/12/2026**. Thời lượng gợi ý: 15 phút.

**Câu chuyện:** một quán cà phê tại Đà Nẵng có 1 quản lý và 29 nhân viên bán thời gian (pha chế, thu ngân, phục vụ), chạy hệ thống từ đầu tháng 8. Hôm nay quản lý lên lịch tuần sau, xử lý biến động nhân sự trong tuần, theo dõi chấm công và xem lương, báo cáo.

---

## 1. Tài khoản (mật khẩu chung: `Password@123`)

| Vai trong kịch bản | Email | Họ tên | Dùng ở |
|---|---|---|---|
| Quản lý | `manager@example.com` | Phạm Thu Hà | Toàn bộ |
| Nhân viên chính (pha chế, ca chiều hôm nay) | `nhanvien1@example.com` | Trần Minh Anh | Bước 1, 3, 4, 5, 6, 7 |
| Người đang có đơn xin nghỉ | `nhanvien2@example.com` | Lê Quốc Bảo | Bước 3 (không cần đăng nhập) |
| Người gửi lời đổi ca | `nhanvien3@example.com` | Nguyễn Hoài Chi | Bước 5 (không cần đăng nhập) |
| Nhân viên ca sáng | `nhanvien4@example.com` | Võ Gia Huy | Bước 6 nếu demo buổi sáng |
| Người được gợi ý thay ca | `nhanvien8@example.com` | Bùi Tiến Đạt | Bước 3 |
| Nhân viên ca tối (thu ngân) | `nhanvien11@example.com` | Huỳnh Mai Phương | Bước 6 nếu demo buổi tối |

Quy tắc: `nhanvienN` có mã nhân viên `NV(N+1)`, ví dụ `NV009` là `nhanvien8`.

## 2. Dữ liệu có sẵn

| Nội dung | Số lượng (xấp xỉ) |
|---|---|
| Lịch tuần đã công bố | 21 tuần, từ 27/07 đến 20/12 |
| Phân công ca | 2.400 |
| Lượt chấm công (đúng giờ, trễ, về sớm, thiếu check-out, gian lận) | 2.300 |
| Đơn xin nghỉ, yêu cầu đổi ca, ca trực mở | khoảng 37 / 25 / 29 |
| Giải trình chấm công, điều chỉnh công | khoảng 30 / 40 |
| Bảng lương **đã chốt** | tháng 8, 9, 10, 11 (tháng 12 đang tính) |
| Thông báo | khoảng 1.300 |

Việc đang chờ sẵn cho ngày demo:

| Việc | Chi tiết |
|---|---|
| Đơn xin nghỉ chờ duyệt | Lê Quốc Bảo, Thứ Bảy 19/12, ca sáng |
| Đổi ca chờ **đồng nghiệp** | Nguyễn Hoài Chi gửi tới Minh Anh, ca tối 18/12 |
| Đổi ca chờ **quản lý** | Đặng Thảo My với Phan Đức Long, ca sáng 18/12 |
| Ca mở Chủ nhật 20/12 | Ca sáng thưởng 50.000đ (Đặng Thảo My đã đăng ký, chờ duyệt); ca tối thưởng 30.000đ (còn trống) |
| Giải trình chờ duyệt | Nguyễn Tấn Phát, ca sáng 16/12 |
| Ca quên check-out chưa giải trình | Minh Anh, ca tối 16/12 |
| Tuần 21–27/12 | Đã có định biên và lịch rảnh của 28 người (**thiếu Minh Anh**), chưa tạo lịch |

> Bảng này đúng với bộ file SQL đang có trong `Be_tao_lich/database/demo/sql/`. Nếu sinh lại dữ liệu, OR-Tools có thể xếp người khác nên vài họ tên sẽ đổi.

## 3. Chuẩn bị (làm trước khi vào phòng)

1. Bật MySQL.
2. Ở thư mục gốc dự án, nạp dữ liệu và chuyển sang database demo:
   ```
   powershell -ExecutionPolicy Bypass -File scripts\chuyen-db.ps1 demo
   ```
   Lệnh này xóa và nạp lại `smart_scheduling_demo`, trỏ backend và trợ lý AI sang đó, tắt gửi email thật. Database `smart_scheduling` không bị đụng.
3. Chạy `chay-demo.cmd` (bật cả queue; ở chế độ demo email chỉ ghi vào log). Nếu dịch vụ đang chạy sẵn, tắt và mở lại hai cửa sổ **SS Tro ly AI 8003** và **SS Queue** để chúng nhận database mới.
4. Mở **2 trình duyệt riêng** (ví dụ Chrome cho quản lý, Edge cho nhân viên) tại http://localhost:5173. Hai tab cùng trình duyệt sẽ giành nhau phiên đăng nhập.
5. Kiểm tra nhanh: đồng hồ Windows đang là 17/12, quản lý đăng nhập được, trang Tổng quan có số liệu.
6. Chấm công: cho trình duyệt nhân viên quyền **camera**. Về vị trí, chọn một cách:
   - Cách chính: quản lý vào *Ca & ràng buộc* → cấu hình chung → **Dùng vị trí hiện tại** → lưu (đặt "cửa hàng" ngay tại phòng bảo vệ). GPS laptop sai số trên 50 m sẽ bị từ chối, nên thử trước tại chỗ.
   - Dự phòng: mở `http://localhost:5173/employees/attendance?gps=store` (giả lập đứng tại cửa hàng).
7. Chuẩn bị video quay sẵn toàn bộ luồng.

Sau buổi demo hoặc sau mỗi lần tập, trả về database thật:
```
powershell -ExecutionPolicy Bypass -File scripts\chuyen-db.ps1 that
```
Muốn diễn lại từ đầu: chạy lại `chuyen-db.ps1 demo`.

## 4. Kịch bản từng bước

Ký hiệu: **[QL]** trình duyệt quản lý, **[NV]** trình duyệt nhân viên.

### Mở đầu (1 phút) – bức tranh tổng thể
- [QL] **Tổng quan**: giờ làm thực tế, chi phí lương, tỷ lệ đi trễ, lịch tuần này, việc cần xử lý.
- Nói: "Đây là 5 tháng vận hành của quán. Hôm nay là Thứ Năm 17/12."

### Bước 1 (1 phút) – Nhân viên đăng ký lịch rảnh
- [NV] Đăng nhập `nhanvien1` → **Đăng ký rảnh/bận** (tuần 21/12) → đánh dấu bận cả ngày Thứ Tư → **Gửi đăng ký**.
- Điểm nhấn: hạn chót 23:59 Thứ Sáu 18/12, quá hạn hệ thống khóa.

### Bước 2 (3 phút) – Tạo lịch tự động bằng OR-Tools (trọng tâm)
- [QL] **Khả năng làm việc** (tuần 21/12): 29/29 người đã đăng ký, thấy Minh Anh bận Thứ Tư.
- [QL] **Ca & ràng buộc**: chỉ các ràng buộc cứng (đúng vai trò, nghỉ tối thiểu 8 giờ, tối đa 40 giờ/tuần, không quá 6 ngày liên tiếp) và tiêu chí mềm (chia đều giờ, cân bằng cuối tuần).
- [QL] **Tạo lịch tự động** → chọn tuần 21/12 → **Tạo lịch bằng OR-Tools** (chờ khoảng 15–20 giây, tranh thủ giải thích mô hình).
- Xem lịch nháp (khoảng 115 phân công) → tab **Giải thích**: vì sao chọn / không chọn từng người.
- Chỉnh tay một phân công → **Xác nhận & Áp dụng**.
- [NV] **Lịch của tôi** và **Thông báo**: Minh Anh thấy lịch mới, không có ca Thứ Tư.

### Bước 3 (3 phút) – Xin nghỉ và AI gợi ý người thay
- [QL] **Đơn xin nghỉ** → đơn của Lê Quốc Bảo (19/12) → **Phê duyệt** → **Gợi ý người thay bằng AI** → xem điểm phù hợp và lý do → chọn người đứng đầu danh sách.
- [NV] Đăng nhập đúng người được chọn (Bùi Tiến Đạt, `nhanvien8`; nếu AI xếp người khác đứng đầu thì đăng nhập người đó) → **Nghỉ phép** → xác nhận nhận thay → lịch cập nhật.
- [NV] Đăng nhập lại `nhanvien1` → **Nghỉ phép** → gửi đơn cho ca chiều Thứ Bảy 19/12, lý do "Trùng lịch thi cuối kỳ". [QL] thấy đơn mới (để nguyên, hoặc từ chối kèm lý do).

### Bước 4 (2 phút) – Ca trực mở và khóa lạc quan
- [QL] **Ca trực mở** → duyệt người đăng ký ca sáng Chủ nhật.
- [NV] `nhanvien1` → **Ca trực mở** → **Nhận ca** tối Chủ nhật.
- [QL] Duyệt đăng ký của Minh Anh.
- Muốn trình diễn khóa lạc quan: tạo một ca mở mới, [QL] mở form sửa và **chưa lưu**, [NV] nhận ca đó, [QL] bấm lưu → hệ thống báo dữ liệu đã thay đổi, không ghi đè.

### Bước 5 (1 phút) – Đổi ca
- [NV] `nhanvien1` → **Đổi ca** → lời mời từ Nguyễn Hoài Chi → **Đồng ý đổi ca**.
- [QL] **Đổi ca** → **Phê duyệt & cập nhật lịch** cho hai yêu cầu.

### Bước 6 (2 phút) – Chấm công GPS kèm ảnh
Chọn tài khoản theo giờ demo (check-in mở trước giờ vào ca 15 phút):

| Giờ demo | Tài khoản | Ca hôm nay |
|---|---|---|
| 05:45 – 11:44 | `nhanvien4` | Sáng 06–12 |
| 11:45 – 16:44 | `nhanvien1` | Chiều 12–17 |
| 16:45 – 22:00 | `nhanvien11` | Tối 17–22 |

- [NV] **Chấm công** → chụp ảnh → check-in. Vào sau giờ bắt đầu ca sẽ được ghi **đi trễ**, hãy nói trước điều này.
- [QL] **Chấm công**: thấy lượt vừa check-in, ảnh, khoảng cách, sai số GPS.
- Ảnh chỉ có ở lượt check-in thật khi demo; dữ liệu lịch sử không kèm ảnh.

### Bước 7 (1 phút) – Giải trình và đối soát
- [NV] `nhanvien1` → **Chấm công** → ca tối 16/12 thiếu check-out → **Gửi giải trình**.
- [QL] **Chấm công** → **Xem giải trình** → **Duyệt và áp dụng**.
- [QL] Chỉ chức năng **Đánh dấu gian lận** (ca bị tính vắng, có thể hủy).

### Bước 8 (1 phút) – Lương và báo cáo
- [QL] **Tính lương** → tháng 11: đã chốt, có người chốt và thời gian, không sửa được. Tháng 12: đang tính theo công thực tế, gồm giờ lễ và thưởng ca mở.
- [QL] **Báo cáo** → chọn loại báo cáo, khoảng ngày từ 01/11 đến 30/11 → xuất file Excel.
- Không bấm chốt lương tháng 12: kỳ chưa kết thúc nên hệ thống từ chối.

### Bước 9 (1–2 phút) – Trợ lý AI
- [QL] **Trợ lý AI**, hỏi lần lượt:
  1. "Hôm nay ai làm ca nào?"
  2. "Tuần trước ai đi trễ?"
  3. "Tổng kết tình hình tháng 10"
  4. "So sánh tháng 10 với tháng 11"
  5. "Hiện có việc gì đang chờ tôi xử lý?"
- Điểm nhấn: trợ lý chỉ đọc dữ liệu, không tự sửa; câu hỏi lương và câu ngoài phạm vi bị từ chối.

### Kết (30 giây)
Tóm lại vòng khép kín: lịch rảnh → xếp lịch tự động → công bố → xử lý biến động → chấm công → lương → báo cáo.

## 5. Phòng sự cố

| Sự cố | Xử lý |
|---|---|
| Tạo lịch báo lỗi | Kiểm tra cửa sổ **SS Xep lich 8010** còn chạy, mở http://127.0.0.1:8010/docs |
| Trợ lý AI chậm hoặc hết hạn mức | Hỏi lại câu ngắn trong danh sách trên; nếu vẫn lỗi, chiếu video |
| Check-in bị từ chối vì vị trí | Dùng đường dẫn `?gps=store` |
| Lỡ bấm sai, dữ liệu lệch kịch bản | Chạy lại `chuyen-db.ps1 demo` (dưới 1 phút) rồi đăng nhập lại |
| Máy hỏng | Chuyển sang laptop thứ hai đã nạp cùng file SQL |

## 6. Các file SQL

Thư mục `Be_tao_lich/database/demo/sql/`:

| File | Nội dung |
|---|---|
| `DEMO_DAY_DU.sql` | **Bản đầy đủ**, nạp một file là đủ (dùng cho ngày bảo vệ) |
| `00_cau_truc.sql` | Cấu trúc bảng (xóa và tạo lại) |
| `01_du_lieu_goc.sql` | Tài khoản, nhân viên, vai trò, ca mẫu, ràng buộc |
| `02_thang_08.sql` … `06_thang_12.sql` | Dữ liệu từng tháng; tuần cuối tháng 7 nằm trong tháng 8 |

Nạp từng phần phải theo thứ tự 00 → 06. Nạp tới giữa chừng thì web chỉ có dữ liệu tới tháng đó.

- Bằng script: `C:\php83\php.exe database\demo\nap.php` (chạy trong `Be_tao_lich`, luôn nạp vào `smart_scheduling_demo`).
- Bằng MySQL Workbench: tạo database trống, chọn nó làm mặc định rồi chạy file. **File xóa bảng trong database đang chọn**, tuyệt đối không chọn `smart_scheduling`.

## 7. Tập trước ngày 17/12

Hệ thống dùng giờ thật của máy, nên dữ liệu 17/12 chỉ khớp đúng vào ngày 17/12. Để tập vào ngày khác (Thứ Hai đến Thứ Năm), sinh dữ liệu theo ngày đó, mất khoảng 6–7 phút:

```
powershell -ExecutionPolicy Bypass -File scripts\tao-lai-du-lieu-demo.ps1 -Ngay 2026-12-07
cd Be_tao_lich
C:\php83\php.exe database\demo\nap.php sql_tap\DEMO_DAY_DU.sql
```

Muốn backend trỏ sang database demo khi tập: chạy `chuyen-db.ps1 demo` **trước**, rồi nạp `sql_tap` như trên (vì `chuyen-db.ps1 demo` luôn nạp bản 17/12). Bản tập nằm ở `sql_tap/`, không ghi đè bản chính thức. Khi tập, ngày tháng và vài tên người trong kịch bản sẽ khác bảng ở mục 2.
