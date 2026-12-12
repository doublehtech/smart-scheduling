// =============================================================================
// File: src/services/notificationService.js
// Tầng: Dịch Vụ Thông Báo (Notifications Service) - kết nối backend Laravel
// Thông báo được SERVER tạo tự động khi có sự kiện (tạo/xác nhận lịch, nghỉ phép,
// đổi ca, ca trực mở, chốt lương...) và gửi email cho tài khoản liên quan.
// =============================================================================

import httpClient from "./httpClient.js";

/**
 * Lấy danh sách thông báo của người dùng hiện tại
 */
export async function getNotifications(params = {}) {
  const res = await httpClient.get("/notifications", {
    params: params.unread ? { unread: 1 } : undefined,
  });
  const list = Array.isArray(res.data?.data) ? res.data.data : [];
  return params.limit ? list.slice(0, params.limit) : list;
}

/**
 * Số thông báo chưa đọc
 */
export async function getUnreadCount() {
  const res = await httpClient.get("/notifications", { params: { unread: 1 } });
  return res.data?.unread_count ?? 0;
}

/**
 * Giữ lại để tương thích: thông báo giờ do server tạo nên client không tự tạo nữa
 * (tránh trùng lặp và đảm bảo email được gửi).
 */
export async function createNotification() {
  return null;
}

export async function markAsRead(id) {
  const res = await httpClient.post(`/notifications/${id}/read`);
  return res.data;
}

export async function markAllAsRead() {
  const res = await httpClient.post("/notifications/read-all");
  return res.data;
}

/**
 * Tuỳ chọn nhận email theo loại thông báo
 */
export async function getPreferences() {
  const res = await httpClient.get("/notifications/preferences");
  return Array.isArray(res.data?.data) ? res.data.data : [];
}

export async function setPreference(type, emailEnabled) {
  const res = await httpClient.put("/notifications/preferences", {
    type,
    email_enabled: emailEnabled,
  });
  return Array.isArray(res.data?.data) ? res.data.data : [];
}

export default {
  getPreferences,
  setPreference,
  getNotifications,
  getUnreadCount,
  createNotification,
  markAsRead,
  markAllAsRead,
};
