"""Cache câu trả lời. Dùng Redis khi đặt REDIS_URL; không thì dùng bộ nhớ trong tiến trình (mất khi khởi động lại, không chia sẻ giữa các tiến trình).

Chỉ cache câu hỏi đơn lẻ (không phụ thuộc ngữ cảnh hội thoại). Khoá gồm cửa hàng, ngày, người hỏi (hoặc nhóm quản lý) và nội dung câu hỏi.
Số liệu thay đổi theo thời gian nên TTL ngắn (mặc định 300 giây).
"""

from __future__ import annotations

import hashlib
import json
import logging
import re
import threading
import time

from .config import env

log = logging.getLogger("ai-service")
_lock = threading.Lock()
_mem: dict[str, tuple[float, str]] = {}
_redis = None
_redis_url = None
MAX_MEM = 500


def ttl() -> int:
    return int(env("AI_CACHE_TTL", "300"))


def _client():
    """Trả về client Redis hoặc None (không cấu hình / không kết nối được thì lùi về bộ nhớ trong)."""
    global _redis, _redis_url
    url = env("REDIS_URL")
    if not url:
        return None
    if _redis is None or _redis_url != url:
        try:
            import redis

            c = redis.Redis.from_url(url, socket_connect_timeout=1, socket_timeout=1, decode_responses=True)
            c.ping()
            _redis, _redis_url = c, url
        except Exception as e:  # noqa: BLE001
            log.warning("Redis không dùng được, lùi về cache trong bộ nhớ: %s", e)
            return None
    return _redis


def make_key(store: str, today: str, user_id: int, manager: bool, text: str) -> str:
    q = re.sub(r"\s+", " ", text.lower()).strip()
    who = "mgr" if manager else f"u{user_id}"
    return "aisvc:ans:" + hashlib.sha256(f"{store}|{today}|{who}|{q}".encode()).hexdigest()[:40]


def get(key: str) -> dict | None:
    c = _client()
    try:
        raw = c.get(key) if c else _mem_get(key)
    except Exception as e:  # noqa: BLE001
        log.warning("cache get lỗi: %s", e)
        return None
    return json.loads(raw) if raw else None


def put(key: str, value: dict) -> None:
    raw, t = json.dumps(value, ensure_ascii=False), ttl()
    if t <= 0:
        return
    c = _client()
    try:
        if c:
            c.set(key, raw, ex=t)
        else:
            _mem_put(key, raw, t)
    except Exception as e:  # noqa: BLE001
        log.warning("cache put lỗi: %s", e)


def _mem_get(key: str) -> str | None:
    with _lock:
        hit = _mem.get(key)
        if hit and hit[0] > time.time():
            return hit[1]
        _mem.pop(key, None)
    return None


def _mem_put(key: str, raw: str, t: int) -> None:
    with _lock:
        if len(_mem) >= MAX_MEM:
            now = time.time()
            for k in [k for k, v in _mem.items() if v[0] <= now] or list(_mem)[: MAX_MEM // 4]:
                _mem.pop(k, None)
        _mem[key] = (time.time() + t, raw)


def backend() -> str:
    return "redis" if _client() else "memory"


def clear_memory() -> None:
    with _lock:
        _mem.clear()
