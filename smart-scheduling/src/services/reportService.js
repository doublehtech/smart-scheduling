// =============================================================================
// File: src/services/reportService.js
// Tầng: Dịch Vụ Báo Cáo (US29 - Manager) kết nối Laravel MySQL & PhpSpreadsheet
// =============================================================================

import httpClient from "./httpClient";

export async function getReportOptions() {
  const res = await httpClient.get("/manager/reports/options");
  return { roleTags: res.data?.roleTags || [] };
}

export async function getReportOverview(params = {}) {
  const res = await httpClient.get("/manager/reports/overview", { params });
  return res.data?.data || null;
}

export async function getReportData(type, params = {}) {
  const res = await httpClient.get("/manager/reports/data", {
    params: { type, ...params },
  });
  return res.data?.data || null;
}

export async function downloadReportExcel(params = {}) {
  const res = await httpClient.get("/manager/reports/export-excel", {
    params,
    responseType: "blob",
  });
  return res.data;
}

export default {
  getReportOptions,
  getReportOverview,
  getReportData,
  downloadReportExcel,
};
