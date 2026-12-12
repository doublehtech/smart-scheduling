"""Xác thực service-to-service bằng X-Service-Key (AI_SERVICE_KEY, AI_SERVICE_KEY_PREVIOUS để xoay khoá). Không cấu hình khoá = từ chối mọi request."""

from __future__ import annotations

import hmac
import os

from fastapi import Header, HTTPException


def _keys() -> list[str]:
    return [k for k in (os.environ.get("AI_SERVICE_KEY", ""), os.environ.get("AI_SERVICE_KEY_PREVIOUS", "")) if k]


def require_service_key(x_service_key: str | None = Header(default=None)) -> None:
    keys = _keys()
    ok = False
    if keys and x_service_key:
        for k in keys:
            ok |= hmac.compare_digest(k.encode(), x_service_key.encode())
    if not ok:
        raise HTTPException(status_code=401, detail={"error": {"code": "UNAUTHENTICATED", "message": "Thiếu hoặc sai khoá dịch vụ."}})
