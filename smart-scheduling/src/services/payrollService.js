// =============================================================================
// File: src/services/payrollService.js
// Tầng: Dịch Vụ Tính Lương Manager (US27, US28) - Kết nối Backend Laravel
// =============================================================================

import httpClient from "./httpClient.js";

const listeners = new Set();

export const subscribePayroll = (listener) => {
  listeners.add(listener);
  return () => listeners.delete(listener);
};

export const notifyPayrollChange = () => {
  listeners.forEach((fn) => {
    try {
      fn();
    } catch (e) {
      console.error("Payroll listener error:", e);
    }
  });
};

/**
 * Định nghĩa các cột cho xuất file Excel chuẩn
 */
export const PAYROLL_COLUMNS = [
  { key: "stt", label: "STT", width: 8 },
  { key: "employeeId", label: "Mã NV", width: 12 },
  { key: "name", label: "Họ tên", width: 26 },
  { key: "contract", label: "Hợp đồng", width: 16 },
  { key: "actualHours", label: "Giờ thực tế", align: "right", format: "hours", width: 14 },
  { key: "holidayHours", label: "Giờ lễ", align: "right", format: "hours", width: 12 },
  { key: "hourlyWage", label: "Lương giờ", align: "right", format: "money", width: 16 },
  { key: "basePay", label: "Lương thường", align: "right", format: "money", width: 18 },
  { key: "shiftCoefPay", label: "Phụ trội hệ số ca", align: "right", format: "money", width: 18 },
  { key: "holidayPay", label: "Tiền lễ", align: "right", format: "money", width: 16 },
  { key: "openShiftBonus", label: "Thưởng ca mở", align: "right", format: "money", width: 18 },
  { key: "total", label: "Tổng lương", align: "right", format: "money", width: 20 },
  { key: "periodStatus", label: "Trạng thái kỳ", width: 16 },
];

/**
 * Tính tổng các chỉ số từ danh sách dòng nhân viên
 */
export function computeTotals(rows = []) {
  const rowList = Array.isArray(rows) ? rows : (rows?.rows || []);
  return {
    actualHours: Math.round(rowList.reduce((s, r) => s + (r.actualHours || 0), 0) * 10) / 10,
    holidayHours: Math.round(rowList.reduce((s, r) => s + (r.holidayHours || 0), 0) * 10) / 10,
    basePay: rowList.reduce((s, r) => s + (r.basePay || 0), 0),
    shiftCoefPay: rowList.reduce((s, r) => s + (r.shiftCoefPay || 0), 0),
    holidayPay: rowList.reduce((s, r) => s + (r.holidayPay || 0), 0),
    openShiftBonus: rowList.reduce((s, r) => s + (r.openShiftBonus || 0), 0),
    total: rowList.reduce((s, r) => s + (r.total || 0), 0),
    payrollCost: rowList.reduce((s, r) => s + (r.total || 0), 0),
    employeeCount: rowList.length,
    shiftCount: rowList.reduce((s, r) => s + (r.shiftCount || 0), 0),
  };
}

/**
 * 1. Lấy dữ liệu tổng hợp bảng lương từ Backend Laravel
 */
export async function getPayrollSummary(params = {}) {
  const queryParams = {
    period: params.period || "month",
    from: params.from || "",
    to: params.to || "",
    month: params.monthKey || params.month || "",
    periodKey: params.periodKey || "",
  };

  const res = await httpClient.get("/manager/payroll/summary", { params: queryParams });
  const data = res?.data || {};

  return {
    periodKey: data.periodKey || "",
    periodLabel: data.periodLabel || "Bảng lương",
    from: data.from || "",
    to: data.to || "",
    rows: Array.isArray(data.rows) ? data.rows : [],
    totals: data.totals || computeTotals(data.rows || []),
    isLocked: Boolean(data.isLocked),
    lockedAt: data.lockedAt || null,
    lockedBy: data.lockedBy || null,
    issues: data.issues || { missingCheckout: 0, missingShifts: [] },
  };
}

/**
 * 2. Lấy chi tiết phiếu lương nhân viên từ Backend Laravel
 */
export async function getEmployeePayslip(employeeId, params = {}) {
  const rawId = String(employeeId).replace(/\D/g, "") || employeeId;
  const queryParams = {
    period: params.period || "month",
    from: params.from || "",
    to: params.to || "",
    month: params.monthKey || params.month || "",
    periodKey: params.periodKey || "",
  };

  const res = await httpClient.get(`/manager/payroll/${rawId}/payslip`, { params: queryParams });
  const d = res?.data || {};

  return {
    employee: d.employee || { id: employeeId, name: `Nhân viên #${employeeId}` },
    periodLabel: d.periodLabel || "",
    from: d.from || "",
    to: d.to || "",
    shifts: Array.isArray(d.shifts) ? d.shifts : [],
    totalHours: d.totalHours ?? 0,
    holidayHours: d.holidayHours ?? 0,
    basePay: d.basePay ?? 0,
    shiftCoefPay: d.shiftCoefPay ?? 0,
    holidayPay: d.holidayPay ?? 0,
    openShiftBonus: d.openShiftBonus ?? 0,
    totalSalary: d.totalSalary ?? 0,
    netPay: d.netPay ?? 0,
    isLocked: Boolean(d.isLocked),
  };
}

/**
 * 3. Chốt kỳ lương (Manager) - Backend chụp snapshot bất biến trong Transaction
 */
export async function lockPayrollPeriod(payload) {
  const reqData = typeof payload === "string" ? { periodKey: payload } : payload;
  const res = await httpClient.post("/manager/payroll/lock", reqData);
  notifyPayrollChange();
  return res.data;
}

export const lockPayroll = lockPayrollPeriod;

export default {
  getPayrollSummary,
  getEmployeePayslip,
  lockPayrollPeriod,
  lockPayroll,
  computeTotals,
  subscribePayroll,
  notifyPayrollChange,
  PAYROLL_COLUMNS,
};
