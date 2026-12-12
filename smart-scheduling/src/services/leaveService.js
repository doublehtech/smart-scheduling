// =============================================================================
// File: src/services/leaveService.js
// Tầng: Dịch Vụ Nghỉ Phép (US20, US21, US22, US23)
// =============================================================================

import httpClient from "./httpClient.js";
import { getCurrentUser } from "./authService.js";

const businessError = (message) => Object.assign(new Error(message), { business: true });

const listeners = new Set();

export const subscribeLeave = (listener) => {
  if (typeof listener === "function") {
    listeners.add(listener);
    return () => listeners.delete(listener);
  }
  return () => {};
};

export const notifyLeaveChange = () => {
  listeners.forEach((fn) => {
    try {
      fn();
    } catch (e) {
      console.error("Leave listener error:", e);
    }
  });
};

export async function getLeaveRequests(params) {
  const u = getCurrentUser();
  const isManager = u?.role === "manager" || params?.scope === "manager";

  if (isManager) {
    try {
      const res = await httpClient.get("/manager/leave-requests", { params });
      const list = res.data?.data ?? res.data?.items ?? res.data;
      if (Array.isArray(list)) return list;
    } catch (err) {
      console.error("Lỗi khi tải danh sách đơn nghỉ quản lý:", err);
      throw businessError(err.response?.data?.message || "Không thể tải danh sách đơn xin nghỉ từ máy chủ.");
    }
  }

  try {
    const res = await httpClient.get("/staff/leave-requests", { params });
    const list = res.data?.data ?? res.data?.items ?? res.data;
    if (Array.isArray(list)) return list;
  } catch {
    const res = await httpClient.get("/leave-requests", { params });
    const list = res.data?.data ?? res.data?.items ?? res.data;
    if (Array.isArray(list)) return list;
  }
  return [];
}

/**
 * Lấy danh sách ca làm việc sắp tới của nhân viên phục vụ tạo đơn xin nghỉ
 * Tối ưu 1 request thay cho lặp 5 tuần
 */
export async function getMyLeaveShifts() {
  try {
    const res = await httpClient.get("/staff/leave-requests/my-shifts");
    if (Array.isArray(res?.data?.shifts)) return res.data.shifts;
    if (Array.isArray(res?.data?.data)) return res.data.data;
    if (Array.isArray(res?.data)) return res.data;
  } catch (err) {
    console.warn("getMyLeaveShifts fallback:", err?.message);
    try {
      const res = await httpClient.get("/leave-requests/my-shifts");
      if (Array.isArray(res?.data?.shifts)) return res.data.shifts;
      if (Array.isArray(res?.data?.data)) return res.data.data;
    } catch {
      // ignore
    }
  }
  return null;
}

export async function submitLeave(data) {
  const payload = {
    shift_id: data.shift_id ?? data.shiftId ?? data.shift?.id,
    shiftId: data.shift_id ?? data.shiftId ?? data.shift?.id,
    date: data.date ?? data.isoDate ?? data.shiftDate,
    reason: data.reason ?? data.ly_do,
    note: data.note ?? data.ghi_chu ?? "",
    leaveType: data.leaveType ?? data.leave_type ?? "unpaid",
  };

  const res = await httpClient.post("/staff/leave-requests", payload);
  notifyLeaveChange();
  return res.data?.data ?? res.data;
}

/**
 * Quản lý: các ca chính thức chưa bắt đầu của một nhân viên trong một ngày (rỗng nếu không có ca)
 */
export async function getEmployeeShiftsOnDate(employeeId, date) {
  try {
    const res = await httpClient.get("/manager/leave-requests/employee-shifts", { params: { employee_id: employeeId, date } });
    return Array.isArray(res.data?.data) ? res.data.data : [];
  } catch (err) {
    throw businessError(err.response?.data?.message || "Không tải được ca của nhân viên.");
  }
}

/**
 * Quản lý tạo đơn xin nghỉ hộ nhân viên
 */
export async function createLeaveForEmployee({ employeeId, shiftId, reason, leaveType }) {
  try {
    const res = await httpClient.post("/manager/leave-requests", {
      employee_id: employeeId,
      shift_id: shiftId,
      reason,
      leaveType,
    });
    notifyLeaveChange();
    return res.data?.data ?? res.data;
  } catch (err) {
    throw businessError(err.response?.data?.message || "Không tạo được đơn xin nghỉ.");
  }
}

export const createLeaveRequest = submitLeave;

export async function getReplacementSuggestions(id) {
  const cleanId = String(id).replace(/[^0-9]/g, "");
  try {
    const res = await httpClient.get(`/manager/leave-requests/${cleanId}/replacement-suggestions`);
    const list = res.data?.data ?? res.data?.items ?? res.data;
    if (Array.isArray(list)) {
      return list;
    }
    return [];
  } catch (err) {
    const msg = err.response?.data?.message || err.message;
    throw businessError(msg);
  }
}

