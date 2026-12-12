// =============================================================================
// File: src/services/openShiftService.js
// Tầng: Service - Nghiệp vụ và tương tác dữ liệu Ca trực mở (US18, US19)
// =============================================================================

import {
  ROLES,
  MAX_NEEDED,
  MAX_NOTE,
  dayLabel,
  startOf,
  statusOf,
  weekdayOf,
  fmtDate,
  getCancelRule,
  getEditRule,
  validateOpenShift,
  validateClaim,
  isEligible,
  isClaimedBy,
  toISO,
  parseISO,
  todayISO,
  addDaysISO,
  getSavedOpenShifts,
  saveOpenShifts,
} from "../mocks/openShiftMock.js";
import { getCurrentUser } from "./authService.js";
import { getEmployeeById } from "./employeeService.js";
import { getMySchedule } from "./scheduleService.js";
import httpClient from "./httpClient.js";
import { createNotification } from "./notificationService.js";

export {
  ROLES,
  MAX_NEEDED,
  MAX_NOTE,
  dayLabel,
  startOf,
  statusOf,
  weekdayOf,
  fmtDate,
  getCancelRule,
  getEditRule,
  validateOpenShift,
  validateClaim,
  isEligible,
  isClaimedBy,
  toISO,
  parseISO,
  todayISO,
  addDaysISO,
  getSavedOpenShifts,
  saveOpenShifts,
};

const businessError = (message) => Object.assign(new Error(message), { business: true });

function find(list, id) {
  const s = list.find((x) => x.id === id);
  if (!s) throw businessError("Không tìm thấy ca trực mở, vui lòng tải lại danh sách.");
  return s;
}

const commit = (list, shift) => {
  const next = { ...shift, version: (shift.version ?? 1) + 1 };
  saveOpenShifts(list.map((s) => (s.id === next.id ? next : s)));
  return next;
};

/**
 * Trích xuất mảng danh sách từ Response của Axios (xử lý cả dạng mảng trực tiếp và dạng bọc trong data)
 */
function extractShiftList(res) {
  if (Array.isArray(res?.data?.data)) return res.data.data;
  if (Array.isArray(res?.data)) return res.data;
  if (Array.isArray(res?.data?.shifts)) return res.data.shifts;
  return null;
}

/**
 * Lấy danh sách ca trực mở (Manager)
 */
export const getOpenShifts = async (params) => {
  try {
    const res = await httpClient.get("/manager/open-shifts", { params }).catch(() =>
      httpClient.get("/open-shifts", { params })
    );
    const list = extractShiftList(res);
    if (list !== null) {
      return list;
    }
  } catch (err) {
    console.warn("getOpenShifts API fallback to local:", err?.message);
  }

  let list = getSavedOpenShifts();
  if (params?.status === "open") {
    list = list.filter((s) => !s.cancelled && (s.claims?.length || 0) < s.needed);
  } else if (params?.status === "filled") {
    list = list.filter((s) => (s.claims?.length || 0) >= s.needed);
  }
  return list;
};

/**
 * Lấy danh sách nguồn mở ca (Ca thiếu từ lịch tự động, ca thay thế nhân viên nghỉ)
 */
export async function getOpenShiftSources(params = {}) {
  try {
    const res = await httpClient.get("/manager/open-shifts/sources", { params }).catch(() =>
      httpClient.get("/open-shifts/sources", { params })
    );
    return res.data?.data || { deficient_shifts: [], leave_replacements: [] };
  } catch (err) {
    console.warn("getOpenShiftSources error:", err?.message);
    return { deficient_shifts: [], leave_replacements: [] };
  }
}

/**
 * Manager tạo ca trực mở mới
 */
