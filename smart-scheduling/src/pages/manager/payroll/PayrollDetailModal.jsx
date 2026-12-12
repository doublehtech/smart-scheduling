import { useEffect, useState } from "react";
import { getEmployeePayslip } from "../../../services/payrollService";
import { Loading } from "../../../components/FormKit";
import { ErrorMessage } from "../../../components/FormKit";
import { Modal } from "../../../components/FormKit";
import { formatMoney, fmtHours } from "../../../lib/formatters";

import { PAY_COLORS } from "./payrollData";

const STATUS_VI = {
  "On-Time": "Đúng giờ",
  COMPLETED: "Hoàn thành",
  Late: "Đi trễ",
  "Early-Departure": "Về sớm",
  Absent: "Vắng mặt",
  "Missing-Checkout": "Thiếu giờ ra",
};
const STATUS_HEX = {
  "On-Time": "#10b981",
  COMPLETED: "#10b981",
  Late: "#f59e0b",
  "Early-Departure": "#0ea5e9",
  Absent: "#ef4444",
  "Missing-Checkout": "#8b5cf6",
};

const th = "px-4 py-2.5 text-left text-[13px] font-semibold text-slate-600";

function Tile({ label, value, color }) {
  return (
    <div className="rounded-xl border border-slate-200 bg-white px-4 py-3">
      <div className="flex items-center gap-2 text-[13px] text-slate-500">
        {color && <span className="h-2 w-2 rounded-full" style={{ backgroundColor: color }} />}
        {label}
      </div>
      <div className="mt-0.5 text-[18px] font-semibold tabular-nums text-slate-900">{value}</div>
    </div>
  );
}

