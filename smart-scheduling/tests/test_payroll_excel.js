import test from "node:test";
import assert from "node:assert/strict";
import * as XLSX from "xlsx";
import { exportPayrollExcel } from "../src/pages/manager/payroll/exportPayrollExcel.js";
import { computeTotals } from "../src/services/payrollService.js";

test("Xuất Excel: đúng cột, tên file BANG_LUONG_THANG_MM_YYYY.xlsx, không có cột ca đêm", async (t) => {
  const mockRows = [
    {
      id: 1,
      employeeId: "NV001",
      name: "Nguyễn Minh Quân",
      contract: "Full-time",
      actualHours: 10,
      holidayHours: 0,
      hourlyWage: 28000,
      basePay: 280000,
      holidayPay: 0,
      openShiftBonus: 50000,
      total: 330000,
    },
    {
      id: 2,
      employeeId: "NV002",
      name: "Trần Minh Anh",
      contract: "Part-time",
      actualHours: 4,
      holidayHours: 4,
      hourlyWage: 20000,
      basePay: 80000,
      holidayPay: 40000,
      openShiftBonus: 0,
      total: 120000,
    },
  ];

  const mockTotals = computeTotals(mockRows);

  const mockData = {
    periodLabel: "Tháng 10/2026",
    from: "2026-10-01",
    to: "2026-10-31",
    isLocked: false,
  };

  const { fileName, workbook } = exportPayrollExcel({
    data: mockData,
    rows: mockRows,
    totals: mockTotals,
    user: { name: "Quản lý Demo" },
  });

  // 1. Kiểm tra tên file đúng chuẩn BANG_LUONG_THANG_MM_YYYY.xlsx
  assert.equal(fileName, "BANG_LUONG_THANG_10_2026.xlsx");

  // 2. Đọc sheet và kiểm tra các cột
  const sheet = workbook.Sheets["Bảng lương"];
  assert.ok(sheet, "Sheet Bảng lương phải tồn tại");

  const rows = XLSX.utils.sheet_to_json(sheet, { header: 1 });
  const headers = rows[5]; // Dòng thứ 6 là header

  const expectedHeaders = [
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

  assert.deepEqual(headers, expectedHeaders);

  // 3. Đảm bảo KHÔNG có cột ca đêm
  assert.ok(!headers.includes("Giờ ca đêm"), "Không được có cột Giờ ca đêm");
  assert.ok(!headers.includes("Tăng theo hệ số"), "Không được có cột Tăng theo hệ số");

  // 4. Kiểm tra dòng 1 (NV001)
  const row1 = rows[6];
  assert.equal(row1[0], 1); // STT
  assert.equal(row1[1], "NV001");
  assert.equal(row1[2], "Nguyễn Minh Quân");
  assert.equal(row1[4], 10); // 10 giờ
  assert.equal(row1[6], 28000); // 28.000đ
  assert.equal(row1[7], 280000); // 280.000đ
  assert.equal(row1[9], 50000); // Thưởng 50.000đ
  assert.equal(row1[10], 330000); // Tổng 330.000đ
  assert.equal(row1[11], "CHƯA CHỐT");

  // 5. Kiểm tra dòng tổng cộng
  const footerRow = rows[8];
  assert.equal(footerRow[0], "Tổng cộng");
  assert.equal(footerRow[1], "2 nhân viên");
  assert.equal(footerRow[4], 14); // 10 + 4
  assert.equal(footerRow[5], 4); // 0 + 4
  assert.equal(footerRow[7], 360000); // 280.000 + 80.000
  assert.equal(footerRow[8], 40000); // 0 + 40.000
  assert.equal(footerRow[9], 50000); // 50.000 + 0
  assert.equal(footerRow[10], 450000); // 330.000 + 120.000
});

