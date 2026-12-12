"""Gọi Gemini qua generateContent (HTTP thuần): function calling cho trợ lý, JSON thuần cho gợi ý. Tự chuyển mô hình dự phòng khi quá tải."""

from __future__ import annotations

import logging
import time
from typing import Any

import httpx

from ..config import settings
from .errors import LlmError

log = logging.getLogger("ai-service")

RUN_SQL = {
    "name": "run_sql",
    "description": "Chạy một câu SELECT chỉ đọc (MySQL) trên các view ai_* và trả về tối đa vài trăm dòng.",
    "parameters": {
        "type": "OBJECT",
        "properties": {"sql": {"type": "STRING", "description": "Một câu SELECT duy nhất, không dấu chấm phẩy."}},
        "required": ["sql"],
    },
}

RETRYABLE = (429, 503, 500, 502, 504)
SWITCH_MODEL = (404, 429, 503)  # lỗi thuộc về mô hình: thử mô hình khác


def _models() -> list[str]:
    seen: list[str] = []
    for m in [settings.model, *settings.fallback_models]:
        if m and m not in seen:
            seen.append(m)
    return seen


# Dùng chung một client để giữ kết nối HTTPS tới Gemini (không phải bắt tay TLS lại ở mỗi lần gọi)
_client = httpx.Client(
    timeout=httpx.Timeout(settings.llm_timeout, connect=5.0),
    limits=httpx.Limits(max_connections=20, max_keepalive_connections=10, keepalive_expiry=120),
)
# Mô hình không nhận thinkingConfig (trả 400) thì nhớ lại để lần sau không gửi nữa
_no_thinking_models: set[str] = set()


def _with_thinking(body: dict[str, Any], model: str) -> dict[str, Any]:
    """Giảm mức suy luận nội bộ của mô hình để trả lời nhanh hơn (đặt AI_THINKING_LEVEL rỗng để tắt)."""
    level = settings.thinking_level
    if not level or model in _no_thinking_models:
        return body
    gen = dict(body.get("generationConfig") or {})
    gen["thinkingConfig"] = {"thinkingLevel": level}
    return {**body, "generationConfig": gen}


def _call(body: dict[str, Any], retries: int = 2) -> tuple[dict[str, Any], str]:
    """Thử lần lượt các mô hình; trả về (phản hồi, tên mô hình đã dùng).

    Toàn bộ các lần thử (kể cả mô hình dự phòng) nằm trong tổng thời gian AI_TIMEOUT,
    để backend không phải chờ lâu hơn thời gian chờ của chính nó.
    """
    if not settings.gemini_key:
        raise LlmError("Chưa cấu hình GEMINI_API_KEY.")
    headers = {"x-goog-api-key": settings.gemini_key, "content-type": "application/json"}
    deadline = time.monotonic() + settings.llm_timeout
    last = ""
    for model in _models():
        url = f"{settings.gemini_url.rstrip('/')}/models/{model}:generateContent"
        attempt = 0
        while attempt < retries:
            remaining = deadline - time.monotonic()
            if remaining < 2:
                raise LlmError(last or "Mô hình phản hồi quá chậm, đã hết thời gian chờ.")
            payload = _with_thinking(body, model)
            try:
                r = _client.post(url, headers=headers, json=payload, timeout=httpx.Timeout(remaining, connect=5.0))
            except httpx.HTTPError as e:
                last = f"Không gọi được dịch vụ mô hình: {e}"
                break
            if r.status_code == 200:
                return r.json(), model
            last = f"Mô hình {model} trả lỗi {r.status_code}: {r.text[:300]}"
            if r.status_code == 400 and "thinking" in r.text.lower() and model not in _no_thinking_models:
                log.warning("Mô hình %s không hỗ trợ thinkingConfig, gửi lại không kèm.", model)
                _no_thinking_models.add(model)
                continue  # thử lại ngay, không tính lượt
            if r.status_code in SWITCH_MODEL:
                log.warning(last)
                break  # sang mô hình dự phòng ngay
            attempt += 1
            if r.status_code not in RETRYABLE or attempt >= retries:
                raise LlmError(last)
            time.sleep(0.5 * attempt)
    raise LlmError(last or "Không có mô hình khả dụng.")


def generate(system: str, contents: list[dict[str, Any]]) -> dict[str, Any]:
    body = {
        "systemInstruction": {"parts": [{"text": system}]},
        "contents": contents,
        "tools": [{"functionDeclarations": [RUN_SQL]}],
        "generationConfig": {"maxOutputTokens": settings.max_tokens, "temperature": 0.2},
    }
    data, _ = _call(body)
    return data


def generate_with_tools(system: str, contents: list[dict[str, Any]], declarations: list[dict[str, Any]]) -> tuple[dict[str, Any], str]:
    """Một bước trò chuyện có function calling. Trả về (phản hồi thô, tên mô hình)."""
    body: dict[str, Any] = {
        "systemInstruction": {"parts": [{"text": system}]},
        "contents": contents,
        "generationConfig": {"maxOutputTokens": 4096, "temperature": 0.2},
    }
    if declarations:
        body["tools"] = [{"functionDeclarations": declarations}]
    return _call(body)


def generate_json(prompt: str, max_tokens: int = 2048) -> tuple[str, str]:
    """Hỏi mô hình và bắt trả JSON. Trả về (văn bản JSON, tên mô hình đã dùng)."""
    body = {
        "contents": [{"role": "user", "parts": [{"text": prompt}]}],
        "generationConfig": {"maxOutputTokens": max_tokens, "temperature": 0.2, "responseMimeType": "application/json"},
    }
    data, model = _call(body)
    cands = data.get("candidates") or []
    parts = ((cands[0].get("content") or {}).get("parts") or []) if cands else []
    text = "".join(p.get("text", "") for p in parts if p.get("text") and not p.get("thought")).strip()
    if not text:
        raise LlmError("Mô hình không trả về nội dung.")
    return text, model
