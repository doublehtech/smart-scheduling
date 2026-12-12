"""Cấu hình đọc từ biến môi trường (hoặc file .env cạnh thư mục app/)."""

from __future__ import annotations

import os
from pathlib import Path


def _load_dotenv() -> None:
    path = Path(__file__).resolve().parent.parent / ".env"
    if not path.exists():
        return
    for line in path.read_text(encoding="utf-8").splitlines():
        line = line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        k, v = line.split("=", 1)
        os.environ.setdefault(k.strip(), v.strip().strip('"').strip("'"))


_load_dotenv()


def env(name: str, default: str = "") -> str:
    return os.environ.get(name, default)


class Settings:
    gemini_key = property(lambda s: env("GEMINI_API_KEY"))
    gemini_url = property(lambda s: env("GEMINI_API_URL", "https://generativelanguage.googleapis.com/v1beta"))
    llm_configured = property(lambda s: bool(s.gemini_key))
    model = property(lambda s: env("AI_MODEL", "gemini-3.1-flash-lite"))
    # Mô hình dự phòng khi mô hình chính quá tải (503), hết hạn mức (429) hoặc không còn (404)
    fallback_models = property(lambda s: [m.strip() for m in env("AI_MODEL_FALLBACKS", "gemini-3.5-flash").split(",") if m.strip()])
    max_tokens = property(lambda s: int(env("AI_MAX_TOKENS", "1500")))
    # Tổng thời gian cho một lần hỏi mô hình (gồm cả thử lại và mô hình dự phòng).
    # Phải NHỎ HƠN AI_SERVICE_TIMEOUT của backend (mặc định 30) để backend nhận được lỗi rõ ràng thay vì tự hủy.
    llm_timeout = property(lambda s: float(env("AI_TIMEOUT", "25")))
    # Mức suy luận nội bộ của mô hình Gemini 3: minimal | low | medium | high. Để rỗng để dùng mặc định của mô hình.
    thinking_level = property(lambda s: env("AI_THINKING_LEVEL", "low").strip())
    max_steps = property(lambda s: int(env("AI_MAX_STEPS", "6")))
    max_rows = property(lambda s: int(env("AI_MAX_ROWS", "100")))
    query_timeout_ms = property(lambda s: int(env("AI_QUERY_TIMEOUT_MS", "5000")))

    # Tài khoản MySQL chỉ có quyền SELECT trên các view ai_* (không dùng tài khoản của backend).
    db_host = property(lambda s: env("AI_DB_HOST", "127.0.0.1"))
    db_port = property(lambda s: int(env("AI_DB_PORT", "3306")))
    db_name = property(lambda s: env("AI_DB_DATABASE", "sm123"))
    db_user = property(lambda s: env("AI_DB_USERNAME", "ai_reader"))
    db_password = property(lambda s: env("AI_DB_PASSWORD"))


settings = Settings()
