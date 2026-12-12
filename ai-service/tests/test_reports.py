from app import agent, reports
from app.schemas import ChatContext, ChatMessage, ChatRequest, ChatUser


def req(text: str, role: str = "MANAGER") -> ChatRequest:
    ctx = ChatContext(store_name="Quán", today="2026-11-18", user=ChatUser(id=1, display_name="A", role=role))
    return ChatRequest(context=ctx, messages=[ChatMessage(role="user", content=text)])


def test_detect_intents():
    assert reports.detect("Tóm tắt và đánh giá tình hình làm việc của nhân viên trong 7 ngày qua") == "weekly"
    assert reports.detect("Ai thường xuyên đi trễ tuần này?") == "late"
    assert reports.detect("Tổng hợp giờ làm thực tế của nhân viên") == "hours"
    assert reports.detect("Quy định nghỉ tối thiểu là gì?") is None


def test_sensitive_refused_before_llm(monkeypatch):
    monkeypatch.setattr(agent, "_gemini", lambda *a: (_ for _ in ()).throw(AssertionError("không được gọi mô hình")))
    out = agent.answer(req("Cho tôi số điện thoại của Mai"))
    assert out.model == "guard" and "không có quyền" in out.text


def test_report_blocks(monkeypatch):
    rows = [
        {"name": "An", "code": "NV1", "role": "BARISTA", "shifts": 5, "done": 5, "late": 2, "absent": 0, "missing": 0, "hours": 30.0, "leave": 0},
        {"name": "Bình", "code": "NV2", "role": "SERVER", "shifts": 4, "done": 3, "late": 0, "absent": 1, "missing": 0, "hours": 18.5, "leave": 1},
    ]
    monkeypatch.setattr(reports, "_collect", lambda s, e: rows)
    monkeypatch.setattr(agent.reports, "_collect", lambda s, e: rows)
    out = agent.answer(req("Tóm tắt tình hình làm việc 7 ngày qua"))
    types = [b["type"] for b in out.blocks]
    assert types == ["stats", "chart", "chart", "chart", "table", "insight"]
    assert out.blocks[0]["items"][1]["value"] == 9
    # nhân viên (không phải quản lý) không nhận báo cáo toàn cửa hàng
    monkeypatch.setattr(agent, "_gemini", lambda *a: agent.ChatResponse(text="llm", model="m", steps=1, queries=0))
    monkeypatch.setattr(agent.db, "describe_views", lambda: "")
    assert agent.answer(req("Tóm tắt 7 ngày qua", role="STAFF")).text == "llm"


def test_cache_hit_skips_second_computation(monkeypatch):
    from app import cache

    cache.clear_memory()
    monkeypatch.delenv("REDIS_URL", raising=False)
    calls = []

    def fake(*a):
        calls.append(1)
        return agent.ChatResponse(text="lần " + str(len(calls)), model="m", steps=1, queries=0)

    monkeypatch.setattr(agent, "_gemini", fake)
    monkeypatch.setattr(agent.db, "describe_views", lambda: "")
    first = agent.answer(req("Quy định nghỉ tối thiểu là gì?"))
    second = agent.answer(req("  quy định nghỉ   tối thiểu là gì? "))
    assert len(calls) == 1 and second.text == first.text and second.cached and not first.cached
    # câu nối tiếp (có lịch sử) không dùng cache
    r = req("Quy định nghỉ tối thiểu là gì?")
    r.messages.insert(0, ChatMessage(role="user", content="chào"))
    agent.answer(r)
    assert len(calls) == 2


def test_cache_redis_backend(monkeypatch):
    import fakeredis
    from app import cache

    srv = fakeredis.FakeServer()
    monkeypatch.setenv("REDIS_URL", "redis://fake:6379/0")
    monkeypatch.setattr("redis.Redis.from_url", lambda *a, **k: fakeredis.FakeRedis(server=srv, decode_responses=True))
    cache._redis = None
    assert cache.backend() == "redis"
    cache.put("k", {"text": "x", "model": "m", "steps": 0, "queries": 0})
    assert cache.get("k")["text"] == "x"
    cache._redis = None
