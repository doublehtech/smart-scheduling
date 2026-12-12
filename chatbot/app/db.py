"""Lưu lịch sử trò chuyện bằng SQLite (một file trong chatbot/data/), tách hẳn khỏi cơ sở dữ liệu của backend."""

from __future__ import annotations

import sqlite3
import threading
from contextlib import contextmanager

from .config import settings

_local = threading.local()

SCHEMA = """
CREATE TABLE IF NOT EXISTS conversations (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  title TEXT NOT NULL,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_conv_user ON conversations(user_id, updated_at);
CREATE TABLE IF NOT EXISTS messages (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  conversation_id INTEGER NOT NULL REFERENCES conversations(id) ON DELETE CASCADE,
  user_id INTEGER NOT NULL,
  role TEXT NOT NULL,
  status TEXT NOT NULL,
  content TEXT NOT NULL DEFAULT '',
  error_code TEXT,
  model TEXT,
  created_at TEXT NOT NULL,
  completed_at TEXT
);
CREATE INDEX IF NOT EXISTS ix_msg_conv ON messages(conversation_id, id);
-- Đếm lượt hỏi tách riêng để xoá lịch sử không làm lượt hỏi trong ngày được hoàn lại.
CREATE TABLE IF NOT EXISTS usage (
  user_id INTEGER NOT NULL,
  day TEXT NOT NULL,
  count INTEGER NOT NULL DEFAULT 0,
  PRIMARY KEY (user_id, day)
);
"""


def conn() -> sqlite3.Connection:
    c = getattr(_local, "c", None)
    path = str(settings.db_path)
    if c is None or getattr(_local, "path", None) != path:
        settings.db_path.parent.mkdir(parents=True, exist_ok=True)
        c = sqlite3.connect(path, timeout=15, isolation_level=None)
        c.row_factory = sqlite3.Row
        c.execute("PRAGMA journal_mode=WAL")
        c.execute("PRAGMA foreign_keys=ON")
        c.executescript(SCHEMA)
        cols = {r[1] for r in c.execute("PRAGMA table_info(messages)")}
        if "blocks" not in cols:  # nâng cấp CSDL cũ: thêm cột lưu khối hiển thị (JSON)
            c.execute("ALTER TABLE messages ADD COLUMN blocks TEXT")
        _local.c, _local.path = c, path
    return c


@contextmanager
def tx():
    c = conn()
    c.execute("BEGIN IMMEDIATE")
    try:
        yield c
        c.execute("COMMIT")
    except Exception:
        c.execute("ROLLBACK")
        raise
