"""Nghiệp vụ trò chuyện: hội thoại, hạn mức lượt hỏi, xử lý câu hỏi ở luồng nền để API luôn trả lời ngay."""

from __future__ import annotations

import json
import logging
import threading
from dataclasses import asdict
from concurrent.futures import ThreadPoolExecutor
from datetime import datetime, timedelta, timezone

from . import db, kv, upstream
from .auth import Identity
from .config import settings
from .errors import ApiError

log = logging.getLogger("chatbot")
VN = timezone(timedelta(hours=7))
STALE_SECONDS = 150
_pool: ThreadPoolExecutor | None = None


def pool() -> ThreadPoolExecutor:
    global _pool
    if _pool is None:
        _pool = ThreadPoolExecutor(max_workers=max(1, settings.workers), thread_name_prefix="chat")
    return _pool


def now_utc() -> datetime:
    return datetime.now(timezone.utc)


def iso(dt: datetime | str) -> str:
    if isinstance(dt, str):
        dt = datetime.fromisoformat(dt)
    return dt.astimezone(timezone.utc).strftime("%Y-%m-%dT%H:%M:%S+00:00")


def today_vn() -> str:
    return now_utc().astimezone(VN).strftime("%Y-%m-%d")


def msg_dto(r) -> dict:
    return {
        "id": r["id"],
        "conversation_id": r["conversation_id"],
        "role": r["role"],
        "content": r["content"] or "",
        "blocks": json.loads(r["blocks"]) if r["blocks"] else None,
        "status": r["status"],
        "error_code": r["error_code"],
        "created_at": iso(r["created_at"]),
    }


def recover_stuck() -> None:
    """Khi khởi động lại, câu hỏi đang dở dang của lần chạy trước coi như thất bại để giao diện không chờ mãi.
    Có Redis thì việc đang xếp hàng (PENDING) vẫn còn trong hàng đợi nên được giữ lại; chỉ việc đang chạy (RUNNING) bị đánh dấu lỗi."""
    states = "('RUNNING')" if kv.get() is not None else "('PENDING','RUNNING')"
    db.conn().execute(
        f"UPDATE messages SET status='FAILED', error_code='AI_UNAVAILABLE', completed_at=? WHERE role='ASSISTANT' AND status IN {states}",
        (now_utc().isoformat(),),
    )


def _usage_key(who: Identity, day: str) -> str:
    return f"chatbot:usage:{who.user_id}:{day}"


def _used(who: Identity) -> int:
    r = kv.get()
    if r is not None:
        try:
            return int(r.get(_usage_key(who, today_vn())) or 0)
        except Exception:  # noqa: BLE001  Redis lỗi giữa chừng: dùng số đếm trong SQLite
            log.warning("Redis lỗi khi đọc lượt hỏi, dùng SQLite")
    row = db.conn().execute("SELECT count FROM usage WHERE user_id=? AND day=?", (who.user_id, today_vn())).fetchone()
    return row["count"] if row else 0


def usage(who: Identity) -> dict:
    used = _used(who)
    return {"used_today": used, "daily_limit": settings.daily_limit, "available": used < settings.daily_limit}


def _consume_redis(who: Identity, day: str) -> bool | None:
    """Tăng bộ đếm trong Redis một cách nguyên tử. True = còn hạn mức, False = hết, None = Redis không dùng được."""
    r = kv.get()
    if r is None:
        return None
    try:
        key = _usage_key(who, day)
        n = r.incr(key)
        if n == 1:
            r.expire(key, 3 * 86400)
        if n > settings.daily_limit:
            r.decr(key)
            return False
        return True
    except Exception:  # noqa: BLE001
        log.warning("Redis lỗi khi đếm lượt hỏi, dùng SQLite")
        return None


def conversations(who: Identity) -> list[dict]:
    rows = db.conn().execute(
        "SELECT id, title, updated_at FROM conversations WHERE user_id=? ORDER BY updated_at DESC, id DESC LIMIT 100", (who.user_id,)
    ).fetchall()
    return [{"id": r["id"], "title": r["title"], "updated_at": iso(r["updated_at"])} for r in rows]


