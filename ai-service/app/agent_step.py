"""Một bước của trợ lý có công cụ (function calling).

Dịch vụ này KHÔNG chạy công cụ và KHÔNG đọc database: backend gửi lịch sử hội thoại + danh sách công cụ cho phép,
nhận lại yêu cầu gọi công cụ (hoặc câu trả lời cuối), tự chạy công cụ an toàn rồi gửi tiếp kết quả ở bước sau.
"""

from __future__ import annotations

from typing import Any

from pydantic import BaseModel, Field

from .llm import gemini_client
from .llm.errors import LlmError


class AgentStepRequest(BaseModel):
    system: str = Field(min_length=1, max_length=12000)
    contents: list[dict] = Field(min_length=1, max_length=60)
    tools: list[dict] = Field(default_factory=list, max_length=40)


class ToolCall(BaseModel):
    name: str
    args: dict = {}


class AgentStepResponse(BaseModel):
    parts: list[dict]
    calls: list[ToolCall]
    text: str
    model: str


def _declaration(tool: dict) -> dict[str, Any]:
    """Đổi định dạng công cụ của backend ({name, description, parameters:{tên:{type,enum,required,description}}}) sang Gemini."""
    props: dict[str, Any] = {}
    required: list[str] = []
    for key, spec in (tool.get("parameters") or {}).items():
        if not isinstance(spec, dict):
            continue
        p: dict[str, Any] = {"type": str(spec.get("type", "string")).upper(), "description": str(spec.get("description", ""))}
        if spec.get("enum"):
            p["enum"] = [str(x) for x in spec["enum"]]
        props[key] = p
        if spec.get("required"):
            required.append(key)
    decl: dict[str, Any] = {"name": tool["name"], "description": tool.get("description", "")}
    if props:
        decl["parameters"] = {"type": "OBJECT", "properties": props, **({"required": required} if required else {})}
    return decl


def step(req: AgentStepRequest) -> AgentStepResponse:
    decls = [_declaration(t) for t in req.tools if isinstance(t, dict) and t.get("name")]
    data, model = gemini_client.generate_with_tools(req.system, req.contents, decls)
    cands = data.get("candidates") or []
    if not cands:
        reason = (data.get("promptFeedback") or {}).get("blockReason", "không có phản hồi")
        raise LlmError(f"Mô hình không trả lời được ({reason}).")
    parts = (cands[0].get("content") or {}).get("parts") or []
    calls = [ToolCall(name=p["functionCall"].get("name", ""), args=p["functionCall"].get("args") or {}) for p in parts if "functionCall" in p]
    text = "\n".join(p.get("text", "") for p in parts if p.get("text") and not p.get("thought")).strip()
    return AgentStepResponse(parts=parts, calls=calls, text=text, model=model)