export async function createOpenShift(p) {
  const u = getCurrentUser();
  if (u && u.role !== "manager") {
    throw businessError("Chỉ Quản lý mới có quyền tạo ca trực mở.");
  }

  // Kiểm tra phía client trước khi gửi (Backend vẫn kiểm tra lại lần nữa)
  const invalid = validateOpenShift(p, []);
  if (invalid) throw businessError(invalid);
  if (p.date && p.endTime) {
    const end = new Date(`${p.date}T${p.endTime}:00`);
    if (p.startTime && p.endTime <= p.startTime) end.setDate(end.getDate() + 1);
    if (end.getTime() <= Date.now()) {
      throw businessError("Không thể mở ca trực cho ngày/ca đã kết thúc. Vui lòng chọn thời điểm trong tương lai.");
    }
  }

  let res;
  try {
    // Chỉ gọi một endpoint; không retry sang endpoint khác để không che mất lỗi nghiệp vụ thật từ Backend
    res = await httpClient.post("/manager/open-shifts", p);
  } catch (err) {
    const data = err.response?.data;
    const firstFieldError = data?.errors ? Object.values(data.errors).flat()[0] : null;
    throw businessError(data?.message && !firstFieldError ? data.message : firstFieldError || data?.message || "Không thể mở ca trực. Vui lòng kiểm tra kết nối và thử lại.");
  }

  const created = res?.data?.data || res?.data?.shift || (res?.data?.id ? res.data : null);
  if (!created) {
    throw businessError("Máy chủ chưa xác nhận việc mở ca. Vui lòng tải lại danh sách để kiểm tra.");
  }
  createNotification({
    title: "Ca trực mở mới",
    content: `Ca ${p.shiftName || ""} ngày ${fmtDate(p.date)} cần ${p.needed} nhân viên (${p.role || ""}).`,
    type: "open_shift",
    link: "/employee/open-shifts",
    recipientRole: "staff",
  });
  notifyOpenShiftChange();
  return created;
}

/**
 * Manager sửa ca trực mở
 */
export async function updateOpenShift(p) {
  const u = getCurrentUser();
  if (u && u.role !== "manager") {
    throw businessError("Chỉ Quản lý mới có quyền chỉnh sửa ca trực mở.");
  }

  try {
    const rawId = p.raw_id || p.id;
    const res = await httpClient.put(`/manager/open-shifts/${rawId}`, p).catch(() =>
      httpClient.put(`/open-shifts/${rawId}`, p)
    );
    const updated = res?.data?.data || res?.data?.shift || (res?.data?.id ? res.data : null);
    if (updated) {
      notifyOpenShiftChange();
      return updated;
    }
  } catch (err) {
    if (err.response?.data?.message) {
      throw businessError(err.response.data.message);
    }
    throw businessError(err.message || "Không thể chỉnh sửa ca trực mở.");
  }

  const list = getSavedOpenShifts();
  const s = find(list, p.id);
  const rule = getEditRule(s);
  if (!rule.allowed) throw businessError(rule.reason);
  if (rule.locked && (p.date !== s.date || p.shiftCode !== s.shiftCode || p.role !== s.role || Number(p.bonus) !== s.bonus))
    throw businessError(rule.reason);
  const err = validateOpenShift(p, list);
  if (err) throw businessError(err);
  const saved = commit(list, { ...s, ...p, needed: Number(p.needed), bonus: Number(p.bonus) || 0, note: (p.note ?? "").trim() });
  notifyOpenShiftChange();
  return saved;
}

/**
 * Manager hủy ca trực mở
 */
export async function cancelOpenShift(id) {
  const u = getCurrentUser();
  if (u && u.role !== "manager") {
    throw businessError("Chỉ Quản lý mới có quyền hủy ca trực mở.");
  }

  try {
    const res = await httpClient.post(`/manager/open-shifts/${id}/cancel`).catch(() =>
      httpClient.post(`/open-shifts/${id}/cancel`)
    );
    notifyOpenShiftChange();
    return res.data;
  } catch (err) {
    if (err.response?.data?.message) {
      throw businessError(err.response.data.message);
    }
    throw businessError(err.message || "Không thể hủy ca trực mở.");
  }
}

/**
 * Manager xác nhận nhân viên nhận ca và cập nhật lịch thực tế
 */
export async function approveOpenShiftClaim(shiftId, registrationId) {
  const rawShiftId = String(shiftId).replace(/\D/g, "");
  const regId = Number(registrationId);

  try {
    const res = await httpClient.post(`/manager/open-shifts/${rawShiftId}/approve`, {
      registration_id: regId,
    }).catch(() =>
      httpClient.post(`/open-shifts/${rawShiftId}/approve`, {
        registration_id: regId,
      })
    );

    createNotification({
      title: "Ca trực mở đã được duyệt",
      content: `Quản lý đã xác nhận bạn nhận ca trực mở. Ca làm việc đã được cập nhật vào lịch làm việc của bạn.`,
      type: "open_shift",
      link: "/employee/open-shifts",
      recipientRole: "staff",
    });

    notifyOpenShiftChange();
    return res.data;
  } catch (err) {
    const errorMsg = err.response?.data?.message || err.message;
    throw businessError(errorMsg);
  }
}