def _own_conversation(c, who: Identity, cid: int):
    row = c.execute("SELECT id FROM conversations WHERE id=? AND user_id=?", (cid, who.user_id)).fetchone()
    if not row:
        raise ApiError(404, "NOT_FOUND")
    return row


def _fail_stale(c, cid: int) -> None:
    limit = (now_utc() - timedelta(seconds=STALE_SECONDS)).isoformat()
    c.execute(
        "UPDATE messages SET status='FAILED', error_code='AI_UNAVAILABLE', completed_at=? "
        "WHERE conversation_id=? AND role='ASSISTANT' AND status IN ('PENDING','RUNNING') AND created_at < ?",
        (now_utc().isoformat(), cid, limit),
    )


def messages(who: Identity, cid: int) -> list[dict]:
    c = db.conn()
    _own_conversation(c, who, cid)
    _fail_stale(c, cid)
    return [msg_dto(r) for r in c.execute("SELECT * FROM messages WHERE conversation_id=? ORDER BY id", (cid,)).fetchall()]


def message(who: Identity, mid: int) -> dict:
    c = db.conn()
    r = c.execute("SELECT * FROM messages WHERE id=? AND user_id=?", (mid, who.user_id)).fetchone()
    if not r:
        raise ApiError(404, "NOT_FOUND")
    _fail_stale(c, r["conversation_id"])
    return msg_dto(c.execute("SELECT * FROM messages WHERE id=?", (mid,)).fetchone())


def delete_conversation(who: Identity, cid: int) -> None:
    c = db.conn()
    _own_conversation(c, who, cid)
    c.execute("DELETE FROM conversations WHERE id=? AND user_id=?", (cid, who.user_id))


def clear_conversations(who: Identity) -> None:
    db.conn().execute("DELETE FROM conversations WHERE user_id=?", (who.user_id,))


def send(who: Identity, conversation_id: int | None, content: str) -> dict:
    content = content.strip()
    if not content:
        raise ApiError(422, "VALIDATION_FAILED", "Nhập câu hỏi.")
    day, ts = today_vn(), now_utc().isoformat()
    ok = _consume_redis(who, day)  # Redis là nguồn đếm chính khi bật
    if ok is False:
        raise ApiError(429, "AI_QUOTA_EXCEEDED")
    try:
        with db.tx() as c:
            if ok is None:
                row = c.execute("SELECT count FROM usage WHERE user_id=? AND day=?", (who.user_id, day)).fetchone()
                if (row["count"] if row else 0) >= settings.daily_limit:
                    raise ApiError(429, "AI_QUOTA_EXCEEDED")
            if conversation_id:
                _own_conversation(c, who, conversation_id)
                cid = conversation_id
                c.execute("UPDATE conversations SET updated_at=? WHERE id=?", (ts, cid))
            else:
                cid = c.execute(
                    "INSERT INTO conversations(user_id, title, created_at, updated_at) VALUES (?,?,?,?)", (who.user_id, content[:60], ts, ts)
                ).lastrowid
            if ok is None:
                c.execute(
                    "INSERT INTO usage(user_id, day, count) VALUES (?,?,1) ON CONFLICT(user_id, day) DO UPDATE SET count = count + 1", (who.user_id, day)
                )
            um = c.execute(
                "INSERT INTO messages(conversation_id, user_id, role, status, content, created_at, completed_at) VALUES (?,?,'USER','DONE',?,?,?)",
                (cid, who.user_id, content, ts, ts),
            ).lastrowid
            am = c.execute(
                "INSERT INTO messages(conversation_id, user_id, role, status, created_at) VALUES (?,?,'ASSISTANT','PENDING',?)", (cid, who.user_id, ts)
            ).lastrowid
    except Exception:
        if ok:  # đã trừ lượt trong Redis nhưng chưa tạo được tin nhắn: hoàn lại
            try:
                kv.get().decr(_usage_key(who, day))
            except Exception:  # noqa: BLE001
                pass
        raise
    enqueue(who, cid, am)
    c = db.conn()
    return {
        "conversation_id": cid,
        "user_message": msg_dto(c.execute("SELECT * FROM messages WHERE id=?", (um,)).fetchone()),
        "assistant_message": msg_dto(c.execute("SELECT * FROM messages WHERE id=?", (am,)).fetchone()),
    }


