// =============================================================================
// Giải thích kết quả xếp lịch OR-Tools cho Quản lý
// - Vì sao mỗi suất (ngày, ca, vai trò) ĐỦ / THIẾU người
// - Vì sao chọn người này, vì sao không chọn người kia
// - "Vì sao không phải người này?": giải lại khi thay người và so điểm từng tiêu chí
// =============================================================================
import { useEffect, useMemo, useState } from "react";
import { AlertTriangle, CheckCircle2, ChevronDown, Lightbulb, Loader2, Scale, XCircle, RefreshCw } from "lucide-react";
import { compareScheduleCandidates, getScheduleExplanations } from "../../../../services/scheduleService";
import { formatShiftName } from "../../../../lib/formatters";
import { matchesSearch } from "../../../../lib/searchUtils";
import { getNow, toISO } from "../../../../lib/dateUtils";

const NOT_CHOSEN_PREVIEW = 3;

const fmtDate = (iso) => (iso ? iso.split("-").reverse().slice(0, 2).join("/") : "");
const fmtPoint = (v) => `${v > 0 ? "+" : ""}${Number(v).toLocaleString("vi-VN")}`;

const REASON_STYLE = {
  POSITIVE: "text-emerald-700",
  HARD: "text-rose-700",
  SOFT: "text-amber-700",
  INFO: "text-slate-600",
};

function ReasonList({ reasons }) {
  return (
    <ul className="mt-1 space-y-0.5">
      {reasons.map((r, i) => (
        <li key={`${r.code}_${i}`} className={`text-[13px] leading-snug ${REASON_STYLE[r.kind] || "text-slate-600"}`}>
          • {r.text}
        </li>
      ))}
    </ul>
  );
}