export default function PayrollDetailModal({ open, employeeId, query, periodLabel, onClose }) {
  const [detail, setDetail] = useState(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState("");

  useEffect(() => {
    if (!open || !employeeId) return undefined;
    let cancelled = false;
    queueMicrotask(() => {
      if (!cancelled) {
        setLoading(true);
        setError("");
        setDetail(null);
      }
    });
    getEmployeePayslip(employeeId, query)
      .then((d) => !cancelled && setDetail(d))
      .catch(() => !cancelled && setError("Không tải được chi tiết lương"))
      .finally(() => !cancelled && setLoading(false));
    return () => {
      cancelled = true;
    };
  }, [open, employeeId, query]);

  const emp = detail?.employee;
  const s = detail && {
    actualHours: detail.totalHours ?? 0,
    holidayHours: detail.holidayHours ?? 0,
    basePay: detail.basePay ?? 0,
    shiftCoefPay: detail.shiftCoefPay ?? 0,
    holidayPay: detail.holidayPay ?? 0,
    openShiftBonus: detail.openShiftBonus ?? 0,
    total: detail.netPay ?? 0,
  };

  const shifts = detail?.shifts || [];

  return (
    <Modal open={open} title={emp?.name ?? "Chi tiết lương"} onClose={onClose} maxWidth="max-w-2xl">
      {emp && (
        <p className="-mt-2 mb-4 text-[14px] text-slate-500">
          {emp.id} • {emp.roleTag} • {emp.contract} • {formatMoney(emp.hourlyWage)}/giờ{periodLabel ? ` • ${periodLabel}` : ""}
        </p>
      )}
      {error && <ErrorMessage message={error} />}
      {loading && <Loading text="Đang tải chi tiết..." />}

      {!loading && !error && detail && s && (
        <>
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <Tile label="Giờ thực tế" value={`${fmtHours(s.actualHours)} giờ`} />
            <Tile label="Lương giờ thường" value={formatMoney(s.basePay)} color={PAY_COLORS.base} />
            <Tile label="Tiền ngày lễ" value={formatMoney(s.holidayPay)} color="#d97706" />
            <Tile label="Thưởng ca trực mở" value={formatMoney(s.openShiftBonus)} color={PAY_COLORS.bonus} />
            <div className="sm:col-span-2 lg:col-span-3">
              <Tile label="Tổng lương thực lĩnh" value={formatMoney(s.total)} color="#0F172A" />
            </div>
          </div>

          <h3 className="mb-2 mt-6 text-[15px] font-semibold text-slate-900">Chi tiết ca làm việc</h3>
          <div className="overflow-x-auto rounded-xl border border-slate-200">
            <table className="w-full min-w-[700px] text-[14px]">
              <thead>
                <tr className="bg-slate-50">
                  <th className={th}>Ngày</th>
                  <th className={th}>Ca</th>
                  <th className={th}>Giờ vào – ra</th>
                  <th className={`${th} text-right`}>Giờ thực tế</th>
                  <th className={`${th} text-right`}>Hệ số ca</th>
                  <th className={`${th} text-left`}>Ngày lễ</th>
                  <th className={`${th} text-right`}>Thành tiền</th>
                </tr>
              </thead>
              <tbody>
                {shifts.length === 0 ? (
                  <tr>
                    <td colSpan={7} className="py-6 text-center text-slate-500">
                      Không có ca làm việc nào trong kỳ này.
                    </td>
                  </tr>
                ) : (
                  shifts.map((r, idx) => (
                    <tr key={r.id || idx} className="border-t border-slate-100 text-slate-900">
                      <td className="whitespace-nowrap px-4 py-2.5">{r.date}</td>
                      <td className="whitespace-nowrap px-4 py-2.5">
                        {r.shiftName}
                        <span className="block text-[12px] text-slate-500">{r.scheduled}</span>
                      </td>
                      <td className="whitespace-nowrap px-4 py-2.5 tabular-nums">
                        {r.checkIn || "--:--"} - {r.checkOut || "--:--"}
                        {(r.status === "Absent" || r.status === "Missing-Checkout") && (
                          <span
                            className="ml-2 inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-[12px] text-slate-800"
                            style={{ backgroundColor: `${STATUS_HEX[r.status]}1f` }}
                          >
                            <span className="h-1.5 w-1.5 rounded-full" style={{ backgroundColor: STATUS_HEX[r.status] }} />
                            {STATUS_VI[r.status] || r.status}
                          </span>
                        )}
                      </td>
                      <td className="px-4 py-2.5 text-right tabular-nums">{fmtHours(r.actualHours || r.hours || 0)}</td>
                      <td className="px-4 py-2.5 text-right tabular-nums">×{r.shiftMultiplier || 1}</td>
                      <td className="px-4 py-2.5 text-left text-[13px]">
                        {r.isHoliday ? (
                          <span className="inline-flex items-center rounded bg-amber-100 px-2 py-0.5 font-medium text-amber-800">
                            {r.holidayName || "Lễ"} (×{r.holidayMultiplier || 1.5})
                          </span>
                        ) : (
                          <span className="text-slate-400">—</span>
                        )}
                      </td>
                      <td className="px-4 py-2.5 text-right font-medium tabular-nums">{formatMoney(r.totalPay || r.basePay || 0)}</td>
                    </tr>
                  ))
                )}
                <tr className="border-t border-slate-200 bg-slate-50 font-semibold text-slate-900">
                  <td className="px-4 py-2.5" colSpan={3}>Cộng lương các ca</td>
                  <td className="px-4 py-2.5 text-right tabular-nums">{fmtHours(s.actualHours)}</td>
                  <td />
                  <td />
                  <td className="px-4 py-2.5 text-right tabular-nums">{formatMoney(s.basePay + s.shiftCoefPay + s.holidayPay)}</td>
                </tr>
              </tbody>
            </table>
          </div>

          {s.openShiftBonus > 0 && (
            <div className="mt-4 rounded-xl border border-purple-100 bg-purple-50/50 p-4">
              <div className="flex items-center justify-between text-[14px]">
                <span className="font-medium text-purple-900">+ Thưởng nhận ca trực mở hợp lệ trong kỳ:</span>
                <span className="font-semibold text-purple-700 tabular-nums">{formatMoney(s.openShiftBonus)}</span>
              </div>
            </div>
          )}

          <div className="mt-5 flex items-center justify-between rounded-xl bg-slate-900 px-5 py-4 text-white">
            <span className="text-[14px]">Tổng lương = Lương thường + Tiền ngày lễ + Thưởng ca trực mở</span>
            <b className="text-[20px] font-semibold tabular-nums">{formatMoney(s.total)}</b>
          </div>
        </>
      )}
    </Modal>
  );
}
