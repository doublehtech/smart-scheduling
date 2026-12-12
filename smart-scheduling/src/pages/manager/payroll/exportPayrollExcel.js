/**
 * File: src/pages/manager/payroll/exportPayrollExcel.js
 * Xuất dữ liệu Bảng lương ra file Excel chuẩn (US27)
 * Sử dụng thư viện xlsx có sẵn trong node_modules.
 */

import * as XLSX from "xlsx";

export function contractLabel(value) {
  if (!value) return "—";
  const v = String(value).toUpperCase();
  if (v === "FULL_TIME" || v === "FULL-TIME" || v === "TOÀN THỜI GIAN") return "Toàn thời gian";
  if (v === "PART_TIME" || v === "PART-TIME" || v === "BÁN THỜI GIAN") return "Bán thời gian";
  return value;
}

/**
 * Định dạng tiền tệ VND dạng số có dấu phân cách nghìn
 */
function fmtNumber(val) {
  if (val === null || val === undefined || isNaN(val)) return 0;
  return Number(val);
}

/**
 * Xuất bảng lương ra file Excel đúng yêu cầu kỹ thuật:
 * Cột: STT, Mã NV, Họ tên, Hợp đồng, Giờ thực tế, Giờ lễ, Lương giờ, Lương thường, Tiền lễ, Thưởng ca mở, Tổng lương, Trạng thái kỳ.
 * Dòng tổng: tổng nhân viên, tổng giờ, tổng lương thường, tổng tiền lễ, tổng thưởng và tổng chi phí.
 * Tên file: BANG_LUONG_THANG_MM_YYYY.xlsx
 */
export function exportPayrollExcel({ data, rows = [], totals = {}, user }) {
  if (!data || rows.length === 0) return;

  const isLocked = Boolean(data.isLocked);
  const statusStr = isLocked ? "ĐÃ CHỐT" : "CHƯA CHỐT";

  // Xác định tên file chuẩn BANG_LUONG_THANG_MM_YYYY.xlsx
  let fileName = "BANG_LUONG_THANG.xlsx";
  const from = data.from || "";
  if (from) {
    const parts = from.split("-");
    if (parts.length >= 2) {
      const year = parts[0];
      const month = parts[1];
      fileName = `BANG_LUONG_THANG_${month}_${year}.xlsx`;
    }
  }

  // Header thông tin báo cáo
  const title = "BẢNG TỔNG HỢP LƯƠNG NHÂN VIÊN";
  const periodText = `Kỳ tính lương: ${data.periodLabel || ""}`;
  const statusLine = `Trạng thái: ${statusStr}${isLocked && data.lockedAt ? ` (Chốt lúc: ${data.lockedAt} bởi ${data.lockedBy || ""})` : ""}`;
  const exportLine = `Ngày xuất: ${new Date().toLocaleDateString("vi-VN")} - Người xuất: ${user?.name || user?.ho_ten || "Quản lý"}`;

  // Tiêu đề các cột
  const headers = [
    "STT",
    "Mã NV",
    "Họ tên",
    "Hợp đồng",
    "Giờ thực tế",
    "Giờ lễ",
    "Lương giờ",
    "Lương thường",
    "Tiền lễ",
    "Thưởng ca mở",
    "Tổng lương",
    "Trạng thái kỳ",
  ];

  // Dữ liệu từng dòng
  const bodyRows = rows.map((r, idx) => [
    idx + 1,
    r.employeeId || `NV${r.id}`,
    r.name || "",
    contractLabel(r.contract || ""),
    fmtNumber(r.actualHours),
    fmtNumber(r.holidayHours),
    fmtNumber(r.hourlyWage),
    fmtNumber(r.basePay),
    fmtNumber(r.holidayPay),
    fmtNumber(r.openShiftBonus),
    fmtNumber(r.total),
    statusStr,
  ]);

  // Dòng tổng cộng ở cuối bảng
  const footerRow = [
    "Tổng cộng",
    `${totals.employeeCount || rows.length} nhân viên`,
    "",
    "",
    fmtNumber(totals.actualHours),
    fmtNumber(totals.holidayHours),
    "",
    fmtNumber(totals.basePay),
    fmtNumber(totals.holidayPay),
    fmtNumber(totals.openShiftBonus),
    fmtNumber(totals.total),
    "",
  ];

  const aoa = [
    [title],
    [periodText],
    [statusLine],
    [exportLine],
    [], // Dòng trống
    headers,
    ...bodyRows,
    footerRow,
  ];

  const ws = XLSX.utils.aoa_to_sheet(aoa);

  // Thiết lập độ rộng cột
  ws["!cols"] = [
    { wch: 8 },  // STT
    { wch: 12 }, // Mã NV
    { wch: 26 }, // Họ tên
    { wch: 16 }, // Hợp đồng
    { wch: 14 }, // Giờ thực tế
    { wch: 12 }, // Giờ lễ
    { wch: 16 }, // Lương giờ
    { wch: 18 }, // Lương thường
    { wch: 16 }, // Tiền lễ
    { wch: 18 }, // Thưởng ca mở
    { wch: 20 }, // Tổng lương
    { wch: 16 }, // Trạng thái kỳ
  ];

  // Merge tiêu đề header
  ws["!merges"] = [
    { s: { r: 0, c: 0 }, e: { r: 0, c: 11 } },
    { s: { r: 1, c: 0 }, e: { r: 1, c: 11 } },
    { s: { r: 2, c: 0 }, e: { r: 2, c: 11 } },
    { s: { r: 3, c: 0 }, e: { r: 3, c: 11 } },
  ];

  // Định dạng số tiền tệ cho các cột tiền (Lương giờ = col 6, Lương thường = col 7, Tiền lễ = col 8, Thưởng = col 9, Tổng = col 10)
  const firstDataRow = 6;
  const lastDataRow = 5 + bodyRows.length + 1; // bao gồm cả footer

  for (let R = firstDataRow; R <= lastDataRow; ++R) {
    // Các cột số giờ
    [4, 5].forEach((C) => {
      const cellRef = XLSX.utils.encode_cell({ r: R, c: C });
      if (ws[cellRef] && typeof ws[cellRef].v === "number") {
        ws[cellRef].z = "#,##0.0";
      }
    });

    // Các cột số tiền VND
    [6, 7, 8, 9, 10].forEach((C) => {
      const cellRef = XLSX.utils.encode_cell({ r: R, c: C });
      if (ws[cellRef] && typeof ws[cellRef].v === "number") {
        ws[cellRef].z = '#,##0 "₫"';
      }
    });
  }

  const wb = XLSX.utils.book_new();
  XLSX.utils.book_append_sheet(wb, ws, "Bảng lương");

  XLSX.writeFile(wb, fileName);

  return { fileName, workbook: wb };
}

export default {
  exportPayrollExcel,
};
