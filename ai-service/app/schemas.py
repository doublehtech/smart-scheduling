from __future__ import annotations

from typing import Literal

from pydantic import BaseModel, Field


class ChatUser(BaseModel):
    id: int
    display_name: str
    role: str


class ShiftInfo(BaseModel):
    code: str
    name: str


class ChatContext(BaseModel):
    store_name: str
    today: str
    shifts: list[ShiftInfo] = []
    user: ChatUser


class ChatMessage(BaseModel):
    role: Literal["user", "assistant"]
    content: str = Field(max_length=4000)


class ChatRequest(BaseModel):
    context: ChatContext
    messages: list[ChatMessage] = Field(min_length=1, max_length=30)


class ChatResponse(BaseModel):
    text: str
    model: str
    steps: int
    queries: int
    blocks: list[dict] | None = None
    cached: bool = False
