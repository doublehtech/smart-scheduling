"""Báo cáo dựng sẵn từ truy vấn cố định trên view ai_* (không để mô hình tự viết SQL), trả về các khối hiển thị: text, stats, chart, table, insight.

Số liệu luôn đến từ MySQL; mô hình không được phép "đoán" số. Chỉ dành cho quản lý.
"""

from __future__ import annotations

import re
from datetime import date, timedelta

from .schemas import ChatRequest
from .tools import db

WEEKLY = ("7 ngày", "bảy ngày", "tóm tắt", "tổng kết tuần", "báo cáo tuần", "tình hình làm việc", "đánh giá nhân viên", "đánh giá tình hình")
LATE = ("đi trễ", "đi muộn", "trễ giờ", "hay muộn", "hay trễ")
HOURS = ("giờ làm thực tế", "tổng hợp giờ làm", "giờ làm của nhân viên", "nhân viên làm bao nhiêu giờ")

SENSITIVE = ("mật khẩu", "password", "số điện thoại", "sđt", "số dt", "địa chỉ nhà", "địa chỉ của", "email của", "ngày sinh", "cccd", "căn cước", "số tài khoản")
REFUSAL = "Mình không có quyền xem thông tin cá nhân như mật khẩu, số điện thoại, địa chỉ, email hay ngày sinh. Bạn có thể hỏi về lịch làm, chấm công, giờ làm và nhân sự theo ca."

OK, WARN, INFO = "#2E6A4A", "#D98E04", "#1D6670"
DONE_STATUSES = ("ON_TIME", "LATE", "EARLY_DEPARTURE", "MISSING_CHECKOUT")


def _norm(s: str) -> str:
    return re.sub(r"\s+", " ", s.lower()).strip()


def is_sensitive(text: str) -> bool:
    t = _norm(text)
    return any(k in t for k in SENSITIVE)


def detect(text: str) -> str | None:
    t = _norm(text)
    if any(k in t for k in WEEKLY):
        return "weekly"
    if any(k in t for k in HOURS):
        return "hours"
    if any(k in t for k in LATE):
        return "late"
    return None


def _dmy(d: date) -> str:
    return d.strftime("%d/%m/%Y")


def _collect(start: date, end: date) -> list[dict]:
    s, e = start.isoformat(), end.isoformat()
    staff = db.run_select("SELECT id, display_name, employee_code, role_code FROM ai_users WHERE system_role = 'STAFF' AND employment_status = 'ACTIVE' ORDER BY display_name")["rows"]
    planned = {r["user_id"]: r for r in db.run_select(
        f"SELECT user_id, COUNT(*) AS shifts FROM ai_assignments WHERE work_date BETWEEN '{s}' AND '{e}' AND schedule_status = 'PUBLISHED' GROUP BY user_id")["rows"]}
    done_in = ", ".join(f"'{x}'" for x in DONE_STATUSES)
    att = {r["user_id"]: r for r in db.run_select(
        "SELECT user_id, SUM(status IN (" + done_in + ")) AS done, SUM(status = 'LATE' OR late_minutes > 0) AS late, SUM(status = 'ABSENT') AS absent, "
        "SUM(status = 'MISSING_CHECKOUT') AS missing, COALESCE(SUM(paid_minutes), 0) AS minutes "
        f"FROM ai_attendances WHERE work_date BETWEEN '{s}' AND '{e}' GROUP BY user_id")["rows"]}
    leave_by = {r["requester_id"]: int(r["n"]) for r in db.run_select(
        f"SELECT requester_id, COUNT(*) AS n FROM ai_requests WHERE type = 'LEAVE' AND status = 'APPROVED' AND start_date <= '{e}' AND end_date >= '{s}' GROUP BY requester_id")["rows"]}
    rows = []
    for u in staff:
        p, a = planned.get(u["id"], {}), att.get(u["id"], {})
        rows.append({
            "name": u["display_name"], "code": u["employee_code"] or "", "role": u["role_code"] or "",
            "shifts": int(p.get("shifts", 0) or 0), "done": int(a.get("done", 0) or 0), "late": int(a.get("late", 0) or 0),
            "absent": int(a.get("absent", 0) or 0), "missing": int(a.get("missing", 0) or 0),
            "hours": round(float(a.get("minutes", 0) or 0) / 60, 1), "leave": leave_by.get(u["id"], 0),
        })
    return rows


def _rating(r: dict) -> str:
    if r["shifts"] == 0:
        return "Không có ca"
    if r["absent"]:
        return "Có ca vắng"
    if r["late"] >= 3:
        return "Đi trễ nhiều"
    if r["late"]:
        return "Cần nhắc giờ giấc"
    return "Ổn định"


