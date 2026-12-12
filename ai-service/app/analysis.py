"""Trợ lý quản lý: phân tích số liệu THẬT do backend truy vấn từ MySQL rồi trình bày bằng các khối hiển thị.

Mô hình không đọc database và không tự tạo số liệu: backend gửi sẵn `facts` đã lọc dữ liệu nhạy cảm.
"""

from __future__ import annotations

import json
from typing import Any

from pydantic import BaseModel, Field

from .llm import gemini_client
from .llm.errors import LlmError

ALLOWED_BLOCKS = {"text", "list", "chart", "table", "stats", "bars", "insight", "actions", "link", "source"}


class AnalyzeRequest(BaseModel):
    question: str = Field(min_length=1, max_length=1000)
    topic: str = ""
    facts: Any = None
    now: str = ""
    week_start: str = ""
    week_end: str = ""
    last_employee_name: str | None = None
    last_employee_id: str | None = None
    history: list[dict] = []


class AnalyzeResponse(BaseModel):
    text: str
    blocks: list[dict]
    suggestions: list[str]
    model: str


def _prompt(req: AnalyzeRequest) -> str:
    facts = json.dumps(req.facts, ensure_ascii=False, default=str)
    if len(facts) > 60000:  # tránh vượt giới hạn ngữ cảnh
        facts = facts[:60000] + "...(đã cắt bớt)"
    ctx = ""
    if req.last_employee_name:
        ctx = f"\n[NGỮ CẢNH GẦN NHẤT]\n- Nhân viên vừa nhắc tới: {req.last_employee_name} (Mã: {req.last_employee_id})\n"
    hist = ""
    if req.history:
        lines = []
        for m in req.history[-6:]:
            role = "Quản lý" if m.get("role") in ("user", "manager") else "Trợ lý"
            content = str(m.get("content") or m.get("text") or "")[:300]
            if content:
                lines.append(f"- {role}: {content}")
        if lines:
            hist = "\n[LỊCH SỬ HỘI THOẠI GẦN ĐÂY]\n" + "\n".join(lines) + "\n"
    return f"""Bạn là Trợ lý AI Quản lý Nhân sự của hệ thống Smart Scheduling (cửa hàng bán lẻ / F&B).
Thời gian hiện tại: {req.now}. Tuần hiện tại: {req.week_start} đến {req.week_end}.

[DỮ LIỆU THẬT TỪ HỆ THỐNG - chủ đề: {req.topic}]
{facts}
{ctx}{hist}
[CÂU HỎI CỦA QUẢN LÝ]
"{req.question}"

[YÊU CẦU]
1. Chỉ dùng số liệu trong phần DỮ LIỆU THẬT. Tuyệt đối không bịa tên nhân viên hay con số. Dữ liệu thiếu thì nói rõ là chưa có.
2. Không trả về mật khẩu, token, mức lương, tiền thưởng, số điện thoại, địa chỉ hay thông tin cá nhân nhạy cảm.
3. Tách rõ SỰ THẬT (từ dữ liệu) và PHÂN TÍCH / KHUYẾN NGHỊ (rủi ro, nguyên nhân, đề xuất điều hành thiết thực).
4. Câu hỏi về một nhân viên cụ thể: trả lời trực tiếp, cô đọng 1-2 câu.
5. Trả lời bằng tiếng Việt, ngắn gọn, chuyên nghiệp.
6. Chỉ trả về JSON hợp lệ (không markdown), đúng dạng:
{{
  "text": "Câu tóm tắt ngắn",
  "blocks": [
    {{"type": "text", "text": "Phân tích chi tiết..."}},
    {{"type": "table", "title": "Tiêu đề", "columns": ["Cột 1", "Cột 2"], "rows": [["a", "b"]]}},
    {{"type": "insight", "title": "Khuyến nghị điều hành", "text": "Đề xuất cụ thể...", "tone": "info"}}
  ],
  "suggestions": ["Câu hỏi gợi ý 1", "Câu hỏi gợi ý 2"]
}}
Các loại block được phép: text, list (items: [chuỗi]), table, insight (tone: info|warning|success), stats (items: [{{label, display}}])."""


def analyze(req: AnalyzeRequest) -> AnalyzeResponse:
    text, model = gemini_client.generate_json(_prompt(req), max_tokens=4096)
    try:
        data = json.loads(text)
    except json.JSONDecodeError as e:
        raise LlmError(f"Mô hình trả JSON không hợp lệ: {e}") from e
    if not isinstance(data, dict) or not isinstance(data.get("blocks"), list):
        raise LlmError("Phản hồi của mô hình thiếu khối hiển thị.")
    blocks = [b for b in data["blocks"] if isinstance(b, dict) and b.get("type") in ALLOWED_BLOCKS]
    if not blocks:
        raise LlmError("Mô hình không trả về khối hiển thị hợp lệ.")
    suggestions = [str(s) for s in (data.get("suggestions") or []) if str(s).strip()][:4]
    return AnalyzeResponse(text=str(data.get("text") or ""), blocks=blocks, suggestions=suggestions, model=model)
