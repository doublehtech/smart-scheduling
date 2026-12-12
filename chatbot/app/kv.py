"""Kết nối Redis (tuỳ chọn). Đặt REDIS_URL (vd redis://127.0.0.1:6379/0) để bật; không đặt hoặc không kết nối được thì trả None
và chatbot lùi về SQLite (đếm lượt hỏi) + luồng nền trong tiến trình (hàng đợi)."""

from __future__ import annotations

import logging
import os
import time

log = logging.getLogger("chatbot")
_client = None
_url = None
_failed_url = None
_failed_at = 0.0
RETRY_AFTER = 30  # giây: Redis lỗi thì thử lại sau khoảng này, không cần khởi động lại chatbot


def redis_url() -> str:
    return os.environ.get("REDIS_URL", "")


def get():
    global _client, _url, _failed_url, _failed_at
    url = redis_url()
    if not url:
        return None
    if _client is not None and _url == url:
        return _client
    if _failed_url == url and time.time() - _failed_at < RETRY_AFTER:
        return None
    try:
        import redis

        c = redis.Redis.from_url(url, socket_connect_timeout=1.5, socket_timeout=5, decode_responses=True)
        c.ping()
        _client, _url = c, url
        log.info("Đã nối Redis %s", url)
        return c
    except Exception as e:  # noqa: BLE001
        _failed_url, _failed_at = url, time.time()
        log.warning("Không nối được Redis (%s), dùng SQLite + luồng nền: %s", url, e)
        return None


def reset() -> None:
    global _client, _url, _failed_url, _failed_at
    _client = _url = _failed_url = None
    _failed_at = 0.0
