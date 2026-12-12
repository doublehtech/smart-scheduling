"""Gọi ai-service (POST /chat). Chạy trong luồng nền nên việc chờ AI không chặn các request khác."""

from __future__ import annotations

import httpx

from .auth import Identity
from .config import settings
from .errors import ApiError


def ask(who: Identity, today: str, history: list[dict]) -> tuple[str, str, list[dict] | None]:
    """history: [{role:'user'|'assistant', content}], câu hỏi hiện tại ở cuối. Trả về (text, model, blocks)."""
    payload = {
        "context": {
            "store_name": who.store,
            "today": today,
            "shifts": [{"code": str(s.get("code", "")), "name": str(s.get("name") or s.get("code", ""))} for s in who.shifts],
            "user": {"id": who.user_id, "display_name": who.name, "role": who.role},
        },
        "messages": history,
    }
    try:
        r = httpx.post(
            f"{settings.ai_url}/chat",
            json=payload,
            headers={"X-Service-Key": settings.ai_key},
            timeout=httpx.Timeout(settings.timeout, connect=3),
        )
    except httpx.HTTPError:
        raise ApiError(502, "AI_UNAVAILABLE", "Không kết nối được dịch vụ AI.") from None
    if r.status_code != 200:
        raise ApiError(502, "AI_UNAVAILABLE", "Dịch vụ AI đang lỗi hoặc quá tải.")
    j = r.json()
    return str(j.get("text", "")), str(j.get("model", "") or "ai-service"), j.get("blocks") or None