function CompareResult({ result }) {
  if (!result) return null;
  if (result.error) {
    return <p className="mt-2 rounded-lg bg-rose-50 px-3 py-2 text-[13px] text-rose-700">{result.error}</p>;
  }
  return (
    <div className="mt-2 rounded-lg border border-indigo-200 bg-indigo-50/60 px-3 py-2.5 text-[13px] text-slate-800">
      <p className="leading-relaxed">{result.verdict}</p>
      {result.component_deltas?.length > 0 && (
        <table className="mt-2 w-full text-[12.5px]">
          <tbody>
            {result.component_deltas.map((c) => (
              <tr key={c.code} className="border-t border-indigo-100">
                <td className="py-1 pr-3 text-slate-600">{c.label}</td>
                <td className={`py-1 text-right tabular-nums font-semibold ${c.value > 0 ? "text-rose-700" : "text-emerald-700"}`}>
                  {fmtPoint(c.value)}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      {result.changes?.length > 2 && (
        <details className="mt-2">
          <summary className="cursor-pointer text-[12.5px] font-medium text-indigo-800">
            Xem {result.changes.length} thay đổi phân công kéo theo
          </summary>
          <ul className="mt-1 space-y-0.5 text-[12.5px] text-slate-600">
            {result.changes.map((c, i) => (
              <li key={i}>
                {c.change === "THEM" ? "＋" : "－"} {c.employee_name}: {formatShiftName(c.shift_name)} {c.day_name} ({fmtDate(c.date)})
              </li>
            ))}
          </ul>
        </details>
      )}
    </div>
  );
}

function SlotCard({ slot, weekMonday, open, onToggle }) {
  const [compare, setCompare] = useState({}); // employeeId -> {loading, result}
  const [showAllNotChosen, setShowAllNotChosen] = useState(false);
  const thieu = slot.status === "THIEU";
  const chosenA = slot.chosen.find((c) => !c.blocked) || slot.chosen[0];

  const runCompare = async (b) => {
    if (!chosenA) return;
    setCompare((s) => ({ ...s, [b.employee_id]: { loading: true } }));
    try {
      const res = await compareScheduleCandidates({
        weekMonday,
        date: slot.date,
        shiftId: slot.shift_id,
        roleTagId: slot.role_tag_id,
        chosenEmployeeId: chosenA.employee_id,
        alternativeEmployeeId: b.employee_id,
      });
      setCompare((s) => ({ ...s, [b.employee_id]: { result: res } }));
    } catch (err) {
      const msg = err?.response?.data?.message || err?.message || "Không so sánh được.";
      setCompare((s) => ({ ...s, [b.employee_id]: { result: { error: msg } } }));
    }
  };

  return (
    <div className={`rounded-xl border bg-white ${thieu ? "border-rose-200" : "border-slate-200"} ${open ? "shadow-sm" : ""}`}>
      <button
        type="button"
        onClick={onToggle}
        aria-expanded={open}
        className="flex w-full items-start gap-3 px-4 py-2.5 text-left cursor-pointer hover:bg-slate-50/70"
      >
        {thieu ? (
          <AlertTriangle className="mt-0.5 h-5 w-5 shrink-0 text-rose-600" />
        ) : (
          <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0 text-emerald-600" />
        )}
        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-center gap-2">
            <span className="text-[15px] font-semibold text-slate-900">
              {formatShiftName(slot.shift_name)} · {slot.day_name} {fmtDate(slot.date)} · {slot.role_name}
            </span>
            <span
              className={`rounded-full px-2 py-0.5 text-[12px] font-semibold ${
                thieu ? "bg-rose-50 text-rose-700 border border-rose-200" : "bg-emerald-50 text-emerald-700 border border-emerald-200"
              }`}
            >
              {thieu ? `Thiếu ${slot.missing_count}/${slot.required_count}` : `Đủ ${slot.assigned_count}/${slot.required_count}`}
            </span>
          </div>
          <p className={`mt-0.5 text-[13px] leading-relaxed text-slate-600 ${open ? "" : "line-clamp-1"}`}>{slot.summary}</p>
        </div>
        <ChevronDown className={`mt-1 h-4 w-4 shrink-0 text-slate-400 transition-transform ${open ? "rotate-180" : ""}`} />
      </button>

      {open && (
        <div className="space-y-4 border-t border-slate-100 px-4 py-3">
          {slot.suggestions?.length > 0 && (
            <div className="rounded-lg bg-amber-50 px-3 py-2">
              <p className="flex items-center gap-1.5 text-[13px] font-semibold text-amber-800">
                <Lightbulb className="h-4 w-4" /> Gợi ý xử lý
              </p>
              <ul className="mt-1 space-y-0.5 text-[13px] text-amber-900">
                {slot.suggestions.map((s, i) => <li key={i}>• {s}</li>)}
              </ul>
            </div>
          )}

          <div>
            <p className="text-[12.5px] font-semibold uppercase tracking-wide text-slate-500">
              Được chọn ({slot.chosen.length})
            </p>
            {slot.chosen.length === 0 && <p className="mt-1 text-[13px] text-slate-400">Chưa có ai.</p>}
            <div className="mt-1.5 space-y-2">
              {slot.chosen.map((u) => (
                <div key={u.employee_id} className={`rounded-lg px-3 py-2 ${u.blocked ? "bg-rose-50" : "bg-emerald-50/60"}`}>
                  <p className="text-[14px] font-semibold text-slate-900">
                    {u.employee_name} <span className="font-normal text-slate-500">· {u.shifts_in_week} ca / {u.hours_in_week} giờ tuần này</span>
                  </p>
                  <ReasonList reasons={u.reasons} />
                </div>
              ))}
            </div>
          </div>

          {slot.not_chosen.length > 0 && (
            <div>
              <p className="text-[12.5px] font-semibold uppercase tracking-wide text-slate-500">
                Không được chọn ({slot.not_chosen.length})
              </p>
              <div className="mt-1.5 space-y-2">
                {(showAllNotChosen ? slot.not_chosen : slot.not_chosen.slice(0, NOT_CHOSEN_PREVIEW)).map((u) => {
                  const cmp = compare[u.employee_id];
                  return (
                    <div key={u.employee_id} className="rounded-lg border border-slate-100 px-3 py-2">
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <p className="text-[14px] font-semibold text-slate-900">
                          {u.employee_name}{" "}
                          <span className="font-normal text-slate-500">· {u.shifts_in_week} ca / {u.hours_in_week} giờ</span>
                          {u.blocked && (
                            <span className="ml-2 inline-flex items-center gap-1 rounded bg-rose-50 px-1.5 py-0.5 text-[11.5px] font-medium text-rose-700">
                              <XCircle className="h-3 w-3" /> Không thể xếp
                            </span>
                          )}
                        </p>
                        {chosenA && (
                          <button
                            type="button"
                            disabled={cmp?.loading}
                            onClick={() => runCompare(u)}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-1 text-[12.5px] font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-60 cursor-pointer"
                            title={`So sánh nếu xếp ${u.employee_name} thay ${chosenA.employee_name}`}
                          >
                            {cmp?.loading ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <Scale className="h-3.5 w-3.5" />}
                            Vì sao không phải người này?
                          </button>
                        )}
                      </div>
                      <ReasonList reasons={u.reasons} />
                      <CompareResult result={cmp?.result} />
                    </div>
                  );
                })}
              </div>
              {slot.not_chosen.length > NOT_CHOSEN_PREVIEW && (
                <button
                  type="button"
                  onClick={() => setShowAllNotChosen((v) => !v)}
                  className="mt-2 text-[13px] font-medium text-slate-600 underline underline-offset-2 hover:text-slate-900 cursor-pointer"
                >
                  {showAllNotChosen ? "Thu gọn" : `Xem thêm ${slot.not_chosen.length - NOT_CHOSEN_PREVIEW} người`}
                </button>
              )}
            </div>
          )}
        </div>
      )}
    </div>
  );
}

export default function ScheduleExplanationView({ weekMonday, search = "", refreshKey = 0, onGoToCurrentWeek }) {
  const [state, setState] = useState({ loading: true, data: null, error: "" });
  const [onlyShort, setOnlyShort] = useState(true);
  const [showPastDays, setShowPastDays] = useState(false);
  const [openKey, setOpenKey] = useState(null);
  const [reload, setReload] = useState(0);

  const todayIso = toISO(getNow());
  const weekSunday = useMemo(() => {
    if (!weekMonday) return "";
    const d = new Date(`${weekMonday}T00:00:00`);
    d.setDate(d.getDate() + 6);
    return toISO(d);
  }, [weekMonday]);
  // Tuần đã kết thúc: giải thích không còn giá trị điều hành, nhường chỗ cho tuần hiện tại
  const isPastWeek = Boolean(weekSunday) && weekSunday < todayIso;

  useEffect(() => {
    setOpenKey(null);
    if (!weekMonday || isPastWeek) {
      setState({ loading: false, data: null, error: "" });
      return undefined;
    }
    let cancelled = false;
    setState({ loading: true, data: null, error: "" });
    getScheduleExplanations(weekMonday)
      .then((data) => !cancelled && setState({ loading: false, data, error: "" }))
      .catch((err) => !cancelled && setState({
        loading: false, data: null,
        error: err?.response?.data?.message || err?.message || "Không tải được phần giải thích.",
      }));
    return () => { cancelled = true; };
  }, [weekMonday, isPastWeek, refreshKey, reload]);

  const allSlots = useMemo(() => state.data?.explanations || [], [state.data]);
  // Ngày đã qua trong tuần hiện tại: ẩn mặc định
  const pastDayCount = allSlots.filter((s) => s.date < todayIso).length;
  const slots = useMemo(
    () => (showPastDays ? allSlots : allSlots.filter((s) => s.date >= todayIso)),
    [allSlots, showPastDays, todayIso]
  );
  const shortCount = slots.filter((s) => s.status === "THIEU").length;
  const visible = useMemo(() => {
    let list = onlyShort ? slots.filter((s) => s.status === "THIEU") : slots;
    if (search.trim()) {
      list = list.filter((s) => matchesSearch(search, [
        s.shift_name, s.day_name, s.role_name, s.date,
        ...s.chosen.map((u) => u.employee_name), ...s.not_chosen.map((u) => u.employee_name),
      ]));
    }
    return list;
  }, [slots, onlyShort, search]);

  if (isPastWeek) {
    return (
      <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-dashed border-slate-200 bg-white px-4 py-5 text-[14px] text-slate-600">
        <span>Tuần này đã kết thúc. Phần giải thích chỉ hiển thị cho tuần hiện tại và các tuần sắp tới.</span>
        {onGoToCurrentWeek && (
          <button type="button" onClick={onGoToCurrentWeek} className="font-semibold text-[#0F172A] underline underline-offset-2 cursor-pointer">
            Xem tuần hiện tại
          </button>
        )}
      </div>
    );
  }

  if (state.loading) {
    return (
      <div className="flex flex-col items-center justify-center rounded-xl border border-slate-100 bg-white py-16">
        <Loader2 className="h-7 w-7 animate-spin text-slate-400" />
        <p className="mt-3 text-sm text-slate-500">Đang phân tích kết quả xếp lịch...</p>
      </div>
    );
  }
  if (state.error) {
    return (
      <div className="flex items-center justify-between gap-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-[14px] text-rose-700">
        <span>{state.error}</span>
        <button type="button" onClick={() => setReload((v) => v + 1)} className="inline-flex items-center gap-1 font-medium cursor-pointer">
          <RefreshCw className="h-4 w-4" /> Thử lại
        </button>
      </div>
    );
  }
  if (!state.data?.has_schedule) {
    return <p className="rounded-xl border border-dashed border-slate-200 bg-white py-10 text-center text-sm text-slate-500">Tuần này chưa có lịch để giải thích.</p>;
  }

  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50/60 px-4 py-3">
        <p className="text-[13.5px] text-slate-700">
          <span className="font-semibold">{slots.length}</span> suất cần người ·{" "}
          <span className={shortCount ? "font-semibold text-rose-700" : "font-semibold text-emerald-700"}>{shortCount} suất thiếu</span>
          {state.data.hard_violations > 0 && (
            <span className="font-semibold text-rose-700"> · {state.data.hard_violations} phân công vi phạm ràng buộc</span>
          )}
          <span className="block text-[12.5px] text-slate-500">
            Giải thích theo đúng ràng buộc và tiêu chí ưu tiên của bộ máy OR-Tools, áp dụng cho lịch hiện tại (kể cả phần đã chỉnh tay).
            {pastDayCount > 0 && (
              <>
                {" "}
                <button
                  type="button"
                  onClick={() => setShowPastDays((v) => !v)}
                  className="font-medium text-slate-700 underline underline-offset-2 cursor-pointer"
                >
                  {showPastDays ? "Ẩn các ngày đã qua" : `Hiện cả ${pastDayCount} suất của ngày đã qua`}
                </button>
              </>
            )}
          </span>
        </p>
        <div className="inline-flex h-9 items-center rounded-lg border border-slate-200 bg-white p-0.5 text-[13px]">
          {[[true, `Suất thiếu (${shortCount})`], [false, `Tất cả (${slots.length})`]].map(([v, label]) => (
            <button
              key={String(v)}
              type="button"
              aria-pressed={onlyShort === v}
              onClick={() => setOnlyShort(v)}
              className={`h-full rounded-md px-3 font-medium cursor-pointer ${onlyShort === v ? "bg-[#0F172A] text-white" : "text-slate-600 hover:text-slate-900"}`}
            >
              {label}
            </button>
          ))}
        </div>
      </div>

      {state.data.warnings?.map((w, i) => (
        <p key={i} className="rounded-lg bg-amber-50 px-3 py-2 text-[13px] text-amber-800">{w}</p>
      ))}

      {visible.length === 0 ? (
        <p className="rounded-xl border border-dashed border-slate-200 bg-white py-8 text-center text-sm text-slate-500">
          {onlyShort ? "Không có suất nào thiếu người. Chọn \"Tất cả\" để xem vì sao từng người được chọn." : "Không có suất phù hợp bộ lọc."}
        </p>
      ) : (
        /* Khung cố định chiều cao, cuộn bên trong: không kéo dài cả trang */
        <div className="max-h-[min(640px,65vh)] space-y-2 overflow-y-auto rounded-xl border border-slate-200 bg-slate-50/50 p-2 [scrollbar-gutter:stable]">
          {visible.map((slot) => {
            const key = `${weekMonday}_${slot.date}_${slot.shift_id}_${slot.role_tag_id}`;
            return (
              <SlotCard
                key={key}
                slot={slot}
                weekMonday={weekMonday}
                open={openKey === key}
                onToggle={() => setOpenKey((k) => (k === key ? null : key))}
              />
            );
          })}
        </div>
      )}
    </div>
  );
}
