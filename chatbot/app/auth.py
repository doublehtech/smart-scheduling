"""Thẻ đăng nhập ngắn hạn do backend Laravel ký (HMAC-SHA256), chatbot tự kiểm tra nên không phải gọi lại backend.

Định dạng: v1.<payload base64url JSON>.<chữ ký base64url>
payload: {sub, name, role, store, shifts:[{code,name}], exp (giây epoch)}
"""

from __future__ import annotations

import base64
import hashlib
import hmac
import json
import time
from dataclasses import dataclass, field

from fastapi import Header

from .config import settings
from .errors import ApiError


@dataclass
class Identity:
    user_id: int
    name: str
    role: str
    store: str
    shifts: list[dict] = field(default_factory=list)


def _b64d(s: str) -> bytes:
    return base64.urlsafe_b64decode(s + "=" * (-len(s) % 4))


def _b64e(b: bytes) -> str:
    return base64.urlsafe_b64encode(b).rstrip(b"=").decode()


def sign(payload: dict, secret: str | None = None) -> str:
    """Dùng cho kiểm thử; backend Laravel có bản tương đương."""
    body = _b64e(json.dumps(payload, separators=(",", ":"), ensure_ascii=False).encode())
    sig = hmac.new((secret or settings.secret).encode(), body.encode(), hashlib.sha256).digest()
    return f"v1.{body}.{_b64e(sig)}"


def verify(token: str) -> Identity:
    secret = settings.secret
    if not secret:
        raise ApiError(401, "UNAUTHENTICATED", "Chatbot chưa cấu hình CHATBOT_SECRET.")
    try:
        ver, body, sig = token.split(".")
        if ver != "v1":
            raise ValueError
        good = hmac.new(secret.encode(), body.encode(), hashlib.sha256).digest()
        if not hmac.compare_digest(good, _b64d(sig)):
            raise ValueError
        p = json.loads(_b64d(body))
    except Exception:
        raise ApiError(401, "UNAUTHENTICATED", "Thẻ đăng nhập không hợp lệ.") from None
    if int(p.get("exp", 0)) < time.time():
        raise ApiError(401, "UNAUTHENTICATED", "Thẻ đăng nhập đã hết hạn.")
    if p.get("role") not in ("OWNER", "MANAGER"):
        raise ApiError(403, "FORBIDDEN", "Chỉ chủ quán và quản lý dùng được trợ lý AI.")
    return Identity(int(p["sub"]), str(p.get("name", "")), str(p["role"]), str(p.get("store", "")), list(p.get("shifts", [])))


def current_identity(authorization: str | None = Header(default=None)) -> Identity:
    if not authorization or not authorization.lower().startswith("bearer "):
        raise ApiError(401, "UNAUTHENTICATED", "Thiếu thẻ đăng nhập.")
    return verify(authorization[7:].strip())
