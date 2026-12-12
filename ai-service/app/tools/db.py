"""Truy cập DB chỉ đọc bằng tài khoản riêng (chỉ có SELECT trên view ai_*)."""

from __future__ import annotations

import datetime
import decimal
from typing import Any

import pymysql
import pymysql.cursors

from ..config import settings
from . import sql_guard

# Mô tả view để đưa vào lời nhắc hệ thống; cột lấy trực tiếp từ DB nên luôn khớp thực tế.
VIEW_DOCS = {
    "ai_users": "Nhân viên và quản lý",
    "ai_assignments": "Ca làm đang hiệu lực (phiên bản hiện hành của lịch, đã loại ca bị gỡ). schedule_status: DRAFT/PUBLISHED",
    "ai_schedules": "Lịch tuần (week_start là thứ Hai)",
    "ai_attendances": "Chấm công theo ca; late_minutes, overtime_minutes, paid_minutes",
    "ai_availabilities": "Giờ rảnh nhân viên đăng ký theo tuần (slots là JSON)",
    "ai_open_shifts": "Ca mở cho nhân viên nhận. status: OPEN/FILLED/CANCELLED",
    "ai_requests": "Đơn nghỉ phép (type=LEAVE) và đổi ca. status: PENDING/APPROVED/REJECTED/CANCELLED",
    "ai_payroll_periods": "Kỳ lương theo tháng",
    "ai_payroll_lines": "Dòng lương chi tiết theo ca (amount là đồng)",
    "ai_wage_history": "Lịch sử lương giờ",
    "ai_stores": "Thông tin cửa hàng",
}


def _connect():
    return pymysql.connect(
        host=settings.db_host, port=settings.db_port, user=settings.db_user, password=settings.db_password, database=settings.db_name,
        charset="utf8mb4", cursorclass=pymysql.cursors.DictCursor, autocommit=True, connect_timeout=3, read_timeout=10,
    )


def _plain(v: Any) -> Any:
    if isinstance(v, decimal.Decimal):
        return float(v) if v % 1 else int(v)
    if isinstance(v, (datetime.datetime, datetime.date, datetime.time, datetime.timedelta)):
        return str(v)
    if isinstance(v, bytes):
        return v.decode("utf-8", "replace")
    return v


def run_select(sql: str) -> dict[str, Any]:
    sql = sql_guard.validate(sql)
    conn = _connect()
    try:
        with conn.cursor() as cur:
            cur.execute("START TRANSACTION READ ONLY")
            cur.execute(f"SET SESSION MAX_EXECUTION_TIME = {int(settings.query_timeout_ms)}")
            try:
                cur.execute(sql)
                rows = cur.fetchmany(settings.max_rows + 1)
            finally:
                cur.execute("ROLLBACK")
        truncated = len(rows) > settings.max_rows
        rows = [{k: _plain(v) for k, v in r.items()} for r in rows[: settings.max_rows]]
        return {"columns": list(rows[0].keys()) if rows else [], "rows": rows, "truncated": truncated}
    finally:
        conn.close()


def describe_views() -> str:
    conn = _connect()
    try:
        with conn.cursor() as cur:
            cur.execute("SELECT table_name AS t, column_name AS c FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name LIKE 'ai\\_%' ORDER BY table_name, ordinal_position")
            cols: dict[str, list[str]] = {}
            for r in cur.fetchall():
                cols.setdefault(r["t"], []).append(r["c"])
    finally:
        conn.close()
    return "\n".join(f"- {name}({', '.join(cols[name])}): {VIEW_DOCS.get(name, '')}" for name in cols)
