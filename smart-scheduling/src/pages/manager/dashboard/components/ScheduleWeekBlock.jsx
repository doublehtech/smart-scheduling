import React, { useState } from "react";
import Block from "./Block";
import { Avatar } from "../../../../components/TableKit";
import { DAYS, SHIFT_OPTIONS, SHIFT_STYLE } from "../dashboardData";
import { getNow } from "../../../../lib/dateUtils";
import { ChevronLeft, ChevronRight, X, Clock, Calendar, User, Briefcase, Info } from "lucide-react";

export default function ScheduleWeekBlock({
  weekLabel = "",
  schedule = [],
  pagination = null,
  onPageChange = () => {},
  onPerPageChange = () => {},
  loading = false,
}) {
  const todayIdx = (getNow().getDay() + 6) % 7; // 0 = Thứ 2
  const [selectedShift, setSelectedShift] = useState(null);

  const totalEmployees = pagination?.total ?? schedule.length;
  const currentPage = pagination?.current_page ?? 1;
  const lastPage = pagination?.last_page ?? 1;
  const from = pagination?.from ?? (schedule.length > 0 ? 1 : 0);
  const to = pagination?.to ?? schedule.length;
  const perPage = pagination?.per_page ?? 7;

  return (
    <>
      <Block
        title="Lịch làm việc tuần này"
        subtitle={
          totalEmployees === 0
            ? `${weekLabel} • Chưa có lịch`
            : `${weekLabel} • ${totalEmployees} nhân viên`
        }
        action={
          <div className="hidden items-center gap-3 text-[13px] text-slate-600 sm:flex">
            {SHIFT_OPTIONS.map((s) => (
              <span key={s} className="flex items-center gap-1.5">
                <span className="h-2.5 w-2.5 rounded-full" style={{ background: SHIFT_STYLE[s].dot }} />
                {s}
              </span>
            ))}
          </div>
        }
      >
        {schedule.length === 0 && !loading ? (
          <div className="rounded-xl border border-dashed border-slate-200 bg-white py-12 text-center text-[14px] font-medium text-slate-500">
            Tuần này chưa có lịch được công bố hoặc không có nhân viên phù hợp bộ lọc
          </div>
        ) : (
          <div className="space-y-3">
            <div className={`overflow-x-auto rounded-xl border border-slate-200 bg-white p-2 transition-opacity ${loading ? "opacity-60 pointer-events-none" : ""}`}>
              <table className="w-full min-w-[640px] border-separate border-spacing-x-1 border-spacing-y-1.5">
                <thead>
                  <tr>
                    <th className="sticky left-0 top-0 z-20 w-48 bg-white" />
                    {DAYS.map((d, i) => (
                      <th key={d} className="sticky top-0 z-10 bg-white pb-1 text-center text-[13px] font-medium">
                        <span
                          className={`inline-flex flex-col items-center leading-tight ${
                            i === todayIdx
                              ? "rounded-lg bg-slate-900 px-2.5 py-1 text-white shadow-sm"
                              : "text-slate-500"
                          }`}
                        >
                          <span className="font-semibold">{d}</span>
                          {i === todayIdx && (
                            <span className="text-[10px] font-medium tracking-tight">Hôm nay</span>
                          )}
                        </span>
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {schedule.map((row) => (
                    <tr key={row.employeeId || row.employee}>
                      <td className="sticky left-0 z-10 bg-white pr-2">
                        <span className="flex items-center gap-2.5">
                          <Avatar name={row.employee} />
                          <span className="truncate text-[14px] font-medium text-slate-900" title={row.employee}>
                            {row.employee}
                          </span>
                        </span>
                      </td>
                      {row.shifts.map((s, i) => {
                        const st = s ? SHIFT_STYLE[s] : null;
                        const detail = row.details?.[i];

                        return (
                          <td
                            key={i}
                            onClick={() => {
                              if (detail) {
                                setSelectedShift({
                                  ...detail,
                                  employee: row.employee,
                                  roleTag: row.roleTag,
                                  dayName: DAYS[i],
                                });
                              }
                            }}
                            className={`rounded-lg px-1.5 py-2 text-center text-[13px] font-medium transition-all ${
                              detail
                                ? "cursor-pointer hover:opacity-85 hover:shadow-sm"
                                : ""
                            } ${i === todayIdx && !s ? "bg-slate-50" : ""}`}
                            style={st ? { background: st.bg, color: st.fg } : { color: "#cbd5e1" }}
                            title={detail ? `Bấm xem chi tiết ${detail.shiftName}` : undefined}
                          >
                            {s ?? "—"}
                          </td>
                        );
                      })}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>

            {/* THANH PHÂN TRANG NHÂN VIÊN */}
            {totalEmployees > 0 && (
              <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-2 text-[13.5px] text-slate-600">
                <div className="flex items-center gap-3">
                  <span>
                    Đang hiển thị <b className="font-semibold text-slate-900">{from}–{to}</b> trong tổng số <b className="font-semibold text-slate-900">{totalEmployees}</b> nhân viên
                  </span>
                  <div className="flex items-center gap-1.5 pl-2">
                    <span className="text-slate-400">|</span>
                    <label className="flex items-center gap-1 text-[13px] text-slate-500">
                      Hiển thị
                      <select
                        value={perPage}
                        onChange={(e) => onPerPageChange(Number(e.target.value))}
                        className="rounded-md border border-slate-200 bg-white px-2 py-1 text-[13px] font-medium text-slate-800 outline-none focus:border-slate-400"
                        aria-label="Số nhân viên mỗi trang"
                      >
                        <option value={7}>7 / trang</option>
                        <option value={10}>10 / trang</option>
                        <option value={15}>15 / trang</option>
                      </select>
                    </label>
                  </div>
                </div>

                <div className="flex items-center gap-1">
                  <button
                    type="button"
                    disabled={currentPage <= 1 || loading}
                    onClick={() => onPageChange(currentPage - 1)}
                    className="inline-flex h-8 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 text-[13px] font-medium text-slate-700 transition-colors hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                  >
                    <ChevronLeft size={15} /> Trang trước
                  </button>

                  <div className="flex items-center gap-1 px-1">
                    {Array.from({ length: lastPage }, (_, idx) => idx + 1)
                      .filter((p) => p === 1 || p === lastPage || Math.abs(p - currentPage) <= 1)
                      .map((p, idx, arr) => {
                        const prev = arr[idx - 1];
                        return (
                          <React.Fragment key={p}>
                            {prev && p - prev > 1 && <span className="px-1 text-slate-400">...</span>}
                            <button
                              type="button"
                              onClick={() => onPageChange(p)}
                              disabled={loading}
                              className={`h-8 min-w-[32px] rounded-lg px-2 text-[13px] font-semibold transition-colors ${
                                p === currentPage
                                  ? "bg-slate-900 text-white shadow-sm"
                                  : "border border-slate-200 bg-white text-slate-700 hover:bg-slate-50"
                              }`}
                            >
                              {p}
                            </button>
                          </React.Fragment>
                        );
                      })}
                  </div>

                  <button
                    type="button"
                    disabled={currentPage >= lastPage || loading}
                    onClick={() => onPageChange(currentPage + 1)}
                    className="inline-flex h-8 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 text-[13px] font-medium text-slate-700 transition-colors hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                  >
                    Trang tiếp <ChevronRight size={15} />
                  </button>
                </div>
              </div>
            )}
          </div>
        )}
      </Block>

      {/* MODAL CHI TIẾT CA LÀM */}
      {selectedShift && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4 backdrop-blur-sm animate-in fade-in duration-150">
          <div className="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl">
            <div className="flex items-start justify-between border-b border-slate-100 pb-4">
              <div>
                <h3 className="text-[17px] font-bold text-slate-900">Chi tiết ca làm việc</h3>
                <p className="mt-0.5 text-[13px] text-slate-500">
                  {selectedShift.dayName}, {selectedShift.date}
                </p>
              </div>
              <button
                type="button"
                onClick={() => setSelectedShift(null)}
                className="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
                aria-label="Đóng"
              >
                <X size={18} />
              </button>
            </div>

            <div className="mt-4 space-y-3.5 text-[14px]">
              <div className="flex items-center gap-3 rounded-xl bg-slate-50 p-3">
                <Avatar name={selectedShift.employee} size="lg" />
                <div>
                  <p className="font-semibold text-slate-900">{selectedShift.employee}</p>
                  <p className="text-[12.5px] text-slate-500">{selectedShift.roleTag}</p>
                </div>
              </div>

              <div className="grid grid-cols-2 gap-3 pt-1">
                <div className="rounded-xl border border-slate-100 p-3">
                  <div className="flex items-center gap-1.5 text-[12px] font-medium text-slate-500">
                    <Clock size={14} className="text-slate-400" /> Ca làm
                  </div>
                  <p className="mt-1 font-semibold text-slate-900">{selectedShift.shiftName}</p>
                </div>

                <div className="rounded-xl border border-slate-100 p-3">
                  <div className="flex items-center gap-1.5 text-[12px] font-medium text-slate-500">
                    <Clock size={14} className="text-slate-400" /> Giờ làm việc
                  </div>
                  <p className="mt-1 font-semibold text-slate-900">
                    {selectedShift.startTime} - {selectedShift.endTime}
                  </p>
                </div>

                <div className="rounded-xl border border-slate-100 p-3">
                  <div className="flex items-center gap-1.5 text-[12px] font-medium text-slate-500">
                    <Briefcase size={14} className="text-slate-400" /> Vị trí công việc
                  </div>
                  <p className="mt-1 font-semibold text-slate-900">{selectedShift.roleTag}</p>
                </div>

                <div className="rounded-xl border border-slate-100 p-3">
                  <div className="flex items-center gap-1.5 text-[12px] font-medium text-slate-500">
                    <Info size={14} className="text-slate-400" /> Trạng thái
                  </div>
                  <p className="mt-1 font-semibold text-emerald-700">
                    {selectedShift.status === "CONFIRMED" ? "Đã xác nhận" : "Đã xếp ca"}
                  </p>
                </div>
              </div>
            </div>

            <div className="mt-6 flex justify-end">
              <button
                type="button"
                onClick={() => setSelectedShift(null)}
                className="rounded-xl bg-slate-900 px-4 py-2 text-[14px] font-semibold text-white transition-colors hover:bg-slate-800"
              >
                Đóng
              </button>
            </div>
          </div>
        </div>
      )}
    </>
  );
}
