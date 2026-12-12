"""
Dịch vụ AI (FastAPI), tách khỏi backend. Backend Laravel gọi qua mạng nội bộ + X-Service-Key; khoá API mô hình và tài khoản DB chỉ đọc nằm ở đây.

  POST /chat    {context, messages} → {text, model, steps, queries}
  POST /rank-replacements {shift, candidates} → {ranked[], model}
  POST /analyze {question, topic, facts, ...} → {text, blocks[], suggestions[], model}
  GET  /health  trạng thái cấu hình (không lộ khoá)
"""

from __future__ import annotations

import logging
import os

import uvicorn
from fastapi import Depends, FastAPI
from fastapi.responses import JSONResponse

from . import agent, agent_step, analysis, cache, suggestions
from .auth import require_service_key
from .config import settings
from .llm.errors import LlmError
from .schemas import ChatRequest, ChatResponse

logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(message)s")
log = logging.getLogger("ai-service")
VERSION = "1.0.0"
app = FastAPI(title="Smart Scheduling AI Service", version=VERSION)


@app.get("/health")
def health():
    return {"status": "ok", "version": VERSION, "provider": "gemini", "model": settings.model, "llm_configured": settings.llm_configured, "cache": cache.backend(), "db_user": settings.db_user}


@app.post("/chat", response_model=ChatResponse, dependencies=[Depends(require_service_key)])
def chat(req: ChatRequest):
    try:
        return agent.answer(req)
    except LlmError as e:
        log.warning("LLM lỗi: %s", e)
        return JSONResponse(status_code=502, content={"error": {"code": "AI_UNAVAILABLE", "message": str(e)}})
    except Exception as e:
        log.exception("chat lỗi")
        return JSONResponse(status_code=500, content={"error": {"code": "INTERNAL_ERROR", "message": str(e)[:200]}})


@app.post("/rank-replacements", response_model=suggestions.RankResponse, dependencies=[Depends(require_service_key)])
def rank_replacements(req: suggestions.RankRequest):
    """Xếp hạng người thay ca (backend gửi danh sách ứng viên đã lọc hợp lệ)."""
    try:
        return suggestions.rank(req)
    except LlmError as e:
        log.warning("rank-replacements lỗi: %s", e)
        return JSONResponse(status_code=502, content={"error": {"code": "AI_UNAVAILABLE", "message": str(e)}})
    except Exception as e:
        log.exception("rank-replacements lỗi")
        return JSONResponse(status_code=500, content={"error": {"code": "INTERNAL_ERROR", "message": str(e)[:200]}})


@app.post("/analyze", response_model=analysis.AnalyzeResponse, dependencies=[Depends(require_service_key)])
def analyze(req: analysis.AnalyzeRequest):
    """Trợ lý quản lý: phân tích số liệu thật do backend gửi, trả về các khối hiển thị."""
    try:
        return analysis.analyze(req)
    except LlmError as e:
        log.warning("analyze lỗi: %s", e)
        return JSONResponse(status_code=502, content={"error": {"code": "AI_UNAVAILABLE", "message": str(e)}})
    except Exception as e:
        log.exception("analyze lỗi")
        return JSONResponse(status_code=500, content={"error": {"code": "INTERNAL_ERROR", "message": str(e)[:200]}})


@app.post("/agent-step", response_model=agent_step.AgentStepResponse, dependencies=[Depends(require_service_key)])
def agent_step_endpoint(req: agent_step.AgentStepRequest):
    """Một bước trợ lý có công cụ: trả về yêu cầu gọi công cụ hoặc câu trả lời cuối (backend tự chạy công cụ)."""
    try:
        return agent_step.step(req)
    except LlmError as e:
        log.warning("agent-step lỗi: %s", e)
        return JSONResponse(status_code=502, content={"error": {"code": "AI_UNAVAILABLE", "message": str(e)}})
    except Exception as e:
        log.exception("agent-step lỗi")
        return JSONResponse(status_code=500, content={"error": {"code": "INTERNAL_ERROR", "message": str(e)[:200]}})


if __name__ == "__main__":
    uvicorn.run("app.main:app", host=os.environ.get("AI_HOST", "127.0.0.1"), port=int(os.environ.get("AI_PORT", "8003")))
