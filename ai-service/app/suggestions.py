"""Gợi ý người thay ca: nhận danh sách ứng viên ĐÃ được backend lọc hợp lệ, nhờ mô hình xếp hạng và giải thích.

Mô hình không đọc database. Mọi ID mô hình trả về đều bị đối chiếu với danh sách ứng viên gửi lên; ID lạ bị loại.
"""

from __future__ import annotations

import json

from pydantic import BaseModel, Field

from .llm import gemini_client
from .llm.errors import LlmError


class ShiftToCover(BaseModel):
    date: str
    shiftName: str
    time: str
    role: str
    duration: float | None = None


class Candidate(BaseModel):
    id: str
    name: str
    role: str
    current_hours: float = 0
    max_hours: float = 40
    has_available: bool = True
    rest_hours: float = 16


class RankRequest(BaseModel):
    shift: ShiftToCover
    candidates: list[Candidate] = Field(min_length=1, max_length=60)


class RankedItem(BaseModel):
    id: str
    score: int
    reasons: list[str]


class RankResponse(BaseModel):
    ranked: list[RankedItem]
    model: str


def _prompt(req: RankRequest) -> str:
    cands = [c.model_dump() for c in req.candidates]
    return (
        "Bạn là chuyên gia điều phối nhân sự của hệ thống Smart Scheduling.\n"
        "Nhiệm vụ: xếp hạng mức độ phù hợp của các ứng viên để thay thế một ca làm việc có nhân viên xin nghỉ.\n\n"
        f"Ca cần thay: ngày {req.shift.date}, {req.shift.shiftName} ({req.shift.time}), vai trò {req.shift.role}.\n\n"
        "Danh sách ứng viên (đã được hệ thống kiểm tra khả dụng và không trùng lịch):\n"
        f"{json.dumps(cands, ensure_ascii=False)}\n\n"
        "Quy tắc:\n"
        "1. Chỉ được dùng các id có trong danh sách, tuyệt đối không tạo id mới.\n"
        "2. Ưu tiên người có giờ làm tuần hiện tại thấp hơn (công bằng), đủ giờ nghỉ, và đúng vai trò.\n"
        "3. score là số nguyên từ 50 đến 98.\n"
        "4. reasons gồm 3-4 lý do ngắn gọn bằng tiếng Việt, nêu số liệu thật (ví dụ: \"Giờ tuần hiện tại 24/40\").\n"
        "5. Sắp xếp từ phù hợp nhất đến kém nhất, mỗi ứng viên xuất hiện tối đa một lần.\n"
        "Chỉ trả về JSON dạng: [{\"id\": \"NV003\", \"score\": 92, \"reasons\": [\"...\", \"...\"]}]"
    )


def rank(req: RankRequest) -> RankResponse:
    text, model = gemini_client.generate_json(_prompt(req))
    try:
        data = json.loads(text)
    except json.JSONDecodeError as e:
        raise LlmError(f"Mô hình trả JSON không hợp lệ: {e}") from e
    if isinstance(data, dict):  # một số mô hình bọc trong {"ranked": [...]}
        data = data.get("ranked") or data.get("candidates") or []
    allowed = {c.id for c in req.candidates}
    seen: set[str] = set()
    out: list[RankedItem] = []
    for item in data if isinstance(data, list) else []:
        if not isinstance(item, dict):
            continue
        cid = str(item.get("id", ""))
        if cid not in allowed or cid in seen:
            continue  # chặn id ảo / trùng
        seen.add(cid)
        reasons = [str(r) for r in (item.get("reasons") or []) if str(r).strip()][:4]
        try:
            score = int(item.get("score", 80))
        except (TypeError, ValueError):
            score = 80
        out.append(RankedItem(id=cid, score=min(98, max(50, score)), reasons=reasons))
    if not out:
        raise LlmError("Mô hình không xếp hạng được ứng viên nào hợp lệ.")
    return RankResponse(ranked=out, model=model)
