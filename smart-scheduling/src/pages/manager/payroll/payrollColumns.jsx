/* eslint-disable react-refresh/only-export-components */
import { Person, RowActions } from "../../../components/TableKit";
import { roleLabel, contractLabel } from "../../../components/PageKit";
import { formatMoney, fmtHours } from "../../../lib/formatters";

export function ContractPill({ value }) {
  return (
    <span className="inline-flex items-center whitespace-nowrap rounded-full border border-slate-200 bg-slate-50 px-2.5 py-0.5 text-[12px] font-medium text-slate-700">
      {contractLabel(value)}
    </span>
  );
}

/**
 * Định nghĩa các cột cho bảng Bảng lương (Manager Table)
 * Chuẩn hóa theo công thức: Tổng lương = Lương thường + Tiền ngày lễ + Thưởng ca trực mở
 * Bỏ hoàn toàn ca đêm và hệ số ca đêm.
 */
export function getPayrollColumns({ onOpenDetail }) {
  const num = "whitespace-nowrap tabular-nums";

  return [
    {
      key: "employee",
      label: "Nhân viên",
      className: "min-w-[210px]",
      render: (r) => <Person name={r.name} avatar={r.avatar} sub={`${r.employeeId} • ${roleLabel(r.roleTag)}`} />,
    },
    { key: "contract", label: "Hợp đồng", render: (r) => <ContractPill value={r.contract} /> },
    { key: "actual", label: "Giờ thực tế", align: "right", className: num, render: (r) => fmtHours(r.actualHours) },
    { key: "holiday", label: "Giờ lễ", align: "right", className: num, render: (r) => fmtHours(r.holidayHours) },
    { key: "wage", label: "Lương giờ", align: "right", className: num, render: (r) => formatMoney(r.hourlyWage) },
    { key: "base", label: "Lương thường", align: "right", className: num, render: (r) => formatMoney(r.basePay) },
    { key: "holidayPay", label: "Tiền ngày lễ", align: "right", className: num, render: (r) => formatMoney(r.holidayPay) },
    { key: "bonus", label: "Thưởng ca trực mở", align: "right", className: num, render: (r) => formatMoney(r.openShiftBonus) },
    { key: "total", label: "Tổng lương", align: "right", className: `${num} font-semibold text-slate-900`, render: (r) => formatMoney(r.total) },
    {
      key: "actions",
      label: "",
      align: "right",
      render: (r) => (
        <RowActions
          label={`Thao tác với ${r.name}`}
          items={[{ label: "Xem chi tiết", onClick: () => onOpenDetail(r.employeeId) }]}
        />
      ),
    },
  ];
}

/**
 * Định nghĩa dòng tổng cộng ở chân bảng
 */
export function getPayrollFooter(totals) {
  return {
    employee: `Tổng cộng (${totals.employeeCount || 0} nhân viên)`,
    actual: fmtHours(totals.actualHours || 0),
    holiday: fmtHours(totals.holidayHours || 0),
    wage: "—",
    base: formatMoney(totals.basePay || 0),
    holidayPay: formatMoney(totals.holidayPay || 0),
    bonus: formatMoney(totals.openShiftBonus || 0),
    total: formatMoney(totals.total || 0),
  };
}
