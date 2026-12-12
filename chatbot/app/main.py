"""
Chatbot chạy độc lập (FastAPI, cổng 8004): lưu hội thoại, hạn mức lượt hỏi và xử lý câu hỏi ở luồng nền.
Trình duyệt gọi thẳng dịch vụ này bằng thẻ ngắn hạn do backend ký, nên chat không đi qua backend và không làm nghẽn web.

  GET    /health
  GET    /usage
  GET    /conversations                  DELETE /conversations   (xoá tất cả)
  GET    /conversations/{id}/messages    DELETE /conversations/{id}
  POST   /messages {conversation_id, content}  -> 202
  GET    /messages/{id}
"""

from __future__ import annotations

import logging
from contextlib import asynccontextmanager

import uvicorn
from fastapi import Depends, FastAPI, Request
from fastapi.responses import JSONResponse
from pydantic import BaseModel, Field

from . import kv, service
from .auth import Identity, current_identity
from .config import settings
from .errors import ApiError

logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(message)s")


@asynccontextmanager
async def lifespan(_: FastAPI):
    service.recover_stuck()
    service.start_consumers()
    yield


app = FastAPI(title="Smart Scheduling Chatbot", version="1.0.0", lifespan=lifespan)


@app.exception_handler(ApiError)
async def _api_error(_: Request, e: ApiError):
    return JSONResponse(status_code=e.status, content={"error": {"code": e.code, "message": e.message}})


class SendBody(BaseModel):
    conversation_id: int | None = None
    content: str = Field(min_length=1, max_length=500)


@app.get("/health")
def health():
    return {"status": "ok", "service": "chatbot", "secret_configured": bool(settings.secret), "ai_service": settings.ai_url, "redis": kv.get() is not None}


@app.get("/usage")
def usage(who: Identity = Depends(current_identity)):
    return {"data": service.usage(who)}


@app.get("/conversations")
def conversations(who: Identity = Depends(current_identity)):
    return {"data": service.conversations(who)}


@app.delete("/conversations")
def clear(who: Identity = Depends(current_identity)):
    service.clear_conversations(who)
    return {"data": {"deleted": True}}


@app.delete("/conversations/{cid}")
def delete_one(cid: int, who: Identity = Depends(current_identity)):
    service.delete_conversation(who, cid)
    return {"data": {"deleted": True}}


@app.get("/conversations/{cid}/messages")
def messages(cid: int, who: Identity = Depends(current_identity)):
    return {"data": service.messages(who, cid)}


@app.post("/messages", status_code=202)
def send(body: SendBody, who: Identity = Depends(current_identity)):
    return {"data": service.send(who, body.conversation_id, body.content)}


@app.get("/messages/{mid}")
def message(mid: int, who: Identity = Depends(current_identity)):
    return {"data": service.message(who, mid)}


if __name__ == "__main__":
    uvicorn.run("app.main:app", host=settings.host, port=settings.port)
