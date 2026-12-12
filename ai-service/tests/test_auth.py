from fastapi.testclient import TestClient

from app.main import app

client = TestClient(app)


def test_health_open():
    assert client.get("/health").status_code == 200


def test_chat_requires_key(monkeypatch):
    monkeypatch.setenv("AI_SERVICE_KEY", "k")
    body = {"context": {"store_name": "S", "today": "2026-11-17", "user": {"id": 1, "display_name": "A", "role": "MANAGER"}}, "messages": [{"role": "user", "content": "hi"}]}
    assert client.post("/chat", json=body).status_code == 401
    assert client.post("/chat", json=body, headers={"X-Service-Key": "bad"}).status_code == 401
