import os
import tempfile
import time

os.environ["CHATBOT_SECRET"] = "test-secret"
os.environ["CHATBOT_DB"] = os.path.join(tempfile.mkdtemp(), "t.db")
os.environ["CHATBOT_DAILY_LIMIT"] = "3"

from fastapi.testclient import TestClient  # noqa: E402

from app import auth, service, upstream  # noqa: E402
from app.main import app  # noqa: E402

client = TestClient(app)


def token(uid=1, role="MANAGER", exp=None):
    return auth.sign(
        {"sub": uid, "name": "Quản lý", "role": role, "store": "Quán", "shifts": [{"code": "MORNING", "name": "Ca sáng"}], "exp": exp or int(time.time()) + 600}
    )


def h(**kw):
    return {"Authorization": f"Bearer {token(**kw)}"}


def wait_done(mid, headers):
    for _ in range(60):
        m = client.get(f"/messages/{mid}", headers=headers).json()["data"]
        if m["status"] in ("DONE", "FAILED"):
            return m
        time.sleep(0.05)
    raise AssertionError("quá lâu")


def test_auth_required_and_staff_rejected():
    assert client.get("/usage").status_code == 401
    assert client.get("/usage", headers={"Authorization": "Bearer x.y.z"}).status_code == 401
    assert client.get("/usage", headers=h(exp=1)).status_code == 401
    assert client.get("/usage", headers=h(role="STAFF")).status_code == 403
    assert client.get("/usage", headers=h()).status_code == 200


def test_chat_flow_quota_and_delete(monkeypatch):
    monkeypatch.setattr(upstream, "ask", lambda who, today, hist: (f"Trả lời: {hist[-1]['content']}", "fake", [{"type": "text", "text": "x"}]))
    hd = h(uid=7)
    r = client.post("/messages", json={"content": "Xin chào"}, headers=hd)
    assert r.status_code == 202
    d = r.json()["data"]
    m = wait_done(d["assistant_message"]["id"], hd)
    assert m["status"] == "DONE" and m["content"] == "Trả lời: Xin chào"
    cid = d["conversation_id"]
    assert [x["role"] for x in client.get(f"/conversations/{cid}/messages", headers=hd).json()["data"]] == ["USER", "ASSISTANT"]
    assert client.get(f"/conversations/{cid}/messages", headers=h(uid=8)).status_code == 404
    assert client.delete(f"/conversations/{cid}", headers=hd).status_code == 200
    assert client.get("/conversations", headers=hd).json()["data"] == []
    assert client.get("/usage", headers=hd).json()["data"]["used_today"] == 1
    for _ in range(2):
        client.post("/messages", json={"content": "a"}, headers=hd)
    assert client.post("/messages", json={"content": "b"}, headers=hd).status_code == 429


def test_upstream_failure_marks_failed(monkeypatch):
    def boom(*a, **k):
        raise service.ApiError(502, "AI_UNAVAILABLE")

    monkeypatch.setattr(upstream, "ask", boom)
    hd = h(uid=9)
    d = client.post("/messages", json={"content": "hỏi"}, headers=hd).json()["data"]
    m = wait_done(d["assistant_message"]["id"], hd)
    assert m["status"] == "FAILED" and m["error_code"] == "AI_UNAVAILABLE"


def _use_fake_redis(monkeypatch):
    import fakeredis

    from app import kv

    srv = fakeredis.FakeServer()
    monkeypatch.setenv("REDIS_URL", "redis://fake:6379/0")
    monkeypatch.setattr("redis.Redis.from_url", lambda *a, **k: fakeredis.FakeRedis(server=srv, decode_responses=True))
    kv.reset()
    return kv.get()


def test_redis_quota_and_queue(monkeypatch):
    r = _use_fake_redis(monkeypatch)
    assert r is not None
    monkeypatch.setattr(upstream, "ask", lambda who, today, hist: ("Có Redis", "fake", None))
    hd = h(uid=21)
    d = client.post("/messages", json={"content": "câu 1"}, headers=hd).json()["data"]
    # việc nằm trong hàng đợi Redis cho tới khi có consumer xử lý
    assert r.llen(service.QUEUE_KEY) == 1
    assert client.get(f"/messages/{d['assistant_message']['id']}", headers=hd).json()["data"]["status"] == "PENDING"
    item = r.blpop(service.QUEUE_KEY, timeout=1)
    import json as _j

    j = _j.loads(item[1])
    service._answer(service.Identity(**j["who"]), j["cid"], j["mid"])
    assert wait_done(d["assistant_message"]["id"], hd)["content"] == "Có Redis"
    assert client.get("/usage", headers=hd).json()["data"]["used_today"] == 1
    assert r.get(service._usage_key(service.Identity(21, "", "MANAGER", ""), service.today_vn())) == "1"
    for _ in range(2):
        assert client.post("/messages", json={"content": "a"}, headers=hd).status_code == 202
    assert client.post("/messages", json={"content": "b"}, headers=hd).status_code == 429
    assert client.get("/usage", headers=hd).json()["data"]["used_today"] == 3  # lần bị từ chối được hoàn lại
    kv_reset = __import__("app.kv", fromlist=["reset"])
    kv_reset.reset()
    monkeypatch.delenv("REDIS_URL", raising=False)


def test_redis_consumer_end_to_end(monkeypatch):
    r = _use_fake_redis(monkeypatch)
    monkeypatch.setattr(upstream, "ask", lambda who, today, hist: ("Từ consumer", "fake", None))
    monkeypatch.setattr(service, "_consumers_started", False)
    service.start_consumers()
    hd = h(uid=22)
    d = client.post("/messages", json={"content": "hỏi"}, headers=hd).json()["data"]
    assert wait_done(d["assistant_message"]["id"], hd)["content"] == "Từ consumer"
    import app.kv as kvm

    kvm.reset()
    monkeypatch.delenv("REDIS_URL", raising=False)
