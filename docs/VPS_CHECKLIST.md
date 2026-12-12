# Checklist triển khai Smart Scheduling trên VPS Windows

Mục tiêu: **runner mới + thư mục riêng + cổng riêng + PM2 process `ss-*`** — **không Docker**, không đụng app Klear (Money, Trip, …), PM2 Klear, IIS site hiện có.

---

## Không đụng (để yên)

| Thứ | Đường dẫn / tên |
|-----|------------------|
| API Klear | `C:\klear-*-api`, `C:\klear-*-api-dev` |
| Landing IIS | `C:\inetpub\wwwroot\klearmoney*` (và site Klear khác) |
| Runner cũ của Klear | thư mục `actions-runner` đang phục vụ repo Klear |
| PM2 Klear | `pm2 list` — **không** `pm2 stop/delete/restart` process không bắt đầu bằng `ss-` |
| Port 80 / 443 | IIS đang dùng |

Smart Scheduling chỉ dùng:

| Thứ | Giá trị đề xuất |
|-----|-----------------|
| Code deploy | `C:\smart-scheduling` |
| Runner mới | `C:\actions-runner-smart-scheduling` |
| Label runner | `smart-scheduling` (bắt buộc) |
| Cổng web công khai | `8088` (hoặc cổng trống khác, **không** 80) |
| PM2 | `ss-backend`, `ss-queue`, `ss-scheduler`, `ss-scheduling`, `ss-ai`, `ss-web` |
| MySQL DB | database **riêng** `smart_scheduling` (không dùng DB Klear) |

---

## A. Trên máy local (trước khi lên VPS)

- [ ] Repo đã có workflow `.github/workflows/deploy.yml` với `runs-on: [self-hosted, Windows, smart-scheduling]`
- [ ] `git` remote GitHub / push nhánh `main` (kể cả file deploy)
- [ ] Biết IP public của VPS

---

## B. VPS — Runtime (một lần, **không Docker**)

Cần sẵn (nhiều thứ máy Klear đã có):

| Tool | Ghi chú |
|------|---------|
| **PHP ≥ 8.2** | Ví dụ `C:\php83\php.exe` + extension `pdo_mysql`, `mbstring`, `openssl`, `fileinfo` |
| **Composer** | Trong PATH của user chạy runner |
| **Node.js 20+** + npm | Trong PATH |
| **Python 3.10+** | Trong PATH (`python -m venv`) |
| **MySQL** | Đang chạy trên máy (cổng 3306) — tạo DB riêng |
| **PM2** | `npm i -g pm2` (cùng user runner). Máy đã có PM2 cho Klear thì dùng chung **daemon**, chỉ thêm process `ss-*` |

Kiểm tra (PowerShell, **cùng user** sẽ chạy runner):

```powershell
C:\php83\php.exe -v
composer -V
node -v
npm -v
python --version
pm2 -v
# MySQL listening
Get-NetTCPConnection -LocalPort 3306 -State Listen -ErrorAction SilentlyContinue
```

- [ ] Tất cả lệnh trên OK
- [ ] **Không** cài Docker Desktop

### B1. MySQL — database riêng

```sql
CREATE DATABASE smart_scheduling CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
-- User riêng (khuyến nghị) hoặc dùng root local nếu đang dùng vậy cho Klear — miễn DB name khác
```

Nạp dump lần đầu (chọn một):

```powershell
# Ví dụ dump đầy đủ trong repo
mysql -u root -p smart_scheduling < C:\smart-scheduling\Be_tao_lich\database\smart_scheduling_test_full.sql
```

Hoặc để trống DB rồi để `deploy-vps.ps1` chạy `php artisan migrate --force` (+ seed tay nếu cần).

- [ ] DB `smart_scheduling` tồn tại, **không** ghi vào DB Klear

---

## C. VPS — Runner GitHub **mới** (không dùng chung runner Klear)

### C1. Tạo token / config trên GitHub

