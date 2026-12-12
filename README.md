
# Smart Scheduling

Hệ thống xếp lịch và quản lý ca làm việc cho cửa hàng bán lẻ / F&B: tự động xếp lịch tuần bằng **Google OR-Tools**, chấm công **GPS + ảnh**, đổi ca, ca trực mở, nghỉ phép, tính lương, báo cáo, và **trợ lý AI (Gemini)** cho quản lý.

- **Hai cổng riêng**: Quản lý (`/manager/...`) và Nhân viên (`/employees/...`).
- **Dữ liệu thật**: toàn bộ giao diện đọc/ghi qua API Laravel và MySQL/MariaDB.

---

## Mục lục

1. [Kiến trúc](#kiến-trúc)
2. [Tính năng](#tính-năng)
3. [Yêu cầu môi trường](#yêu-cầu-môi-trường)
4. [Cài đặt](#cài-đặt)
5. [Chạy hệ thống](#chạy-hệ-thống) (chạy nhanh, Docker, Firebase, [Deploy VPS + GitHub Actions](#deploy-vps-bằng-github-actions))
6. [Cấu hình (.env)](#cấu-hình-env)
7. [Email, queue và AI](#email-queue-và-ai)
8. [Bảo mật và phiên đăng nhập](#bảo-mật-và-phiên-đăng-nhập)
9. [Kiểm thử](#kiểm-thử)
10. [Cấu trúc thư mục](#cấu-trúc-thư-mục)
11. [Lỗi thường gặp](#lỗi-thường-gặp)

---

## Kiến trúc

```
Trình duyệt (React, Vite)  :5173
        │  HTTPS/JSON (Sanctum token, hết hạn sau 3 giờ)
        ▼
Backend Laravel  :8000 (hoặc cổng bạn chọn) ──── MySQL / MariaDB (smart_scheduling)
   │        │         │
   │        │         └── queue worker  ──► gửi email (SMTP)
   │        └── HTTP ──► scheduling-service  :8010  (FastAPI + OR-Tools CP-SAT)
   │                       (không chạy được thì tự dùng: python main.py --solve)
   └── HTTP ──► ai-service  :8003  (FastAPI + Gemini)
                  /rank-replacements  gợi ý người thay ca
                  /analyze, /agent-step  trợ lý AI cho quản lý
```

| Thành phần                    | Thư mục               | Công nghệ                                        | Cổng mặc định |
| ------------------------------- | ----------------------- | -------------------------------------------------- | ----------------- |
| Giao diện                      | `smart-scheduling/`   | React 19, Vite, Tailwind 4, FullCalendar, Recharts | 5173              |
| Backend API                     | `Be_tao_lich/`        | Laravel 12, PHP ≥ 8.2, Sanctum                    | 8000              |
| Dịch vụ xếp lịch            | `scheduling-service/` | Python, FastAPI, OR-Tools                          | 8010              |
| Dịch vụ AI                    | `ai-service/`         | Python, FastAPI, Gemini                            | 8003              |
| Chatbot độc lập (chưa nối) | `chatbot/`            | Python, FastAPI                                    | 8004              |

Nguyên tắc: **mô hình AI không bao giờ đọc database**. Backend tự truy vấn số liệu thật, lọc dữ liệu nhạy cảm (lương, mật khẩu, số điện thoại...) rồi mới gửi cho `ai-service`. Khóa Gemini nằm ở `ai-service` và `.env` backend, không ra trình duyệt.

---

## Tính năng

### Quản lý

- **Tổng quan**: giờ làm, chi phí lương, tỷ lệ đi trễ / vắng, lấp đầy ca, ca thiếu người, lịch tuần.
- **Ca & ràng buộc**: ca mẫu, danh mục vai trò, ràng buộc xếp lịch, cấu hình chung (hạn chốt đăng ký giờ rảnh, ân hạn chấm công, ngày lễ và hệ số lương).
- **Tạo lịch tự động**: nhu cầu nhân sự theo từng ca và **từng vai trò** (vai trò mới thêm tự xuất hiện), chạy OR-Tools, chỉnh tay, công bố lịch.
- **Khả năng làm việc**, **Đổi ca**, **Ca trực mở** (chặn tạo trùng, mở từ ca thiếu hoặc từ đơn nghỉ; **khóa lạc quan** bằng cột `version`, ghi đè dữ liệu cũ bị từ chối với HTTP 409; chỉ duyệt hoặc từ chối được đăng ký đang chờ).
- **Đơn xin nghỉ**: duyệt / từ chối, tạo đơn hộ nhân viên, nút "Gợi ý người thay bằng AI".
- **Quản lý nhân viên**: hồ sơ, ảnh đại diện, cấp tài khoản, đặt lại mật khẩu (gửi qua email). Ngày sinh hợp lệ từ 15 đến 120 tuổi.
- **Chấm công & Giờ làm**, **Tính lương** (giờ thường, ngày lễ, thưởng ca mở, chốt kỳ), **Báo cáo** (xuất Excel).
- **Trợ lý AI**: hỏi tự do về lịch, nhân sự, nghỉ phép, chấm công; AI tự chọn công cụ dữ liệu cần dùng; hỏi được cả số liệu quá khứ ("tuần trước nữa", "tháng 9", so sánh hai kỳ).
- **Hồ sơ cá nhân**, **Thông báo** (cài đặt email riêng cho quản lý), tìm kiếm trong trang kiểu Ctrl+F.

### Nhân viên

- Lịch của tôi, **đăng ký giờ rảnh**, **đổi ca** (hai bước), **ca trực mở** (không nhận trùng giờ), **xin nghỉ** (chỉ ca chính thức chưa bắt đầu), nhận thay ca.
- **Chấm công GPS + ảnh**: so vị trí với cửa hàng (Haversine, bán kính, độ chính xác, tuổi vị trí), biên nhận qua email.
- Hồ sơ: đổi ảnh, số điện thoại, địa chỉ, mật khẩu; **đổi email cần bấm liên kết xác nhận gửi tới email hiện tại**.
- Thông báo và cài đặt email theo từng loại.

---

## Yêu cầu môi trường

- **PHP ≥ 8.2** (có `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`), **Composer ≥ 2.2**.
- **MySQL ≥ 8.0** hoặc **MariaDB ≥ 10.4**.
- **Python ≥ 3.10**.
- **Node.js ≥ 18** (khuyến nghị 20 LTS).
- Tài khoản **Gemini API** (khóa `GEMINI_API_KEY`) nếu dùng AI, và tài khoản **SMTP** (ví dụ Gmail + mật khẩu ứng dụng) nếu gửi email.

> Trên Windows, nhớ dùng đúng bản PHP ≥ 8.2 (ví dụ `C:\php83\php.exe`); bản PHP cũ hơn sẽ không chạy được `artisan`.

---

## Cài đặt

### 1. Cơ sở dữ liệu

```sql
CREATE DATABASE smart_scheduling CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Nhập dữ liệu mẫu (có sẵn tài khoản, lịch, ca):

```powershell
mysql -u root smart_scheduling < database/smart_scheduling_19_11.sql
```

Hoặc tạo bảng và dữ liệu khởi tạo bằng Laravel: `php artisan migrate --seed`.

### 2. Backend Laravel

```powershell
cd Be_tao_lich
composer install
copy .env.example .env
php artisan key:generate
```

Sửa `.env` (xem [Cấu hình](#cấu-hình-env)), sau đó nếu chưa nhập dump thì chạy `php artisan migrate --seed`.

### 3. Dịch vụ xếp lịch (OR-Tools)

```powershell
cd scheduling-service
python -m venv venv
.\venv\Scripts\activate
pip install -r requirements.txt
```

### 4. Dịch vụ AI

```powershell
cd ai-service
pip install -r requirements.txt
copy .env.example .env     # điền GEMINI_API_KEY, AI_SERVICE_KEY
```

### 5. Giao diện

```powershell
cd smart-scheduling
npm install
```

Tạo/kiểm tra `smart-scheduling/.env`:

```
VITE_API_URL=http://localhost:8000/api
```

---

## Chạy hệ thống

Có bốn cách, tùy mục đích:

| Cách | Địa chỉ | Dữ liệu | Cần gì |
|---|---|---|---|
| Chạy nhanh trên Windows | http://localhost:5173 | MySQL trên máy | Đã làm xong phần [Cài đặt](#cài-đặt) |
| Docker | http://localhost:8080 | Bộ dữ liệu kiểm thử, tách riêng | Docker Desktop |
| Firebase + đường hầm | `https://<project-id>.web.app` | Như Docker | Docker, Firebase CLI, `cloudflared` |
| VPS + GitHub Actions | `http://<IP-VPS>:8088` (cổng tự chọn) | MySQL trên VPS (DB riêng) | VPS Windows self-hosted (cùng Klear), PM2 — **không Docker** |

### Chạy nhanh trên Windows

Bật MySQL, rồi bấm đúp [chay-demo.cmd](chay-demo.cmd) (PowerShell: `.\chay-demo.cmd`). Script mở backend, dịch vụ xếp lịch, dịch vụ AI và giao diện, mỗi dịch vụ một cửa sổ; đóng cửa sổ để tắt.

- `chay-demo.cmd` chạy cả queue worker. Nếu `.env` đang `MAIL_MAILER=smtp` thì **email thật được gửi**, kể cả thư đang chờ trong bảng `jobs`.
- `chay-demo.cmd khong-queue` không chạy queue worker: email nằm chờ trong bảng `jobs`.

Script dùng đường dẫn `C:\php83\php.exe` (qua `serve-multi.mjs`) và `scheduling-service\venv`.

### Chạy bằng Docker

```powershell
docker compose up -d --build     # http://localhost:8080
docker compose down              # tắt, giữ dữ liệu
docker compose down -v           # tắt và XÓA dữ liệu trong Docker
```

Database nằm trong Docker, nạp từ `Be_tao_lich/database/smart_scheduling_test_full.sql` ("hôm nay" của bộ dữ liệu là 25/11/2026). Email chỉ ghi log. Khóa Gemini đọc từ `ai-service/.env` lúc chạy, không đóng vào image.

### Đưa lên Firebase Hosting (demo công khai)

Chỉ **giao diện** nằm trên Firebase; backend là bản Docker trên máy bạn, mở qua đường hầm Cloudflare. Máy phải bật thì người khác mới đăng nhập được.

```powershell
npm install -g firebase-tools; firebase login      # làm một lần
docker compose up -d
powershell -ExecutionPolicy Bypass -File .\scripts\dua-len-firebase.ps1 -Project <project-id>
```

**Đổi mật khẩu mặc định trước khi công khai** (chỉ dùng chữ không dấu, số và `@`):

```powershell
docker compose exec backend php artisan tinker --execute="DB::table('tai_khoans')->update(['mat_khau'=>Hash::make('MatKhauCuaBan')]);"
```

- Link backend đổi sau mỗi lần chạy script, nên khởi động lại máy thì chạy lại.
- Script tự lấy cổng web Docker từ `docker compose`, nên dùng đúng cả khi `WEB_PORT` khác mặc định.
- Script kiểm tra đường hầm truy cập được trước khi build và deploy; nếu Cloudflare giới hạn quick tunnel (HTTP 429), chờ rồi thử lại.
- Đóng đường hầm bằng lệnh `Stop-Process -Id <PID>` được script in ra.
- Không đưa dữ liệu nhân viên thật lên bản công khai.

### Deploy VPS bằng GitHub Actions

VPS **Windows** (cùng máy Klear nhưng **tách biệt**): runner **mới** + label `smart-scheduling`, thư mục `C:\smart-scheduling`, cổng riêng (vd `8088`), process PM2 `ss-*`. **Không Docker**, không SSH, không đụng process/PM2/IIS Klear.

**Checklist đầy đủ từng bước:** [`docs/VPS_CHECKLIST.md`](docs/VPS_CHECKLIST.md)

Tóm tắt:

| Thứ | Giá trị |
|-----|---------|
| Runner | `C:\actions-runner-smart-scheduling` + label `smart-scheduling` |
| App | `C:\smart-scheduling` |
| Workflow | `runs-on: [self-hosted, Windows, smart-scheduling]` |
| Runtime | PHP + Node + Python + MySQL + PM2 (`ecosystem.config.cjs`) |
| Deploy tay | [`scripts/deploy-vps.ps1`](scripts/deploy-vps.ps1) |

```powershell
# Một lần trên VPS (chi tiết trong checklist)
mkdir C:\smart-scheduling -Force
# Đăng ký runner MỚI với --labels smart-scheduling (đừng dùng runner Klear)
# Tạo .env (WEB_PORT=8088) + Be_tao_lich\.env (DB smart_scheduling)
# CREATE DATABASE smart_scheduling ...
New-NetFirewallRule -DisplayName "Smart Scheduling Web 8088" -Direction Inbound -Protocol TCP -LocalPort 8088 -Action Allow
powershell -ExecutionPolicy Bypass -File .\scripts\deploy-vps.ps1
```

Push `main` hoặc **Actions → Deploy VPS → Run workflow**. Chỉ `pm2 stop/delete` tên `ss-*` — **không** `pm2 kill`.

### Chạy thủ công từng dịch vụ

Mở **mỗi lệnh ở một cửa sổ riêng**:

```powershell
# 1. Backend (PHP >= 8.2) - nhiều tiến trình PHP, cổng 8000 (hoặc bấm đúp chay-backend.bat)
cd Be_tao_lich
node serve-multi.mjs            # tùy chọn: $env:WORKERS=8; $env:PORT=8000

# 2. Gửi email nền (bắt buộc để email thật sự được gửi)
cd Be_tao_lich
php artisan queue:work          # hoặc bấm đúp chay-queue.bat

# 3. Dịch vụ xếp lịch (tùy chọn, không chạy thì backend tự dùng chế độ dòng lệnh)
cd scheduling-service
python main.py                  # http://127.0.0.1:8010/docs

# 4. Dịch vụ AI (cần cho gợi ý người thay ca và Trợ lý AI)
cd ai-service
python -m app.main              # http://127.0.0.1:8003/health

# 5. Giao diện
cd smart-scheduling
npm run dev                     # http://localhost:5173
```

### Hiệu năng backend (đọc trước khi chạy)

- **Không dùng `php artisan serve`**: lệnh này chỉ có 1 tiến trình, xử lý từng request một. Một câu hỏi Trợ lý AI (10-40 giây) sẽ làm treo cả web. Trên Windows `PHP_CLI_SERVER_WORKERS` không có tác dụng (PHP không hỗ trợ fork), vì vậy dùng `serve-multi.mjs`: chạy nhiều tiến trình `php -S` và chia request cho tiến trình rảnh nhất.
- **Bật OPcache** trong `php.ini` của PHP 8.3 (bỏ dấu `;` trước các dòng):

  ```ini
  zend_extension=opcache
  opcache.enable=1
  opcache.enable_cli=1
  opcache.memory_consumption=256
  opcache.max_accelerated_files=20000
  opcache.validate_timestamps=1
  realpath_cache_size=4096k
  ```

  Không có OPcache, mỗi request mất thêm khoảng 150 ms chỉ để nạp mã Laravel.
- **Cache cấu hình và route** (chạy trong `Be_tao_lich`):

  ```powershell
  php artisan config:cache
  php artisan route:cache
  composer dump-autoload -o
  ```

  > Sau khi **sửa `.env`**, **thêm/sửa route** hoặc **sửa file trong `config/`**, phải chạy lại `php artisan config:cache` và `php artisan route:cache` (hoặc `php artisan optimize:clear` để tắt cache khi đang phát triển), nếu không thay đổi sẽ không có hiệu lực. Chạy `php artisan optimize:clear` trước `php artisan test`.
  > Code trong `app/` không được gọi `env()` trực tiếp (sau `config:cache` hàm này trả về `null`); khai báo trong `config/services.php` rồi dùng `config('services....')`.

Cổng bị chiếm: tắt tiến trình đang giữ cổng, ví dụ
`Get-NetTCPConnection -LocalPort 8003 | ForEach-Object { Stop-Process -Id $_.OwningProcess -Force }`.
Đổi cổng dịch vụ xếp lịch bằng `SCHEDULING_PORT`, dịch vụ AI bằng `AI_PORT` (nhớ sửa URL tương ứng trong `.env` backend).

Điện thoại: camera và định vị cần **HTTPS**; dùng tunnel (ví dụ `cloudflared`) cho cả giao diện và backend, hoặc thêm `?gps=store` để thử chấm công không cần GPS thật (chỉ dùng để demo).

### Chạy giả lập (demo)

Giao diện có sẵn cờ giả lập giờ và vị trí, lưu trong `localStorage` của trình duyệt (chỉ ảnh hưởng giao diện, không đổi giờ máy chủ):

| Cách bật                                      | Tác dụng                                                                                                                                          |
| ----------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| `http://localhost:5173/?now=2026-10-31T11:50` | Giả lập "bây giờ" là thời điểm này (định dạng `YYYY-MM-DDTHH:mm`), dùng để thử chấm công, ca đang diễn ra, hạn đăng ký ca |
| `http://localhost:5173/?gps=store`            | Chấm công không cần GPS thật (coi như đang ở cửa hàng)                                                                                    |
| Kết hợp                                       | `http://localhost:5173/?now=2026-10-31T11:50&gps=store`                                                                                           |

Tắt giả lập: mở DevTools → Console, chạy `localStorage.removeItem("SMART_SCHEDULING_DEMO_NOW"); localStorage.removeItem("SMART_SCHEDULING_DEMO_GPS"); location.reload()`. Hàm `resetDemo()` trong `smart-scheduling/src/services/demoService.js` xóa phiên đăng nhập và tải lại trang.

**Thử trên điện thoại (HTTPS):** bật Backend ở cổng 8000, rồi chạy tại thư mục gốc:

```powershell
.\scripts\thu-tren-dien-thoai.ps1
```

Script mở đường hầm `cloudflared` cho cả giao diện và backend, in ra link `https://...trycloudflare.com` để mở trên điện thoại (cần cài `cloudflared`). Dừng bằng cách đóng các cửa sổ vừa mở hoặc Ctrl+C. Link này truy cập được từ Internet, **xong việc nhớ tắt**.

**Script tự động hóa trình duyệt (`smart-scheduling/scripts/`):** chạy từ thư mục `smart-scheduling`, cần giao diện (`:5173`) và backend đang chạy, cài Google Chrome tại `C:\Program Files\Google\Chrome\Application\chrome.exe` (đổi `CHROME_PATH` trong script nếu khác).

- `node scripts/smoke-pages.js`: duyệt toàn bộ trang và chụp ảnh baseline vào `scripts/baseline/`.
- `node scripts/capture_verification_screenshots.js`: chụp ảnh minh chứng chấm công với `?now=...&gps=store`. Hằng `ARTIFACT_DIR` trong file đang trỏ tới thư mục của máy khác, hãy sửa trước khi chạy.

---

## Cấu hình (.env)

VPS native: copy [`.env.example`](.env.example) thành `.env` ở **thư mục gốc** (`WEB_PORT`, `APP_URL`, `PHP_BINARY`) và cấu hình `Be_tao_lich/.env` (MySQL DB riêng). Không commit file `.env`.

`Be_tao_lich/.env` (các khóa quan trọng khi chạy không Docker):

| Khóa                                                            | Ý nghĩa                                                                                                                             |
| ---------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------- |
| `DB_*`                                                         | Kết nối MySQL/MariaDB (`smart_scheduling`)                                                                                        |
| `APP_TIMEZONE`                                                 | Múi giờ (mặc định `Asia/Ho_Chi_Minh`)                                                                                          |
| `SANCTUM_EXPIRATION`                                           | Thời hạn đăng nhập, phút (mặc định 180 = 3 giờ)                                                                             |
| `MAIL_*`                                                       | SMTP gửi email                                                                                                                       |
| `QUEUE_CONNECTION`                                             | `database` (cần chạy `queue:work`) hoặc `sync` (gửi ngay, chậm hơn)                                                       |
| `FRONTEND_URL`                                                 | Địa chỉ giao diện, dùng trong liên kết email                                                                                   |
| `PYTHON_SCHEDULING_URL`                                        | Dịch vụ xếp lịch, mặc định `http://127.0.0.1:8010/api/v1/xep-lich`                                                           |
| `AI_SERVICE_URL`, `AI_SERVICE_KEY`                           | Kết nối `ai-service` (khóa phải khớp với `ai-service/.env`); để trống `AI_SERVICE_URL` thì backend gọi thẳng Gemini |
| `GEMINI_API_KEY`, `GEMINI_MODEL`, `GEMINI_MODEL_FALLBACKS` | Khóa và mô hình dự phòng khi gọi trực tiếp                                                                                   |
| `CACHE_STORE`                                                  | Dùng `database` hoặc `file` (mã quên mật khẩu, liên kết đổi email lưu trong cache)                                     |
| `AI_SERVICE_TIMEOUT`, `AI_AGENT_BUDGET`, `AI_AGENT_MAX_STEPS`, `AI_TOOL_RESULT_MAX_CHARS` | Trợ lý AI: chờ mỗi lần gọi (mặc định 30s), tổng thời gian một câu hỏi (40s, hết thì trả lời bằng dữ liệu nội bộ), số vòng gọi mô hình (3), độ dài kết quả mỗi công cụ (6000 ký tự) |
| `AI_ANSWER_CACHE_TTL` | Lưu câu trả lời AI trong 180 giây: hỏi lại y hệt thì trả lời ngay (0 = tắt). Câu chào hỏi, cảm ơn, "bạn là ai", "bạn làm được gì" luôn được trả lời ngay, không gọi AI |

`ai-service/.env`: `AI_SERVICE_KEY`, `GEMINI_API_KEY`, `AI_MODEL` (mặc định `gemini-3.1-flash-lite`), `AI_MODEL_FALLBACKS`, `AI_PORT`, `AI_TIMEOUT` (tổng thời gian một lần hỏi mô hình, mặc định 25s, phải nhỏ hơn `AI_SERVICE_TIMEOUT`), `AI_THINKING_LEVEL` (mặc định `low` để trả lời nhanh).

Vị trí cửa hàng và bán kính chấm công nằm trong bảng `rang_buoc` (`GENERAL_SETTINGS`). Dùng `Be_tao_lich/database/sql/update_store_gps.sql` để cập nhật toạ độ cửa hàng.

---

## Email, queue và AI

- **Email qua hàng đợi**: thông báo, biên nhận chấm công, mật khẩu tạm, mã quên mật khẩu đều được xếp hàng, thử lại tối đa 3 lần. Nếu **không chạy `queue:work` thì email không được gửi** (chúng nằm chờ trong bảng `jobs`). Thư lỗi hẳn vào bảng `failed_jobs`.
- **Cách chạy queue worker** (giữ cửa sổ chạy suốt khi dùng hệ thống):

  ```bash
  cd Be_tao_lich
  php artisan migrate                      # lần đầu: tạo bảng jobs, failed_jobs, cache
  php artisan queue:work --tries=3         # hoặc bấm đúp chay-queue.bat (Windows)
  ```

  - Cần `QUEUE_CONNECTION=database` trong `.env`; đặt `sync` nếu muốn gửi ngay không cần worker (chậm hơn, chỉ nên dùng khi thử).
  - Sửa code hoặc `.env` xong phải khởi động lại worker (hoặc chạy `php artisan queue:restart`) vì worker giữ code cũ trong bộ nhớ.
  - Xem và gửi lại thư lỗi: `php artisan queue:failed`, `php artisan queue:retry all`.
  - Dùng PHP ≥ 8.2 (ví dụ `C:\php83\php.exe artisan queue:work`). Môi trường thật nên để worker chạy dưới Supervisor hoặc Task Scheduler để tự khởi động lại.
- **Bộ lập lịch (scheduler) cho tác vụ tự động**: ngoài queue, cần chạy thêm một tiến trình lập lịch thì các việc sau mới tự chạy:

  ```bash
  cd Be_tao_lich
  php artisan schedule:work               # chạy liên tục (dev); hoặc cron mỗi phút: * * * * * php artisan schedule:run
  ```

  Trên Windows có thể tạo Task Scheduler chạy `php artisan schedule:run` mỗi phút. Các tác vụ gồm: `ca-trong:dong-qua-han` (tự đóng ca trực mở quá hạn), `yeu-cau:het-han` (đơn xin nghỉ / yêu cầu đổi ca chưa xử lý mà ca đã bắt đầu thì chuyển sang **Hết hạn**, hủy lời mời thay ca còn treo và báo cho người liên quan), `nhac-viec:gui` (nhắc việc), `cham-cong:xoa-anh-cu` (dọn ảnh chấm công cũ). Có thể chạy tay: `php artisan yeu-cau:het-han`. Không chạy scheduler thì các đơn quá hạn nằm nguyên trạng thái chờ.
- **Đơn quá hạn**: khi ca làm việc đã bắt đầu, hệ thống không cho duyệt đơn xin nghỉ, gửi đề nghị thay ca, nhận thay ca hay tạo ca trực mở cho ca đó, và không cho duyệt yêu cầu đổi ca.
- **Cài đặt thông báo**: mỗi vai trò có danh mục riêng (trang Thông báo → *Cài đặt thông báo*). Tắt một loại thì **không gửi email** loại đó, nhưng thông báo trong ứng dụng vẫn hiện. Email bảo mật (mật khẩu, mã xác nhận, đổi email) luôn gửi.
- **Quên mật khẩu**: nhập email → nhận mã 6 số → nhập mã → đặt mật khẩu mới (nhập 2 lần). Tài khoản mới và tài khoản được đặt lại nhận **mật khẩu tạm qua email** và bắt buộc đổi ở lần đăng nhập đầu.
- **AI**: gợi ý người thay ca chỉ chạy khi quản lý bấm nút; Trợ lý AI gọi công cụ dữ liệu chỉ đọc. Mô hình tự chuyển sang mô hình dự phòng khi quá tải.

---

## Bảo mật và phiên đăng nhập

- Đăng nhập hết hạn sau **3 giờ** (backend từ chối token quá hạn, giao diện tự đăng xuất).
- **Một tài khoản chỉ có một phiên**: đăng nhập mới sẽ thu hồi toàn bộ token cũ. Thiết bị/tab cũ nhận lỗi 401 với `code: SESSION_REPLACED` và được chuyển về `/login?replaced=1` kèm thông báo "đã đăng nhập ở nơi khác" (hết hạn thường dùng `/login?expired=1`). Việc đánh dấu token bị thay thế lưu trong cache 24 giờ, nên `CACHE_STORE` phải là `database`, `file` hoặc `redis` (không dùng `array`).
- Đăng xuất thu hồi token hiện tại; đổi mật khẩu thu hồi các phiên khác (giữ phiên đang dùng); quản lý khóa tài khoản thu hồi toàn bộ phiên.
- **Giới hạn đăng nhập sai**: sai mật khẩu 5 lần thì tạm khóa đăng nhập 15 phút theo cặp (tài khoản, IP), API trả HTTP 429. Đăng nhập đúng sẽ đặt lại bộ đếm.
- Nhiều tab trên cùng một trình duyệt: phiên lưu ở `sessionStorage` của từng tab; đăng xuất hoặc lỗi 401 ở một tab chỉ xóa phần `localStorage` ("Ghi nhớ đăng nhập") nếu token trùng với token của tab đó.
- Chưa có: xác thực bổ sung khi phiên đăng nhập bất thường.
- Chấm công kiểm tra khoảng cách GPS ở backend (không tin giao diện), kèm ảnh và độ chính xác vị trí.
- Quản lý chỉ thấy số liệu qua các API có phân quyền `role:MANAGER`; email bảo mật và dữ liệu nhạy cảm không đi qua AI.
- Mật khẩu tạm trong hàng đợi được mã hóa.

---

## Kiểm thử

> **Cảnh báo:** trước khi chạy test hoặc migration, kiểm tra đang trỏ tới database nào. `phpunit.xml` buộc test dùng SQLite trong bộ nhớ và file cấu hình cache riêng; **không bỏ các dòng này**, vì cấu hình đã cache có thể khiến test xóa database thật.

```powershell
# Backend (PHPUnit, SQLite trong bộ nhớ)
cd Be_tao_lich
C:\php83\php.exe -d extension=pdo_sqlite -d extension=sqlite3 -d extension=gd -d extension=zip vendor\bin\phpunit
C:\php83\php.exe -d extension=pdo_sqlite -d extension=sqlite3 vendor\bin\phpunit --filter OpenShift

# Giao diện
cd smart-scheduling
npm run lint
npm run build
npm test

# Dịch vụ AI
cd ai-service
pip install -r requirements-dev.txt
python -m pytest
```

**Test API bằng Postman:** collection và environment nằm trong `postman/`. Collection **ghi dữ liệu**, chỉ chạy với backend trỏ vào bản sao database.

Script SQL kiểm thử nằm trong `Be_tao_lich/database/sql/` (dữ liệu 2 tuần tới cho OR-Tools, đơn nghỉ và đổi ca, báo cáo và lương, dọn ca trực mở bị trùng).

---

## Cấu trúc thư mục

```
smart-scheduling/        Giao diện React
  src/pages/manager/       các trang quản lý
  src/pages/employees/     các trang nhân viên
  src/pages/login/         đăng nhập, quên mật khẩu, xác nhận đổi email
  src/services/            gọi API
Be_tao_lich/             Backend Laravel
  app/Http/Controllers/    API (QuanLy/, NhanVien/ theo vai trò)
  app/Services/            nghiệp vụ (xếp lịch, nghỉ phép, ca trực mở, chấm công, lương, AI, thông báo)
  app/Mail/                email (đưa vào hàng đợi)
  database/                migration, seeder, script SQL
  chay-queue.bat           chạy queue worker
scheduling-service/      FastAPI + OR-Tools
ai-service/              FastAPI + Gemini
chatbot/                 chatbot độc lập (chưa nối vào hệ thống)
postman/                 collection và environment test API
docker-compose.yml       chạy bằng Docker (local, tùy chọn)
docker-compose.prod.yml  override Docker prod (không dùng trên VPS native)
ecosystem.config.cjs     PM2 process ss-* trên VPS Windows
.github/workflows/       GitHub Actions (deploy VPS native)
chay-demo.cmd            bật nhanh các dịch vụ trên Windows (dev)
database/                dữ liệu mẫu (smart_scheduling_19_11.sql)
scripts/                 tiện ích + deploy-vps.ps1 + serve-web.mjs
```

---

## Lỗi thường gặp

| Triệu chứng                                                      | Cách xử lý                                                                                                           |
| ------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------- |
| `artisan` báo PHP version                                       | Dùng PHP ≥ 8.2 (ví dụ `C:\php83\php.exe artisan ...`)                                                             |
| Không nhận được email                                         | Chưa chạy `queue:work`; hoặc sai `MAIL_*` / mật khẩu ứng dụng Gmail; xem bảng `failed_jobs`               |
| `Address already in use` (cổng)                                 | Tắt tiến trình đang giữ cổng hoặc đổi cổng                                                                    |
| AI luôn báo "Quy tắc nội bộ"                                  | `ai-service` chưa chạy, sai `AI_SERVICE_KEY`, hoặc khóa Gemini lỗi; xem log `ai-service`                     |
| Mô hình Gemini báo 503                                          | Quá tải tạm thời; hệ thống tự thử mô hình dự phòng                                                          |
| Chấm công báo ngoài vùng                                      | Toạ độ cửa hàng trong `rang_buoc` chưa đúng, hoặc thiết bị định vị kém (cần độ chính xác ≤ 50 m) |
| Camera / định vị không chạy trên điện thoại               | Cần HTTPS (dùng tunnel)                                                                                               |
| Tạo lịch tự động lỗi                                         | Kiểm tra `scheduling-service` và `ortools`; không chạy dịch vụ thì backend dùng `python main.py --solve`  |
| Mã quên mật khẩu / liên kết đổi email không dùng được | `CACHE_STORE` phải là `database` hoặc `file`, không dùng `array`                                           |
| Trình duyệt vẫn hiện giao diện cũ                            | Tải lại cứng bằng Ctrl+Shift+R                                                                                      |

---

© 2026 Smart Scheduling. Dự án nghiên cứu và ứng dụng thực tiễn.
