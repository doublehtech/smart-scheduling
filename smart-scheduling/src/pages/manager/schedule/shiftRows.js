// =============================================================================
// Danh sách ca (các hàng của bảng lịch) dựng từ dữ liệu backend thay vì cố định 3 ca sáng / chiều / tối.
// Backend trả mỗi ô lịch với khóa "<mã ca>_<ngày>" và thông tin ca trong `demand`
// (mã ca không trùng nhau: morning, afternoon, evening, night, shift_<id>...).
// =============================================================================

const toMinutes = (hhmm) => {
  const [h, m] = String(hhmm || "").trim().split(":").map(Number);
  return Number.isFinite(h) ? h * 60 + (Number.isFinite(m) ? m : 0) : null;
};

/** Số giờ của khoảng "HH:MM - HH:MM", hỗ trợ ca qua đêm (22:00 - 06:00 = 8 giờ) */
export function hoursOfRange(time, fallback = 0) {
  const [a, b] = String(time || "").split(/\s*[-–]\s*/);
  const start = toMinutes(a);
  let end = toMinutes(b);
  if (start === null || end === null) return fallback;
  if (end <= start) end += 24 * 60;
  return Math.round(((end - start) / 60) * 10) / 10;
}

/**
 * Các ca có trong lịch tuần, sắp theo giờ bắt đầu:
 * [{ id, name, shortName, time, start, end, hours, caMauId }]
 */
export function shiftRowsFromSchedules(schedules, fallback = []) {
  const byId = new Map();
  Object.values(schedules || {}).forEach((cell) => {
    const id = cell?.shiftId || cell?.demand?.id;
    if (!id || byId.has(id)) return;
    const d = cell.demand || {};
    const time = d.time || "";
    const [start = "", end = ""] = time.split(/\s*[-–]\s*/);
    byId.set(id, {
      ...d,
      id,
      caMauId: cell.caMauId ?? d.caMauId ?? null,
      name: d.name || d.shortName || id,
      shortName: d.shortName || d.name || id,
      time,
      start,
      end,
      hours: hoursOfRange(time, id === "morning" ? 6 : 5),
    });
  });
  if (byId.size === 0) return fallback;
  return [...byId.values()].sort((x, y) => (toMinutes(x.start) ?? 0) - (toMinutes(y.start) ?? 0));
}
