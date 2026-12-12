import { useEffect, useMemo, useState } from "react";
import { Modal } from "../../../../components/FormKit";
import { Button } from "../../../../components/FormKit";
import { Field, inputClass } from "../../../../components/PageKit";
import { roleLabel } from "../leaveShared";
import { validateLeaveReason } from "../../../../lib/validators";
import { list as listEmployees } from "../../../../services/employeeService";
import { getEmployeeShiftsOnDate } from "../../../../services/leaveService";
import { getNow, toISO } from "../../../../lib/dateUtils";

const DAYS = ["Chủ nhật", "Thứ 2", "Thứ 3", "Thứ 4", "Thứ 5", "Thứ 6", "Thứ 7"];
const dayLabel = (iso) => `${DAYS[new Date(`${iso}T00:00`).getDay()]}, ${iso.split("-").reverse().join("/")}`;

// Hộp thoại quản lý tạo đơn xin nghỉ HỘ nhân viên:
//  - chỉ chọn nhân viên đang làm việc
//  - chỉ chọn ngày từ hôm nay trở đi
//  - ca hiển thị là ca thật của nhân viên đó trong ngày đã chọn (không có ca thì để trống)
export default function CreateLeaveModal({ onClose, onSubmit }) {
  const today = toISO(getNow());
  const [employees, setEmployees] = useState([]);
  const [loadingEmp, setLoadingEmp] = useState(true);
  const [form, setForm] = useState({ employeeId: "", isoDate: "", shiftId: "", leaveType: "emergency", reason: "" });
  const [shifts, setShifts] = useState([]);
  const [loadingShifts, setLoadingShifts] = useState(false);
  const [shiftError, setShiftError] = useState("");
  const [error, setError] = useState("");
  const [submitting, setSubmitting] = useState(false);

  // Nhân viên đang làm việc (bỏ nhân viên nghỉ việc và tài khoản Quản lý vì không xếp ca)
  useEffect(() => {
    let cancelled = false;
    listEmployees()
      .then((rows) => {
        if (cancelled) return;
        const active = (rows || [])
          .filter((e) => String(e.trang_thai || "").toUpperCase() === "ACTIVE" && !/quản lý|manager/i.test(String(e.role || e.roleTag || "")))
          .sort((a, b) => String(a.name).localeCompare(String(b.name), "vi"));
        setEmployees(active);
      })
      .catch(() => !cancelled && setError("Không tải được danh sách nhân viên."))
      .finally(() => !cancelled && setLoadingEmp(false));
    return () => {
      cancelled = true;
    };
  }, []);

  // Đổi nhân viên hoặc ngày thì tải lại ca của nhân viên đó trong ngày
  useEffect(() => {
    setForm((f) => ({ ...f, shiftId: "" }));
    setShifts([]);
    setShiftError("");
    if (!form.employeeId || !form.isoDate) return undefined;
    if (form.isoDate < today) {
      setShiftError("Chỉ được chọn ngày từ hôm nay trở đi.");
      return undefined;
    }
    let cancelled = false;
    setLoadingShifts(true);
    getEmployeeShiftsOnDate(form.employeeId, form.isoDate)
      .then((rows) => !cancelled && setShifts(rows))
      .catch((err) => !cancelled && setShiftError(err.message || "Không tải được ca."))
      .finally(() => !cancelled && setLoadingShifts(false));
    return () => {
      cancelled = true;
    };
  }, [form.employeeId, form.isoDate, today]);

  const set = (key) => (e) => {
    setForm((f) => ({ ...f, [key]: e.target.value }));
    setError("");
  };

  const selectedEmp = useMemo(() => employees.find((e) => String(e.nhan_vien_id) === String(form.employeeId)), [employees, form.employeeId]);

  const submit = async (e) => {
    e.preventDefault();
    if (submitting) return;
    if (!form.employeeId) return setError("Vui lòng chọn nhân viên xin nghỉ.");
    if (!form.isoDate) return setError("Vui lòng chọn ngày xin nghỉ.");
    if (form.isoDate < today) return setError("Ngày xin nghỉ không được là ngày trong quá khứ.");
    if (!form.shiftId) return setError("Vui lòng chọn ca làm việc cần xin nghỉ.");
    const reasonCheck = validateLeaveReason(form.reason);
    if (!reasonCheck.valid) return setError(reasonCheck.error);

    setSubmitting(true);
    try {
      await onSubmit({
        employeeId: form.employeeId,
        shiftId: form.shiftId,
        reason: reasonCheck.value,
        leaveType: form.leaveType === "planned" ? "planned" : "unpaid",
      });
    } catch (err) {
      setError(err?.message || "Không tạo được đơn xin nghỉ.");
      setSubmitting(false);
    }
  };

  const noShift = form.employeeId && form.isoDate && !loadingShifts && !shiftError && shifts.length === 0;

  return (
    <Modal open title="Tạo đơn xin nghỉ" onClose={onClose}>
      <form onSubmit={submit} className="space-y-4 text-[15px]">
        {error && (
          <p role="alert" className="rounded-md border border-slate-300 bg-slate-50 px-3 py-2 text-[14px] text-slate-900">
            {error}
          </p>
        )}

        <Field label="Nhân viên xin nghỉ">
          <select value={form.employeeId} onChange={set("employeeId")} disabled={loadingEmp} className={inputClass}>
            <option value="">{loadingEmp ? "Đang tải danh sách..." : "-- Chọn nhân viên đang làm việc --"}</option>
            {employees.map((emp) => (
              <option key={emp.nhan_vien_id} value={emp.nhan_vien_id}>
                {emp.name} ({emp.id} - {roleLabel(emp.roleTag) || emp.role})
              </option>
            ))}
          </select>
        </Field>

        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Ngày xin nghỉ">
            <input type="date" min={today} value={form.isoDate} onChange={set("isoDate")} className={inputClass} />
          </Field>
          <Field label="Ca làm việc">
            <select
              value={form.shiftId}
              onChange={set("shiftId")}
              disabled={!form.employeeId || !form.isoDate || loadingShifts || shifts.length === 0}
              className={inputClass}
            >
              <option value="">
                {loadingShifts
                  ? "Đang tải ca..."
                  : !form.employeeId || !form.isoDate
                    ? "-- Chọn nhân viên và ngày --"
                    : shifts.length === 0
                      ? "Không có ca trong ngày"
                      : "-- Chọn ca --"}
              </option>
              {shifts.map((s) => (
                <option key={s.id} value={s.id} disabled={!s.eligible}>
                  {s.shiftName} ({s.startTime} - {s.endTime}){!s.eligible ? " (đã có đơn xin nghỉ)" : ""}
                </option>
              ))}
            </select>
          </Field>
        </div>

        {shiftError && <p className="text-[13px] text-rose-600">{shiftError}</p>}
        {noShift && (
          <p className="text-[13px] text-slate-500">
            {selectedEmp?.name || "Nhân viên này"} không có ca làm việc chính thức nào chưa bắt đầu vào {dayLabel(form.isoDate)}. Ca chỉ hiện khi lịch tuần đã được công bố.
          </p>
        )}

        <Field label="Loại nghỉ">
          <select value={form.leaveType} onChange={set("leaveType")} className={inputClass}>
            <option value="emergency">Nghỉ đột xuất</option>
            <option value="planned">Nghỉ phép cá nhân (đã lên lịch)</option>
          </select>
        </Field>

        <Field label="Lý do xin nghỉ">
          <textarea
            rows={3}
            value={form.reason}
            onChange={set("reason")}
            placeholder="Nhập lý do cụ thể..."
            className="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-[15px] text-slate-900 outline-none placeholder:text-slate-500 focus:border-[#0F172A] focus:ring-4 focus:ring-[#0F172A]/20"
          />
        </Field>

        <div className="flex justify-end gap-3">
          <Button type="button" variant="outline" size="lg" onClick={onClose}>
            Hủy
          </Button>
          <Button type="submit" size="lg" loading={submitting} disabled={!form.shiftId}>
            Tạo đơn
          </Button>
        </div>
      </form>
    </Modal>
  );
}