/**
 * Manager từ chối nhân viên nhận ca
 */
export async function rejectOpenShiftClaim(shiftId, registrationId, reason = "") {
  const rawShiftId = String(shiftId).replace(/\D/g, "");
  const regId = Number(registrationId);

  try {
    const res = await httpClient.post(`/manager/open-shifts/${rawShiftId}/reject`, {
      registration_id: regId,
      reason: reason || "Quản lý từ chối yêu cầu nhận ca.",
    }).catch(() =>
      httpClient.post(`/open-shifts/${rawShiftId}/reject`, {
        registration_id: regId,
        reason: reason || "Quản lý từ chối yêu cầu nhận ca.",
      })
    );

    createNotification({
      title: "Yêu cầu nhận ca trực mở bị từ chối",
      content: `Yêu cầu nhận ca trực mở của bạn đã bị từ chối${reason ? `: ${reason}` : "."}`,
      type: "open_shift",
      link: "/employee/open-shifts",
      recipientRole: "staff",
    });

    notifyOpenShiftChange();
    return res.data;
  } catch (err) {
    const errorMsg = err.response?.data?.message || err.message;
    throw businessError(errorMsg);
  }
}

export const acceptOpenShift = (id, data, expectedVersion) =>
  claimOpenShift(id, data, expectedVersion);

function timeToMinutes(t) {
  if (!t) return 0;
  const parts = String(t).split(":");
  const h = Number(parts[0]) || 0;
  const m = Number(parts[1]) || 0;
  return h * 60 + m;
}

function isTimeOverlapping(startA, endA, startB, endB) {
  let aStart = timeToMinutes(startA);
  let aEnd = timeToMinutes(endA);
  if (aEnd <= aStart) aEnd += 1440;

  let bStart = timeToMinutes(startB);
  let bEnd = timeToMinutes(endB);
  if (bEnd <= bStart) bEnd += 1440;

  return Math.max(aStart, bStart) < Math.min(aEnd, bEnd);
}

/**
 * Kiểm tra tính hợp lệ nhận ca (Fallback client-side)
 */
export async function checkOpenShiftEligibility(shift, empId) {
  if (!shift) return { eligible: false, reason: "Không tìm thấy ca trực mở." };
  if (shift.cancelled) return { eligible: false, reason: "Ca này đã bị hủy." };
  if ((shift.claims?.length || 0) >= shift.needed) return { eligible: false, reason: "Ca này đã đủ người đăng ký." };

  const emp = await getEmployeeById(empId);
  if (!emp) return { eligible: false, reason: "Không tìm thấy thông tin nhân viên." };
  const empRoles = emp.roles || [emp.role || "Phục vụ"];

  if (shift.role && !empRoles.includes(shift.role)) {
    return { eligible: false, reason: `Vai trò của bạn (${empRoles.join(", ")}) không phù hợp với ca này (${shift.role}).` };
  }

  const mySchedule = await getMySchedule({ employeeId: empId, currentUserId: empId });
  const myShifts = mySchedule?.myShifts || [];

  // Kiểm tra trùng khung giờ làm việc thực tế với ca trực mở
  const overlappingShift = myShifts.find((m) => {
    if (m.date !== shift.date) return false;
    if (m.cancelled || m.status === "cancelled") return false;
    return isTimeOverlapping(
      shift.startTime || "06:00",
      shift.endTime || "12:00",
      m.startTime || "06:00",
      m.endTime || "12:00"
    );
  });

  if (overlappingShift) {
    const sName = overlappingShift.shiftName ? ` (${overlappingShift.shiftName})` : "";
    return {
      eligible: false,
      reason: `Bạn đã có ca làm việc trùng thời gian${sName} trong ngày này.`,
    };
  }

  return { eligible: true, reason: null };
}

/**
 * Lấy danh sách ca trực mở phù hợp cho nhân viên (US19)
 */
