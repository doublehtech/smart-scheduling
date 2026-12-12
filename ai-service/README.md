# AI Service — trợ lý hỏi đáp (Gemini hoặc Claude)

Dịch vụ Python/FastAPI tách khỏi backend. Backend Laravel gọi `POST /chat` qua mạng nội bộ với `X-Service-Key`; khoá Claude và tài khoản DB nằm ở đây, **không** ở backend.

Claude trả lời câu hỏi thông thường trực tiếp. Khi cần số liệu, Claude viết một câu SELECT; `app/tools/sql_guard.py` kiểm tra (một câu, chỉ đọc, chỉ view `ai_*`, có LIMIT) rồi `app/tools/db.py` chạy bằng tài khoản MySQL riêng chỉ có SELECT trên các view đó, trong transaction READ ONLY, giới hạn dòng và thời gian.

## Chạy

```bash
# 1. Tạo view ai_* và tài khoản chỉ đọc (một lần, từ thư mục backend/)
php artisan ai:install-views --grant        # in ra AI_DB_USERNAME / AI_DB_PASSWORD
# 2. Cấu hình
cp .env.example .env                        # điền GEMINI_API_KEY, AI_DB_PASSWORD, AI_SERVICE_KEY
pip install -r requirements.txt
python -m app.main                          # 127.0.0.1:8003 (AI_HOST / AI_PORT)
python -m pytest                            # pip install -r requirements-dev.txt trước
```

Backend (`backend/.env`): `AI_SERVICE_URL=http://127.0.0.1:8003`, `AI_SERVICE_KEY` khớp với `.env` ở đây. Để trống `AI_SERVICE_URL` = backend dùng bộ trả lời theo từ khoá.

## Gợi ý người thay ca (đã nối với backend Be_tao_lich)

Backend gọi `POST /rank-replacements` khi quản lý bấm "Gợi ý người thay bằng AI" ở trang Đơn xin nghỉ. Backend chỉ gửi danh sách ứng viên đã lọc hợp lệ; dịch vụ này nhờ Gemini xếp hạng, loại mọi id lạ rồi trả `{ranked:[{id,score,reasons}], model}`. Mô hình chính quá tải (503) hoặc không còn (404) thì tự chuyển sang `AI_MODEL_FALLBACKS`. Backend: đặt `AI_SERVICE_URL=http://127.0.0.1:8003` và `AI_SERVICE_KEY` (cùng giá trị với `.env` ở đây) trong `Be_tao_lich/.env`; sau khi sửa `.env` phải khởi động lại backend. Không có `AI_SERVICE_URL` thì backend gọi thẳng Gemini, lỗi nữa thì dùng chấm điểm quy tắc nội bộ.

## API

- `GET /health` — không cần khoá; cho biết đã cấu hình khoá Claude chưa.
- `POST /rank-replacements` — body `{shift:{date,shiftName,time,role,duration}, candidates:[{id,name,role,current_hours,max_hours,has_available,rest_hours}]}` → `{ranked:[{id,score,reasons}], model}`. Cần `X-Service-Key`.
- `POST /analyze` — trợ lý quản lý (trang Trợ lý AI): backend gửi `{question, topic, facts, now, week_start, week_end, history}` với `facts` là số liệu thật đã lọc dữ liệu nhạy cảm → `{text, blocks[], suggestions[], model}`. Cần `X-Service-Key`.
- `POST /agent-step` — một bước trợ lý có công cụ (function calling): backend gửi `{system, contents, tools}` và nhận lại `{parts, calls, text, model}`. Backend tự chạy công cụ chỉ đọc rồi gửi kết quả ở bước sau. Cần `X-Service-Key`.
- `POST /chat` — body `{context:{store_name,today,shifts[],user{id,display_name,role}}, messages:[{role,content}]}` → `{text,model,steps,queries}`. Lỗi: 401 `UNAUTHENTICATED`, 502 `AI_UNAVAILABLE`.

Dữ liệu được phép đọc định nghĩa ở `backend/app/Services/AiSchema.php` (thêm/bớt cột thì sửa ở đó rồi chạy lại `ai:install-views`; mô tả view ở `app/tools/db.py`).
