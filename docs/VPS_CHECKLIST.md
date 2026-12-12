# Checklist triển khai Smart Scheduling trên VPS Windows

Mục tiêu: **runner mới + thư mục riêng + cổng riêng** — không đụng app Klear (Money, Trip, …), PM2, IIS site hiện có.

---

## Không đụng (để yên)

| Thứ | Đường dẫn / tên |
|-----|------------------|
| API Klear | `C:\klear-*-api`, `C:\klear-*-api-dev` |
| Landing IIS | `C:\inetpub\wwwroot\klearmoney*` (và site Klear khác) |
| Runner cũ của Klear | thư mục `actions-runner` đang phục vụ repo Klear |
| PM2 | `pm2 list` / `pm2 restart` — **không** stop/delete process Klear |
| Port 80 / 443 | IIS đang dùng |

Smart Scheduling chỉ dùng:

| Thứ | Giá trị đề xuất |
|-----|-----------------|
| Code deploy | `C:\smart-scheduling` |
| Runner mới | `C:\actions-runner-smart-scheduling` |
| Label runner | `smart-scheduling` (bắt buộc) |
| Cổng web | `8088` (hoặc cổng trống khác, **không** 80) |
| Docker project | `ss-final` (trong `docker-compose.yml`) |

---

## A. Trên máy local (trước khi lên VPS)

- [ ] Repo đã có workflow `.github/workflows/deploy.yml` với `runs-on: [self-hosted, Windows, smart-scheduling]`
- [ ] `git init` / remote GitHub / push nhánh `main` (kể cả file deploy)
- [ ] Biết IP public của VPS

---

## B. VPS — Docker (một lần, nếu chưa có)

- [ ] Cài **Docker Desktop** (chế độ **Linux containers**)
- [ ] Mở Docker Desktop → Settings → General: bật **Start Docker Desktop when you log in** (nếu VPS hay reboot)
- [ ] Trong PowerShell (user sẽ chạy runner):

```powershell
docker version
docker compose version
```

Cả hai lệnh phải ra version, không lỗi.

- [ ] Đủ ổ đĩa (build image ~ vài GB; khuyến nghị trống **≥ 20 GB**)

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
# Ví dụ (số version đổi theo trang GitHub):
# Invoke-WebRequest -Uri https://github.com/actions/runner/releases/download/v2.xxx.x/actions-runner-win-x64-2.xxx.x.zip -OutFile actions-runner-win-x64.zip
# Add-Type -AssemblyName System.IO.Compression.FileSystem
# [System.IO.Compression.ZipFile]::ExtractToDirectory("$PWD\actions-runner-win-x64.zip", "$PWD")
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

### C3. PATH cho Docker

User **chạy service runner** phải gọi được `docker`:

```powershell
# Kiểm tra (cùng user với service)
docker version
```

Nếu service không thấy Docker: đăng nhập user đó một lần, mở Docker Desktop, rồi:

```powershell
cd C:\actions-runner-smart-scheduling
.\svc.cmd stop
.\svc.cmd start
```

- [ ] `docker` OK với user runner

---

## D. VPS — Thư mục app + `.env` (một lần)

```powershell
mkdir C:\smart-scheduling -Force
```

Lần đầu có thể copy tay `.env.example` từ repo (sau khi có code), hoặc sau lần Actions fail vì thiếu `.env` rồi tạo:

```powershell
cd C:\smart-scheduling
# Nếu đã có .env.example sau sync:
copy .env.example .env
notepad .env
```

Điền tối thiểu:

```env
WEB_PORT=8088
APP_URL=http://<IP-VPS>:8088
DOCKER_DB_PASSWORD=<mat_khau_manh>
```

Tuỳ chọn AI:

```powershell
copy ai-service\.env.example ai-service\.env
notepad ai-service\.env
```

- [ ] `C:\smart-scheduling\.env` tồn tại, cổng **không** trùng 80 / app khác
- [ ] Không tạo file trong `C:\klear-*` hay `inetpub\wwwroot\klearmoney*`

---

## E. VPS — Firewall

```powershell
New-NetFirewallRule -DisplayName "Smart Scheduling Web 8088" -Direction Inbound -Protocol TCP -LocalPort 8088 -Action Allow
```

- [ ] Rule 8088 đã tạo (đổi port nếu `.env` khác)
- [ ] Provider cloud (nếu có security group) cũng mở TCP 8088

---

## F. Chạy thử lần đầu (trên VPS, trước khi tin Actions)

Sau khi đã có code trong `C:\smart-scheduling` (clone tay hoặc đợi 1 lần Actions sync):

```powershell
cd C:\smart-scheduling
powershell -ExecutionPolicy Bypass -File .\scripts\deploy-vps.ps1
```

Hoặc:

```powershell
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build
docker compose -f docker-compose.yml -f docker-compose.prod.yml ps
```

- [ ] Container `ss-final-*` Up, backend **healthy**
- [ ] Mở trình duyệt: `http://<IP-VPS>:8088`
- [ ] `pm2 list` — process Klear vẫn như cũ
- [ ] Site Klear trên IIS vẫn vào được

Đổi mật khẩu demo nếu mở public (trong Docker):

```powershell
docker compose -f docker-compose.yml -f docker-compose.prod.yml exec backend php artisan tinker --execute="DB::table('tai_khoans')->update(['mat_khau'=>Hash::make('MatKhauCuaBan')]);"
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

# Docker — project ss-final
docker ps --filter "name=ss-final"

# Klear vẫn sống
pm2 list
# thử mở URL Klear quen thuộc trên trình duyệt
```

- [ ] Không có container/process lạ thay thế Klear
- [ ] Không sửa `web.config` / folder `inetpub` của Klear

---

## Sự cố thường gặp

| Hiện tượng | Cách xử lý |
|------------|------------|
| Job treo / không có runner | Runner offline; check `svc.cmd` / label `smart-scheduling` |
| Job chạy nhầm runner Klear | Workflow phải có label `smart-scheduling`; runner mới phải có đúng label |
| `docker: not found` | PATH + restart service runner; bật Docker Desktop |
| Thiếu `.env` | Tạo `C:\smart-scheduling\.env` rồi Run workflow lại |
| Port already allocated | Đổi `WEB_PORT` trong `.env` (tránh 80 và cổng app khác) |
| Disk full khi build | Dọn `docker system prune` **cẩn thận** (chỉ khi hiểu; đừng xóa volume nếu còn data) |

---

## Lệnh hữu ích

```powershell
cd C:\smart-scheduling
docker compose -f docker-compose.yml -f docker-compose.prod.yml ps
docker compose -f docker-compose.yml -f docker-compose.prod.yml logs -f --tail=100 backend
docker compose -f docker-compose.yml -f docker-compose.prod.yml down      # tắt app này, GIỮ volume DB
docker compose -f docker-compose.yml -f docker-compose.prod.yml down -v   # XÓA DB Docker — nguy hiểm
```