1. Mở repo Smart Scheduling trên GitHub  
2. **Settings → Actions → Runners → New self-hosted runner**  
3. Chọn **Windows** → **x64**  
4. Copy các lệnh GitHub hiện ra (URL + token chỉ dùng một lần)

> Đăng ký runner vào **đúng repo này** (không đăng ký org-wide nếu muốn tách hẳn khỏi Klear).

### C2. Cài runner vào thư mục riêng

PowerShell **Run as Administrator** (hoặc user ổn định trên VPS):

```powershell
# Thư mục RIÊNG — đừng cài đè vào actions-runner của Klear
mkdir C:\actions-runner-smart-scheduling -Force
cd C:\actions-runner-smart-scheduling

# Tải + giải nén theo hướng dẫn GitHub (New self-hosted runner)
```

Cấu hình (dán lệnh từ GitHub, **thêm label**):

```powershell
.\config.cmd --url https://github.com/<USER_HOAC_ORG>/<REPO_SMART_SCHEDULING> --token <TOKEN_TU_GITHUB> --name smart-scheduling-vps --labels smart-scheduling --work _work --unattended
```

- [ ] `--name` khác runner Klear (vd `smart-scheduling-vps`)
- [ ] `--labels smart-scheduling` (workflow chỉ nhận label này)
- [ ] **Không** gõ nhầm URL repo Klear

Cài service Windows (chạy nền, không cần mở cửa sổ):

```powershell
.\svc.cmd install
.\svc.cmd start
```

- [ ] GitHub → Settings → Actions → Runners: thấy runner **Idle** / Online, có label `smart-scheduling`

### C3. PATH cho PHP / Node / Composer / PM2

User **chạy service runner** phải gọi được các lệnh trên.

```powershell
# Kiểm tra (cùng user với service)
php -v   # hoặc C:\php83\php.exe -v
node -v
composer -V
pm2 -v
```

Nếu service không thấy PATH: đăng nhập user đó, sửa System/User PATH, rồi:

```powershell
cd C:\actions-runner-smart-scheduling
.\svc.cmd stop
.\svc.cmd start
```

- [ ] PATH OK với user runner

---

## D. VPS — Thư mục app + `.env` (một lần)

```powershell
mkdir C:\smart-scheduling -Force
```

Sau khi có code (clone tay hoặc 1 lần Actions sync), tạo **hai** file env:

### D1. `C:\smart-scheduling\.env` (gateway / deploy)

```powershell
cd C:\smart-scheduling
copy .env.example .env
notepad .env
```

```env
WEB_PORT=8088
APP_URL=http://<IP-VPS>:8088
PHP_BINARY=C:\php83\php.exe
```

### D2. `C:\smart-scheduling\Be_tao_lich\.env` (Laravel)

```powershell
copy Be_tao_lich\.env.example Be_tao_lich\.env
notepad Be_tao_lich\.env
```

Điền tối thiểu:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=http://<IP-VPS>:8088
FRONTEND_URL=http://<IP-VPS>:8088
APP_KEY=   # php artisan key:generate nếu trống

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=smart_scheduling
DB_USERNAME=...
DB_PASSWORD=...

PYTHON_SCHEDULING_URL=http://127.0.0.1:8010/api/v1/xep-lich
AI_SERVICE_URL=http://127.0.0.1:8003
```

Tuỳ chọn AI:

```powershell
copy ai-service\.env.example ai-service\.env
notepad ai-service\.env
```

- [ ] Hai file `.env` tồn tại, cổng **không** trùng 80 / app khác
- [ ] Không tạo file trong `C:\klear-*` hay `inetpub\wwwroot\klearmoney*`

---

## E. VPS — Firewall

```powershell
New-NetFirewallRule -DisplayName "Smart Scheduling Web 8088" -Direction Inbound -Protocol TCP -LocalPort 8088 -Action Allow
```

- [ ] Rule 8088 đã tạo (đổi port nếu `.env` khác)
- [ ] Provider cloud (nếu có security group) cũng mở TCP 8088

> Chỉ mở **8088** ra ngoài. Backend `8000`, AI `8003`, scheduling `8010` giữ `127.0.0.1` (PM2 config).

---

## F. Chạy thử lần đầu (trên VPS, trước khi tin Actions)

Sau khi đã có code trong `C:\smart-scheduling`:

```powershell
cd C:\smart-scheduling
powershell -ExecutionPolicy Bypass -File .\scripts\deploy-vps.ps1
```

Script sẽ: `composer install` → `migrate` → build frontend → pip venv → `pm2 start/reload` process `ss-*`.

- [ ] `pm2 list` có `ss-web`, `ss-backend`, … **online**
- [ ] Mở trình duyệt: `http://<IP-VPS>:8088`
- [ ] Process Klear trong `pm2 list` vẫn như cũ (không bị stop)
- [ ] Site Klear trên IIS vẫn vào được