export async function getOpenShiftsForEmployee(empId) {
  try {
    const res = await httpClient.get("/staff/open-shifts").catch(() =>
      httpClient.get("/employees/open-shifts")
    );
    const list = extractShiftList(res);
    if (list !== null) {
      return list;
    }
  } catch (err) {
    console.warn("getOpenShiftsForEmployee API fallback to local:", err?.message);
  }

  const openList = getSavedOpenShifts().filter((s) => !s.cancelled && (s.claims?.length || 0) < s.needed);
  const results = [];
  for (const s of openList) {
    const check = await checkOpenShiftEligibility(s, empId);
    if (check.eligible) {
      results.push(s);
    }
  }
  return results;
}

/**
 * Lấy danh sách ca mở mà chính nhân viên đã đăng ký nhận (My Claims)
 */
export async function getMyClaimedShifts() {
  try {
    const res = await httpClient.get("/staff/open-shifts/my-claims").catch(() =>
      httpClient.get("/employees/open-shifts/my-claims")
    );
    const list = extractShiftList(res);
    if (list !== null) {
      return list;
    }
  } catch (err) {
    console.warn("getMyClaimedShifts error:", err?.message);
  }
  return [];
}

/**
 * Staff đăng ký nhận ca trực mở
 */
export async function claimOpenShift(shiftId, employee, expectedVersion) {
  let actualShiftId = shiftId;
  let actualEmployee = employee;

  if (typeof shiftId === "object" && shiftId !== null) {
    actualShiftId = shiftId.shiftId || shiftId.id;
    actualEmployee = shiftId.employee || {
      employeeId: shiftId.employeeId || shiftId.id,
      name: shiftId.name,
      phone: shiftId.phone,
      roles: shiftId.roles || shiftId.roleTags,
    };
  }

  const rawShiftId = String(actualShiftId).replace(/\D/g, "");

  // Optimistic Locking: gửi kèm phiên bản ca mà nhân viên đang thấy, server trả 409 nếu đã cũ
  const body = {
    employee_id: actualEmployee?.employeeId || actualEmployee?.id,
    note: actualEmployee?.note || "",
    version: expectedVersion,
  };

  try {
    const res = await httpClient.post(`/staff/open-shifts/${rawShiftId}/claim`, body).catch(() =>
      httpClient.post(`/employees/open-shifts/${rawShiftId}/claim`, body)
    );

    createNotification({
      title: "Đăng ký ca trực mở mới",
      content: `Nhân viên ${actualEmployee?.name || actualEmployee?.employeeId || "Nhân viên"} đã đăng ký nhận ca trực mở #${rawShiftId}.`,
      type: "open_shift",
      link: "/manager/open-shifts",
      recipientRole: "manager",
    });

    notifyOpenShiftChange();

    return {
      ok: true,
      shift: res.data?.shift,
      data: res.data?.data,
      filled: res.data?.shift?.claims?.length >= res.data?.shift?.needed,
      bonus: res.data?.shift?.bonus,
    };
  } catch (err) {
    const errorMsg = err.response?.data?.message || err.message;
    throw businessError(errorMsg);
  }
}

export const subscribeOpenShift = (cb) => {
  if (typeof window === "undefined") return () => {};
  const handler = () => cb && cb();
  window.addEventListener("storage", handler);
  window.addEventListener("openshift-change", handler);
  return () => {
    window.removeEventListener("storage", handler);
    window.removeEventListener("openshift-change", handler);
  };
};

export const notifyOpenShiftChange = () => {
  if (typeof window !== "undefined") {
    window.dispatchEvent(new CustomEvent("openshift-change"));
    window.dispatchEvent(new CustomEvent("schedule-change"));
  }
};

export default {
  ROLES,
  MAX_NEEDED,
  MAX_NOTE,
  dayLabel,
  statusOf,
  weekdayOf,
  fmtDate,
  getCancelRule,
  getEditRule,
  validateOpenShift,
  validateClaim,
  isEligible,
  isClaimedBy,
  toISO,
  parseISO,
  todayISO,
  addDaysISO,
  getOpenShifts,
  getOpenShiftSources,
  createOpenShift,
  updateOpenShift,
  cancelOpenShift,
  acceptOpenShift,
  claimOpenShift,
  approveOpenShiftClaim,
  rejectOpenShiftClaim,
  getOpenShiftsForEmployee,
  getMyClaimedShifts,
  subscribeOpenShift,
  notifyOpenShiftChange,
};