def _answer(who: Identity, cid: int, assistant_id: int) -> None:
    """Chạy ở luồng nền: gọi AI rồi ghi kết quả. Mọi lỗi đều chuyển thành trạng thái FAILED, không làm sập tiến trình."""
    c = db.conn()
    try:
        if c.execute("UPDATE messages SET status='RUNNING' WHERE id=? AND status='PENDING'", (assistant_id,)).rowcount == 0:
            return
        rows = c.execute(
            "SELECT role, content FROM messages WHERE conversation_id=? AND id<? AND status='DONE' ORDER BY id DESC LIMIT 10", (cid, assistant_id)
        ).fetchall()[::-1]
        hist = [{"role": "user" if r["role"] == "USER" else "assistant", "content": r["content"]} for r in rows if r["content"]]
        while hist and hist[0]["role"] != "user":
            hist.pop(0)
        text, model, blocks = upstream.ask(who, today_vn(), hist)
        c.execute("UPDATE messages SET status='DONE', content=?, model=?, blocks=?, completed_at=? WHERE id=?", (text, model, json.dumps(blocks, ensure_ascii=False) if blocks else None, now_utc().isoformat(), assistant_id))
    except Exception as e:  # noqa: BLE001
        code = e.code if isinstance(e, ApiError) else "AI_UNAVAILABLE"
        log.warning("Câu hỏi %s lỗi: %s", assistant_id, e)
        try:
            c.execute("UPDATE messages SET status='FAILED', error_code=?, completed_at=? WHERE id=?", (code, now_utc().isoformat(), assistant_id))
        except Exception:  # noqa: BLE001
            log.exception("Không ghi được trạng thái lỗi")


# ---------- Hàng đợi ----------
QUEUE_KEY = "chatbot:queue"
_consumers_started = False


def enqueue(who: Identity, cid: int, assistant_id: int) -> None:
    """Có Redis: đẩy việc vào danh sách Redis (bền qua khởi động lại, nhiều tiến trình chatbot dùng chung). Không: luồng nền trong tiến trình."""
    r = kv.get()
    if r is not None:
        try:
            r.rpush(QUEUE_KEY, json.dumps({"who": asdict(who), "cid": cid, "mid": assistant_id}, ensure_ascii=False))
            return
        except Exception:  # noqa: BLE001
            log.warning("Redis lỗi khi xếp hàng, chạy ngay trong tiến trình")
    pool().submit(_answer, who, cid, assistant_id)


def _consume_loop() -> None:
    while True:
        r = kv.get()
        if r is None:
            threading.Event().wait(5)
            continue
        try:
            item = r.blpop(QUEUE_KEY, timeout=5)
        except Exception as e:  # noqa: BLE001
            log.warning("Redis lỗi khi đọc hàng đợi: %s", e)
            threading.Event().wait(2)
            continue
        if not item:
            continue
        try:
            j = json.loads(item[1])
            _answer(Identity(**j["who"]), int(j["cid"]), int(j["mid"]))
        except Exception:  # noqa: BLE001
            log.exception("Việc trong hàng đợi lỗi")


def start_consumers() -> None:
    """Gọi một lần khi khởi động. Chỉ chạy khi có Redis; mỗi luồng lấy việc từ hàng đợi Redis."""
    global _consumers_started
    if _consumers_started or kv.get() is None:
        return
    _consumers_started = True
    for i in range(max(1, settings.workers)):
        threading.Thread(target=_consume_loop, name=f"chat-q{i}", daemon=True).start()
    log.info("Hàng đợi Redis: %d luồng xử lý", max(1, settings.workers))
