// =============================================================================
// File: src/services/workHoursService.js
// Tầng: Dịch Vụ Tổng Hợp Giờ Làm (US14 - Manager) - gọi API backend Laravel
//   GET /api/work-hours/options     : nhân viên + vai trò cho bộ lọc
//   GET /api/work-hours             : bảng tổng hợp theo kỳ
//   GET /api/work-hours/{maNV}      : chi tiết từng ca của một nhân viên
// =============================================================================

import httpClient from "./httpClient.js";
import { toISO, mondayOf, addDays } from "../lib/dateUtils.js";

const vn = (iso) => {
  const [y, m, d] = String(iso).split("-");
  return `${d}/${m}/${y}`;
};

// Đổi kỳ xem (hôm nay / tuần / tháng / tùy chọn) thành khoảng ngày + nhãn hiển thị
export function resolveRange({ period = "week", from = "", to = "" } = {}) {
  const now = new Date();
  if (period === "today") {
    const d = toISO(now);
    return { from: d, to: d, label: `Hôm nay ${vn(d)}` };
  }
  if (period === "month") {
    const f = toISO(new Date(now.getFullYear(), now.getMonth(), 1));
    const t = toISO(new Date(now.getFullYear(), now.getMonth() + 1, 0));
    return { from: f, to: t, label: `Tháng ${now.getMonth() + 1}/${now.getFullYear()}` };
  }
  if (period === "range") {
    return { from, to, label: `${vn(from)} - ${vn(to)}` };
  }
  const mon = mondayOf(now);
  const f = toISO(mon);
  const t = toISO(addDays(mon, 6));
  return { from: f, to: t, label: `Tuần ${vn(f)} - ${vn(t)}` };
}

export const getEmployeeById = () => null;

export const subscribeWorkHours = () => () => {};

// Danh sách nhân viên + Role_Tag để đổ vào 2 bộ lọc
export async function getEmployeeOptions() {
  const res = await httpClient.get("/work-hours/options");
  return { employees: res.data?.employees || [], roleTags: res.data?.roleTags || [] };
}

// Bảng tổng hợp theo kỳ + bộ lọc. params: { period: "today"|"week"|"month"|"range", from, to, employeeId, roleTag }
export async function getWorkHoursSummary(params = {}) {
  const range = resolveRange(params);
  const res = await httpClient.get("/work-hours", {
    params: {
      from: range.from,
      to: range.to,
      employeeId: params.employeeId || "all",
      roleTag: params.roleTag || "all",
    },
  });
  return { rows: res.data?.rows || [], periodLabel: range.label, from: range.from, to: range.to };
}

// Chi tiết từng ca của một nhân viên trong kỳ đang xem
export async function getEmployeeShiftDetail(employeeId, params = {}) {
  const range = resolveRange(params);
  const rawId = String(employeeId).replace(/\D/g, "");
  const res = await httpClient.get(`/work-hours/${rawId}`, { params: { from: range.from, to: range.to } });
  return res.data?.shifts || [];
}

export default {
  getEmployeeById,
  subscribeWorkHours,
  getEmployeeOptions,
  getWorkHoursSummary,
  getEmployeeShiftDetail,
};
