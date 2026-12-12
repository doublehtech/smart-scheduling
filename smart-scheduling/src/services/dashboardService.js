// =============================================================================
// File: src/services/dashboardService.js
// Tầng: Dịch Vụ Dashboard Tổng Quan (US28 - Manager) kết nối MySQL thực tế
// =============================================================================

import httpClient from "./httpClient";

export const subscribeDashboard = () => () => {};

/**
 * Lấy danh mục ca mẫu và vị trí công việc từ MySQL
 */
export async function getDashboardOptions() {
  const res = await httpClient.get("/manager/dashboard/options");
  return {
    shifts: res.data?.shifts || ["Ca sáng", "Ca chiều", "Ca tối"],
    roleTags: res.data?.roleTags || [],
  };
}

/**
 * Lấy số liệu tổng quan Dashboard (5 thẻ KPI, 4 biểu đồ, khối Cần xử lý)
 */
export async function getDashboardStats(params = {}) {
  const res = await httpClient.get("/manager/dashboard/overview", { params });
  return res.data?.data || null;
}

/**
 * Lấy lịch làm việc tuần này có PHÂN TRANG THEO NHÂN VIÊN
 */
export async function getDashboardWeeklySchedule(params = {}) {
  const res = await httpClient.get("/manager/dashboard/weekly-schedule", { params });
  return res.data || null;
}

/**
 * Lấy danh sách ca còn thiếu người trong 14 ngày tới (có phân trang)
 */
export async function getDashboardUnderstaffedShifts(params = {}) {
  const res = await httpClient.get("/manager/dashboard/understaffed-shifts", { params });
  return res.data || null;
}

export default {
  subscribeDashboard,
  getDashboardOptions,
  getDashboardStats,
  getDashboardWeeklySchedule,
  getDashboardUnderstaffedShifts,
};