Đổi mật khẩu demo nếu mở public:

```powershell
cd C:\smart-scheduling\Be_tao_lich
C:\php83\php.exe artisan tinker --execute="DB::table('tai_khoans')->update(['mat_khau'=>Hash::make('MatKhauCuaBan')]);"
```

PM2 startup (một lần / mỗi user) để sống sau reboot:

```powershell
pm2 save
# Nếu chưa có startup Windows cho user này:
pm2 startup
# làm theo lệnh pm2 in ra (thường cần Admin)
```

---

## G. Deploy tự động

- [ ] Push lên `main` (hoặc Actions → **Deploy VPS** → Run workflow)
- [ ] Job chạy trên runner tên `smart-scheduling-vps` (không phải runner Klear)
- [ ] Log có `Target : C:\smart-scheduling` và `Deploy completed successfully`
- [ ] Web `http://<IP-VPS>:8088` vẫn chạy sau deploy

---

## H. Kiểm tra “không đụng Klear” (sau mỗi lần setup / deploy)

```powershell
# Runner: chỉ service mới
Get-Service | Where-Object { $_.Name -like "*actions.runner*" }

# Thư mục — chỉ đụng smart-scheduling
Get-ChildItem C:\smart-scheduling -ErrorAction SilentlyContinue | Select-Object -First 5

# PM2 — chỉ process ss-*
pm2 list

# Klear vẫn sống
# thử mở URL Klear quen thuộc trên trình duyệt
```

- [ ] Không `pm2 delete` / `restart` process không phải `ss-*`
- [ ] Không sửa `web.config` / folder `inetpub` của Klear

---

## Sự cố thường gặp

| Hiện tượng | Cách xử lý |
|------------|------------|
| Job treo / không có runner | Runner offline; check `svc.cmd` / label `smart-scheduling` |
| Job chạy nhầm runner Klear | Workflow phải có label `smart-scheduling`; runner mới phải có đúng label |
| `pm2: not found` / `composer: not found` | PATH + restart service runner |
| Thiếu `.env` | Tạo root `.env` + `Be_tao_lich\.env` rồi Run workflow lại |
| Port already in use | Đổi `WEB_PORT` trong `.env` (tránh 80 và cổng app khác) |
| Web 502 | `pm2 logs ss-backend` — Laravel chưa lên / sai DB |
| AI / xếp lịch lỗi | `pm2 logs ss-ai` / `ss-scheduling`; kiểm tra venv đã `pip install` |

---

## Lệnh hữu ích

```powershell
cd C:\smart-scheduling

pm2 list
pm2 logs ss-web --lines 80
pm2 logs ss-backend --lines 80
pm2 restart ss-web
pm2 restart ss-backend ss-queue ss-scheduler

# Deploy tay
powershell -ExecutionPolicy Bypass -File .\scripts\deploy-vps.ps1

# Tắt app này thôi (KHÔNG dùng pm2 kill — sẽ giết cả Klear)
pm2 stop ss-web ss-backend ss-queue ss-scheduler ss-scheduling ss-ai
# hoặc:
pm2 delete ss-web ss-backend ss-queue ss-scheduler ss-scheduling ss-ai
```
