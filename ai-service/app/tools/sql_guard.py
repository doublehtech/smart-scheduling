"""Kiểm tra câu SELECT do mô hình sinh ra trước khi chạy: một câu duy nhất, chỉ đọc, chỉ trên view ai_*, có LIMIT."""

from __future__ import annotations

import re

from ..config import settings

# Bảng gốc và bảng hệ thống không được xuất hiện trong câu truy vấn (view ai_* là tên khác nên vẫn dùng được).
FORBIDDEN_TABLES = {
    "information_schema", "mysql", "performance_schema", "sys", "ai_messages", "audit_logs", "backup_runs", "notifications",
    "migrations", "sessions", "cache", "jobs", "assignment_changes",
    "users", "assignments", "schedules", "attendances", "availabilities", "open_shifts", "requests", "payroll_periods", "payroll_lines", "wage_history", "stores",
}
BANNED_WORDS = {
    "insert", "update", "delete", "drop", "alter", "create", "truncate", "grant", "revoke", "replace", "merge", "call", "exec", "execute",
    "handler", "load", "into", "outfile", "dumpfile", "sleep", "benchmark", "load_file", "lock", "unlock", "set", "show", "describe",
    "explain", "use", "prepare", "rename", "for",
}
_STRING = re.compile(r"'(?:[^'\\]|\\.|'')*'", re.S)


class SqlRejected(ValueError):
    pass


def validate(sql: str) -> str:
    sql = sql.strip().rstrip("; \t\r\n")
    if not sql or len(sql) > 4000:
        raise SqlRejected("Câu truy vấn rỗng hoặc quá dài.")
    stripped = _STRING.sub("''", sql)  # bỏ nội dung chuỗi để phân tích từ khoá
    if re.search(r";|--|/\*|#|`|\"|\\|@", stripped):
        raise SqlRejected("Chỉ chấp nhận một câu SELECT, không có chú thích, dấu nháy kép hay biến.")
    if not re.match(r"\s*(select|with)\b", stripped, re.I):
        raise SqlRejected("Chỉ được dùng SELECT.")
    for tok in re.split(r"[^a-z0-9_]+", stripped.lower()):
        if tok and (tok in BANNED_WORDS or tok in FORBIDDEN_TABLES):
            raise SqlRejected(f"Không được dùng '{tok}'. Chỉ truy vấn các view ai_*.")
    if not re.search(r"\blimit\s+\d+", stripped, re.I):
        sql += f" LIMIT {settings.max_rows + 1}"
    return sql
