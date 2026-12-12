"""Cấu hình từ biến môi trường, đọc thêm file .env cạnh thư mục chatbot (biến môi trường thật được ưu tiên)."""

from __future__ import annotations

import os
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent


def _load_env() -> None:
    f = ROOT / ".env"
    if not f.exists():
        return
    for line in f.read_text(encoding="utf-8").splitlines():
        line = line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        k, v = line.split("=", 1)
        os.environ.setdefault(k.strip(), v.strip().strip('"').strip("'"))


_load_env()


class Settings:
    @property
    def host(self) -> str:
        return os.environ.get("CHATBOT_HOST", "127.0.0.1")

    @property
    def port(self) -> int:
        return int(os.environ.get("CHATBOT_PORT", "8004"))

    @property
    def secret(self) -> str:
        return os.environ.get("CHATBOT_SECRET", "")

    @property
    def ai_url(self) -> str:
        return os.environ.get("AI_SERVICE_URL", "http://127.0.0.1:8003").rstrip("/")

    @property
    def ai_key(self) -> str:
        return os.environ.get("AI_SERVICE_KEY", "")

    @property
    def daily_limit(self) -> int:
        return int(os.environ.get("CHATBOT_DAILY_LIMIT", "30"))

    @property
    def timeout(self) -> int:
        return int(os.environ.get("CHATBOT_TIMEOUT", "90"))

    @property
    def workers(self) -> int:
        return int(os.environ.get("CHATBOT_WORKERS", "8"))

    @property
    def db_path(self) -> Path:
        p = Path(os.environ.get("CHATBOT_DB", "data/chatbot.db"))
        return p if p.is_absolute() else ROOT / p


settings = Settings()
