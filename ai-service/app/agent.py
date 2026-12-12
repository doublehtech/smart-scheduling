"""Vòng lặp trợ lý: mô hình Gemini viết SELECT → kiểm tra + chạy chỉ đọc → trả kết quả lại cho mô hình đến khi có câu trả lời."""

from __future__ import annotations

import json
import logging

from .config import settings
from .llm import gemini_client
from . import cache, reports
from .prompts import system as system_prompt
from .schemas import ChatRequest, ChatResponse
from .tools import db
from .tools.sql_guard import SqlRejected

log = logging.getLogger("ai-service")

def _gemini_result(call: dict) -> dict:
    """Chạy một functionCall của Gemini, trả về phần functionResponse."""
    try:
        resp = db.run_select(str(call.get("args", {}).get("sql", "")))
    except SqlRejected as e:
        resp = {"error": str(e)}
    except Exception as e:
        log.info("sql lỗi: %s", e)
        resp = {"error": f"Lỗi truy vấn: {str(e)[:300]}"}
    return {"functionResponse": {"name": call.get("name", "run_sql"), "response": {"result": json.loads(json.dumps(resp, ensure_ascii=False))}}}


def _gemini(req: ChatRequest, system: str) -> ChatResponse:
    contents: list[dict] = [{"role": "user" if m.role == "user" else "model", "parts": [{"text": m.content}]} for m in req.messages]
    queries = 0
    for step in range(1, settings.max_steps + 1):
        resp = gemini_client.generate(system, contents)
        cands = resp.get("candidates") or []
        if not cands:
            reason = (resp.get("promptFeedback") or {}).get("blockReason", "không có phản hồi")
            return ChatResponse(text=f"Mô hình không trả lời được ({reason}).", model=settings.model, steps=step, queries=queries)
        parts = (cands[0].get("content") or {}).get("parts") or []
        calls = [p for p in parts if "functionCall" in p]
        if not calls:
            text = "\n".join(p.get("text", "") for p in parts if p.get("text") and not p.get("thought")).strip()
            return ChatResponse(text=text or EMPTY, model=settings.model, steps=step, queries=queries)
        contents.append({"role": "model", "parts": parts})  # giữ nguyên parts (kể cả chữ ký suy luận) khi gửi lại
        responses = []
        for p in calls:
            queries += 1
            responses.append(_gemini_result(p["functionCall"]))
        contents.append({"role": "user", "parts": responses})
    return ChatResponse(text=TOO_MANY, model=settings.model, steps=settings.max_steps, queries=queries)


EMPTY = "Mình chưa có câu trả lời cho câu hỏi này."
TOO_MANY = "Câu hỏi cần quá nhiều bước truy vấn. Bạn thử hỏi cụ thể hơn nhé."


def answer(req: ChatRequest) -> ChatResponse:
    last = next((m.content for m in reversed(req.messages) if m.role == "user"), "")
    # Chặn trước khi gọi mô hình: hỏi thông tin cá nhân nhạy cảm.
    if reports.is_sensitive(last):
        return ChatResponse(text=reports.REFUSAL, model="guard", steps=0, queries=0)
    manager = req.context.user.role in ("OWNER", "MANAGER")
    # Cache chỉ cho câu hỏi đơn lẻ: câu nối tiếp phụ thuộc lịch sử hội thoại nên không dùng chung được.
    key = cache.make_key(req.context.store_name, req.context.today, req.context.user.id, manager, last) if len(req.messages) == 1 else None
    if key and (hit := cache.get(key)):
        return ChatResponse(**{**hit, "cached": True})
    out = _compute(req, last, manager)
    if key and out.model != "guard" and out.text and out.text not in (EMPTY, TOO_MANY):
        cache.put(key, out.model_dump(exclude={"cached"}))
    return out


def _compute(req: ChatRequest, last: str, manager: bool) -> ChatResponse:
    # Báo cáo dựng sẵn từ truy vấn cố định (chỉ quản lý): số liệu chính xác, hiển thị bằng khối thẻ/biểu đồ/bảng.
    kind = reports.detect(last) if manager else None
    if kind:
        try:
            out = reports.build(kind, req)
            return ChatResponse(text=out["text"], model="report", steps=0, queries=4, blocks=out["blocks"])
        except Exception as e:  # noqa: BLE001  lỗi DB: để mô hình thử trả lời bằng cách khác
            log.warning("báo cáo %s lỗi: %s", kind, e)
    system = system_prompt.build(req.context, db.describe_views())
    return _gemini(req, system)