export async function approveLeave(id, managerNote = "") {
  const u = getCurrentUser();
  if (u && u.role !== "manager") {
    throw businessError("Chỉ Quản lý mới có quyền phê duyệt đơn nghỉ phép.");
  }

  const cleanId = String(id).replace(/[^0-9]/g, "");
  try {
    const res = await httpClient.post(`/manager/leave-requests/${cleanId}/approve`, {
      note: managerNote || "Quản lý đã phê duyệt đơn xin nghỉ.",
    });
    notifyLeaveChange();
    return res.data?.data ?? res.data;
  } catch (err) {
    const msg = err.response?.data?.message || err.message;
    throw businessError(msg);
  }
}

export async function rejectLeave(id, managerNote = "") {
  const u = getCurrentUser();
  if (u && u.role !== "manager") {
    throw businessError("Chỉ Quản lý mới có quyền từ chối đơn nghỉ phép.");
  }
  if (!managerNote.trim()) throw businessError("Vui lòng nhập lý do từ chối.");

  const cleanId = String(id).replace(/[^0-9]/g, "");
  try {
    const res = await httpClient.post(`/manager/leave-requests/${cleanId}/reject`, {
      reason: managerNote.trim(),
    });
    notifyLeaveChange();
    return res.data?.data ?? res.data;
  } catch (err) {
    const msg = err.response?.data?.message || err.message;
    throw businessError(msg);
  }
}

export async function requestReplacement(id, candidate) {
  if (!candidate?.id && !candidate?.replacementId) throw businessError("Chưa chọn nhân viên thay thế.");
  const candId = candidate.id || candidate.replacementId;
  const cleanId = String(id).replace(/[^0-9]/g, "");

  try {
    const res = await httpClient.post(`/manager/leave-requests/${cleanId}/assign-replacement`, {
      replacementId: candId,
    });
    notifyLeaveChange();
    return res.data?.data ?? res.data;
  } catch (err) {
    const msg = err.response?.data?.message || err.message;
    throw businessError(msg);
  }
}

export async function getReplacementRequests() {
  try {
    const res = await httpClient.get("/staff/leave-requests/replacement-requests");
    const list = res.data?.data ?? res.data?.items ?? res.data;
    if (Array.isArray(list)) return list;
  } catch {
    try {
      const res = await httpClient.get("/leave-requests/replacement-requests");
      const list = res.data?.data ?? res.data?.items ?? res.data;
      if (Array.isArray(list)) return list;
    } catch {
      // ignore
    }
  }
  return [];
}

export async function respondReplacement(id, accept, note = "") {
  const cleanId = parseInt(String(id).replace(/[^0-9]/g, ""), 10) || id;
  try {
    let res;
    if (accept) {
      res = await httpClient.post(`/staff/leave-requests/${cleanId}/confirm-replacement`);
    } else {
      res = await httpClient.post(`/staff/leave-requests/${cleanId}/reject-replacement`, {
        reason: note || "Nhân viên không thể nhận ca thay",
      });
    }
    notifyLeaveChange();
    return res.data?.data ?? res.data;
  } catch (err) {
    const msg = err.response?.data?.message || err.message;
    throw businessError(msg);
  }
}

export async function cancelReplacementRequest(id) {
  const cleanId = parseInt(String(id).replace(/[^0-9]/g, ""), 10) || id;
  try {
    const res = await httpClient.post(`/manager/leave-requests/${cleanId}/cancel-replacement`);
    notifyLeaveChange();
    return res.data?.data ?? res.data;
  } catch (err) {
    const msg = err.response?.data?.message || err.message;
    throw businessError(msg);
  }
}

export async function createOpenShiftFromLeave(id) {
  const u = getCurrentUser();
  if (u && u.role !== "manager") {
    throw businessError("Chỉ Quản lý mới có quyền tạo ca trực mở từ đơn nghỉ.");
  }
  const cleanId = parseInt(String(id).replace(/[^0-9]/g, ""), 10) || id;
  try {
    const res = await httpClient.post(`/manager/leave-requests/${cleanId}/open-shift`);
    notifyLeaveChange();
    return res.data?.data ?? res.data;
  } catch (err) {
    const msg = err.response?.data?.message || err.message;
    throw businessError(msg);
  }
}

export async function cancelLeaveRequest(id) {
  const cleanId = String(id).replace(/[^0-9]/g, "");
  const res = await httpClient.post(`/staff/leave-requests/${cleanId}/cancel`);
  notifyLeaveChange();
  return res.data?.data ?? res.data ?? { success: true };
}

export async function getLeaveRequestDetail(id) {
  const cleanId = String(id).replace(/[^0-9]/g, "");
  try {
    const res = await httpClient.get(`/manager/leave-requests/${cleanId}`);
    return res.data?.data ?? res.data;
  } catch {
    const res = await httpClient.get(`/staff/leave-requests/${cleanId}`);
    return res.data?.data ?? res.data;
  }
}

export default {
  getLeaveRequests,
  getMyLeaveShifts,
  getReplacementRequests,
  submitLeave,
  getEmployeeShiftsOnDate,
  createLeaveForEmployee,
  createLeaveRequest,
  getReplacementSuggestions,
  approveLeave,
  rejectLeave,
  requestReplacement,
  respondReplacement,
  cancelReplacementRequest,
  cancelLeaveRequest,
  getLeaveRequestDetail,
  createOpenShiftFromLeave,
  subscribeLeave,
};