def build(kind: str, req: ChatRequest) -> dict:
    today = date.fromisoformat(req.context.today)
    start = today - timedelta(days=6)
    rows = _collect(start, today)
    active = len(rows)
    with_shift = [r for r in rows if r["shifts"] or r["done"]]
    shifts = sum(r["shifts"] for r in rows)
    done = sum(r["done"] for r in rows)
    late = sum(r["late"] for r in rows)
    absent = sum(r["absent"] for r in rows)
    missing = sum(r["missing"] for r in rows)
    hours = round(sum(r["hours"] for r in rows), 1)
    rate = round(done / shifts * 100) if shifts else 0
    period = f"{_dmy(start)} – {_dmy(today)}"

    if not shifts and not done:
        return {"text": f"Không có ca làm hay dữ liệu chấm công nào trong 7 ngày qua ({period}).", "blocks": []}

    def top(key: str, n: int = 8) -> list[dict]:
        return [r for r in sorted(rows, key=lambda r: (-r[key], r["name"])) if r[key] > 0][:n]

    stats = {"type": "stats", "items": [
        {"label": "Nhân sự có ca", "value": f"{len(with_shift)}/{active}", "note": "nhân viên đang hoạt động", "tone": "info"},
        {"label": "Ca đã xếp", "value": shifts, "note": "lịch đã công bố", "tone": "info"},
        {"label": "Tỷ lệ hoàn thành", "value": f"{rate}%", "note": f"{done}/{shifts} ca có chấm công", "tone": "good" if rate >= 90 else "warn"},
        {"label": "Lượt đi trễ", "value": late, "note": "ca vào sau giờ", "tone": "good" if late == 0 else "warn"},
        {"label": "Ca vắng", "value": absent, "note": f"thiếu giờ ra: {missing}", "tone": "good" if absent == 0 else "bad"},
        {"label": "Giờ làm thực tế", "value": hours, "note": "giờ, theo chấm công", "tone": "info"},
    ]}
    completion = {"type": "chart", "title": "Ca hoàn thành và chưa hoàn thành", "xKey": "name", "stacked": True,
                  "series": [{"key": "Hoàn thành", "color": OK}, {"key": "Chưa hoàn thành", "color": WARN}],
                  "data": [{"name": "7 ngày qua", "Hoàn thành": done, "Chưa hoàn thành": max(shifts - done, 0)}]}
    late_chart = {"type": "chart", "title": "Số lượt đi trễ theo nhân viên", "xKey": "name", "series": [{"key": "Đi trễ", "color": WARN}],
                  "data": [{"name": r["name"], "Đi trễ": r["late"]} for r in top("late")]}
    hours_chart = {"type": "chart", "title": "Giờ làm thực tế theo nhân viên", "xKey": "name", "series": [{"key": "Giờ", "color": INFO}],
                   "data": [{"name": r["name"], "Giờ": r["hours"]} for r in top("hours")]}
    table = {"type": "table", "title": "Đánh giá theo nhân viên",
             "columns": ["Mã NV", "Họ tên", "Vị trí", "Ca xếp", "Hoàn thành", "Đi trễ", "Nghỉ phép", "Giờ thực tế", "Đánh giá"],
             "align": ["l", "l", "l", "r", "r", "r", "r", "r", "l"],
             "rows": [[r["code"], r["name"], r["role"], r["shifts"], r["done"], r["late"], r["leave"], r["hours"], _rating(r)]
                      for r in sorted(with_shift, key=lambda r: (-r["late"], r["name"]))]}

    tips = []
    if rate < 90:
        tips.append(f"Tỷ lệ hoàn thành {rate}% dưới ngưỡng 90%, nên rà soát các ca chưa có chấm công.")
    if late:
        worst = top("late", 1)
        tips.append(f"Có {late} lượt đi trễ" + (f", nhiều nhất là {worst[0]['name']} ({worst[0]['late']} lượt)." if worst else "."))
    if absent:
        tips.append(f"{absent} ca vắng cần được xác minh.")
    if missing:
        tips.append(f"{missing} ca thiếu giờ ra, cần bổ sung chấm công.")
    insight = {"type": "insight", "tone": "warn" if tips else "good", "text": " ".join(tips) or "Không có điểm bất thường: ca hoàn thành đủ, không đi trễ hay vắng."}

    if kind == "late":
        text = f"Lượt đi trễ trong 7 ngày qua ({period}): {late} lượt, {len([r for r in rows if r['late']])} nhân viên."
        return {"text": text, "blocks": [late_chart if late_chart["data"] else {"type": "text", "text": "Không có ai đi trễ trong giai đoạn này."}, table, insight]}
    if kind == "hours":
        return {"text": f"Giờ làm thực tế trong 7 ngày qua ({period}): tổng {hours} giờ, {len(with_shift)} nhân viên có ca.", "blocks": [hours_chart, table]}
    return {"text": f"Tình hình làm việc 7 ngày qua ({period}), tính trên lịch đã công bố và dữ liệu chấm công thực tế.",
            "blocks": [stats, completion, late_chart, hours_chart, table, insight]}
