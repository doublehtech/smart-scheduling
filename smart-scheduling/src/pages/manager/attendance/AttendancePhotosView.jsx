// =============================================================================
// FILE NÀY LÀM GÌ: Chế độ xem "Ảnh check-in" theo ngày/ca và danh sách chưa check-in (Manager)
// Loại: View Component
// =============================================================================

import { useEffect, useMemo, useRef, useState } from "react";
import { AlertTriangle, CameraOff, Clock, ImageOff, ShieldAlert, Undo2, Users, ZoomIn } from "lucide-react";
import { Button, Modal } from "../../../components/FormKit";
import { StatusPill } from "../../../components/TableKit";
import { inputClass } from "../../../components/PageKit";
import { formatShiftName } from "../../../lib/formatters";
import {
  cancelAttendanceFraud,
  fetchAttendancePhotoBlobUrl,
  markAttendanceFraud,
} from "../../../services/attendanceService";
import { STATUS_HEX, STATUS_VI, WarningBadges } from "./attendanceHelpers";

/**
 * Thẻ hiển thị từng ảnh check-in qua endpoint riêng tư (axios blob + URL.createObjectURL).
 */
function PhotoCard({ row, blobUrl, loadError, onZoom, onMarkFraud, onCancelFraud }) {
  const status = row.photo_status || (row.has_photo ? "available" : "none");
  const isFraud = Boolean(row.gian_lan);

  return (
    <div
      className={`rounded-2xl border bg-white overflow-hidden shadow-2xs flex flex-col ${
        isFraud ? "border-rose-300 ring-1 ring-rose-200" : "border-slate-200/90"
      }`}
    >
      <div className="relative aspect-[4/3] bg-slate-100 flex items-center justify-center overflow-hidden">
        {status === "available" ? (
          blobUrl ? (
            <button
              type="button"
              onClick={() => onZoom({ row, blobUrl })}
              className="group relative h-full w-full cursor-pointer focus:outline-none"
              aria-label={`Phóng to ảnh check-in của ${row.employeeName}`}
            >
              <img
                src={blobUrl}
                alt={`Ảnh check-in ${row.employeeName}`}
                className="h-full w-full object-cover transition-transform duration-200 group-hover:scale-[1.02]"
              />
              <span className="absolute right-2.5 bottom-2.5 inline-flex items-center gap-1 rounded-lg bg-[#0F172A]/75 px-2 py-1 text-[11.5px] font-medium text-white opacity-90 group-hover:opacity-100">
                <ZoomIn className="h-3.5 w-3.5" /> Phóng to
              </span>
            </button>
          ) : loadError ? (
            <div className="px-4 text-center text-[12.5px] text-slate-500 space-y-1">
              <ImageOff className="mx-auto h-6 w-6 text-slate-400" />
              <p>{loadError}</p>
            </div>
          ) : (
            <span className="text-[12.5px] text-slate-500">Đang tải ảnh...</span>
          )
        ) : status === "expired" ? (
          <div className="px-4 text-center text-[12.5px] text-slate-500 space-y-1">
            <Clock className="mx-auto h-6 w-6 text-slate-400" />
            <p className="font-medium text-slate-600">Ảnh đã hết hạn lưu</p>
          </div>
        ) : (
          <div className="px-4 text-center text-[12.5px] text-slate-500 space-y-1">
            <CameraOff className="mx-auto h-6 w-6 text-slate-400" />
            <p className="font-medium text-slate-600">Không có ảnh</p>
          </div>
        )}
      </div>

      <div className="p-3.5 space-y-2 flex-1 flex flex-col justify-between">
        <div>
          <div className="flex items-start justify-between gap-2">
            <div className="min-w-0">
              <p className="font-semibold text-[14px] text-[#0F172A] truncate">{row.employeeName}</p>
              <p className="text-[12px] text-slate-500 truncate">
                {row.employeeId} • {formatShiftName(row.shiftName)}
              </p>
            </div>
            <StatusPill hex={STATUS_HEX[row.status]}>{STATUS_VI[row.status] ?? row.status}</StatusPill>
          </div>

          <div className="mt-2 flex items-center justify-between text-[12.5px] text-slate-600 tabular-nums">
            <span>
              Giờ vào:{" "}
              <strong className={isFraud ? "text-rose-700 line-through" : "text-[#0F172A]"}>
                {(isFraud ? row.fraudCheckIn : row.checkIn) || "—"}
              </strong>
            </span>
            {row.khoang_cach_vao != null && (
              <span className="text-slate-500">Cách {row.khoang_cach_vao} m</span>
            )}
          </div>
        </div>

        <WarningBadges warnings={row.canh_bao} />

        {isFraud ? (
          <div className="rounded-xl border border-rose-200 bg-rose-50 p-2.5 text-[12.5px] text-rose-800 space-y-1.5">
            <p className="flex items-center gap-1.5 font-semibold">
              <ShieldAlert className="h-4 w-4 shrink-0" /> Gian lận – ca tính là vắng
            </p>
            {row.ly_do_gian_lan && <p className="break-words">Lý do: {row.ly_do_gian_lan}</p>}
            {row.thoi_gian_danh_dau_gian_lan && (
              <p className="text-rose-600/80">Đánh dấu lúc {row.thoi_gian_danh_dau_gian_lan}</p>
            )}
            <Button type="button" variant="outline" size="sm" icon={Undo2} onClick={() => onCancelFraud(row)}>
              Hủy đánh dấu
            </Button>
          </div>
        ) : (
          <Button
            type="button"
            variant="outline"
            size="sm"
            icon={ShieldAlert}
            className="!text-rose-700 !border-rose-200 hover:!bg-rose-50"
            onClick={() => onMarkFraud(row)}
          >
            Đánh dấu gian lận (tính vắng)
          </Button>
        )}
      </div>
    </div>
  );
}

/**
 * Hộp thoại xác nhận đánh dấu / hủy đánh dấu check-in gian lận.
 */
function FraudDialog({ action, onClose, onDone }) {
  const [reason, setReason] = useState("");
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");
  const row = action?.row;
  const isMark = action?.type === "mark";

  const submit = async () => {
    if (!row) return;
    const trimmed = reason.trim();
    if (isMark && trimmed.length < 5) {
      setError("Vui lòng nhập lý do (tối thiểu 5 ký tự).");
      return;
    }
    setSaving(true);
    setError("");
    try {
      const res = isMark
        ? await markAttendanceFraud(row.phan_cong_ca_id, trimmed)
        : await cancelAttendanceFraud(row.phan_cong_ca_id, trimmed);
      onDone(res?.message || (isMark ? "Đã đánh dấu gian lận." : "Đã hủy đánh dấu gian lận."));
    } catch (err) {
      setError(err?.response?.data?.message || err?.message || "Không thực hiện được, vui lòng thử lại.");
    } finally {
      setSaving(false);
    }
  };

  return (
    <Modal
      open={Boolean(action)}
      title={isMark ? "Đánh dấu check-in gian lận" : "Hủy đánh dấu gian lận"}
      onClose={() => {
        if (!saving) onClose();
      }}
      maxWidth="max-w-md"
    >
      {row && (
        <div className="space-y-3 text-left text-[13.5px] text-slate-700">
          <p>
            <strong className="text-[#0F172A]">{row.employeeName}</strong> ({row.employeeId}) •{" "}
            {formatShiftName(row.shiftName)} ngày {row.date}
          </p>
          {isMark ? (
            <div className="rounded-xl border border-rose-200 bg-rose-50 p-3 text-[13px] text-rose-800">
              Ca này sẽ được tính là <strong>VẮNG</strong>: 0 giờ công, không tính lương và không nhận thưởng ca trực mở.
              Nhân viên sẽ nhận thông báo kèm lý do. Ảnh check-in được giữ lại làm bằng chứng. Có thể hủy đánh dấu sau.
            </div>
          ) : (
            <div className="rounded-xl border border-slate-200 bg-slate-50 p-3 text-[13px]">
              Khôi phục giờ chấm công gốc
              {row.fraudCheckIn ? ` (vào ${row.fraudCheckIn}${row.fraudCheckOut ? `, ra ${row.fraudCheckOut}` : ""})` : ""};
              giờ công và lương của ca được tính lại.
            </div>
          )}
          <label className="block text-[13px] font-semibold text-slate-800">
            {isMark ? "Lý do (bắt buộc)" : "Ghi chú (tùy chọn)"}
            <textarea
              rows={3}
              maxLength={500}
              value={reason}
              disabled={saving}
              onChange={(e) => setReason(e.target.value)}
              placeholder={isMark ? "Ví dụ: ảnh chụp lại màn hình / không phải nhân viên này / dùng ảnh cũ" : ""}
              className={`${inputClass} mt-1.5`}
            />
          </label>
          {error && <p className="text-[13px] text-rose-700">{error}</p>}
          <div className="flex justify-end gap-2 pt-1">
            <Button type="button" variant="outline" onClick={onClose} disabled={saving}>
              Quay lại
            </Button>
            <Button type="button" variant={isMark ? "danger" : "primary"} loading={saving} onClick={submit}>
              {isMark ? "Xác nhận tính vắng" : "Hủy đánh dấu"}
            </Button>
          </div>
        </div>
      )}
    </Modal>
  );
}

export default function AttendancePhotosView({ rows = [], defaultDate, onChanged }) {
  const availableDates = useMemo(() => {
    const set = new Set(rows.map((r) => r.iso).filter(Boolean));
    return Array.from(set).sort((a, b) => (a < b ? 1 : -1));
  }, [rows]);

  const initialDate = useMemo(() => {
    if (defaultDate && availableDates.includes(defaultDate)) return defaultDate;
    return availableDates[0] || defaultDate || "";
  }, [availableDates, defaultDate]);

  const [selectedDate, setSelectedDate] = useState(initialDate);
  const [selectedShift, setSelectedShift] = useState("all");
  const [zoomed, setZoomed] = useState(null);
  const [fraudAction, setFraudAction] = useState(null); // { type: "mark" | "cancel", row }

  const [blobMap, setBlobMap] = useState({});
  const [errMap, setErrMap] = useState({});
  const activeUrlsRef = useRef({});

  // Đồng bộ ngày chọn nếu dữ liệu kỳ làm việc thay đổi và ngày cũ không còn trong kỳ
  const effectiveDate = useMemo(() => {
    if (selectedDate && availableDates.includes(selectedDate)) return selectedDate;
    return initialDate;
  }, [selectedDate, availableDates, initialDate]);

  const dayRows = useMemo(
    () => rows.filter((r) => !effectiveDate || r.iso === effectiveDate),
    [rows, effectiveDate]
  );

  const shiftOptions = useMemo(() => {
    const set = new Set(dayRows.map((r) => r.shiftName).filter(Boolean));
    return Array.from(set);
  }, [dayRows]);

  const effectiveShift = shiftOptions.includes(selectedShift) ? selectedShift : "all";

  const scopedRows = useMemo(
    () => dayRows.filter((r) => effectiveShift === "all" || r.shiftName === effectiveShift),
    [dayRows, effectiveShift]
  );

  // Ca bị đánh dấu gian lận vẫn hiển thị trong lưới ảnh (kèm nhãn) để Quản lý xem lại / hủy đánh dấu
  const checkedInRows = useMemo(
    () => scopedRows.filter((r) => Boolean(r.checkIn || r.check_in_at || r.gian_lan)),
    [scopedRows]
  );

  const notCheckedInRows = useMemo(
    () => scopedRows.filter((r) => !r.checkIn && !r.check_in_at && !r.gian_lan),
    [scopedRows]
  );

  // Tải ảnh qua axios blob cho các dòng có photo_status === "available"
  useEffect(() => {
    let cancelled = false;
    const targets = checkedInRows.filter(
      (r) => (r.photo_status === "available" || r.has_photo) && !activeUrlsRef.current[r.phan_cong_ca_id]
    );

    targets.forEach((r) => {
      const id = r.phan_cong_ca_id;
      fetchAttendancePhotoBlobUrl(id)
        .then((url) => {
          if (cancelled) {
            URL.revokeObjectURL(url);
            return;
          }
          activeUrlsRef.current[id] = url;
          setBlobMap((prev) => ({ ...prev, [id]: url }));
        })
        .catch((err) => {
          if (cancelled) return;
          const msg = err?.response?.status === 404 ? "Ảnh đã hết hạn lưu" : "Không tải được ảnh";
          setErrMap((prev) => ({ ...prev, [id]: msg }));
        });
    });

    return () => {
      cancelled = true;
    };
  }, [checkedInRows]);

  // Giải phóng toàn bộ Object URL khi unmount component
  useEffect(() => {
    const urls = activeUrlsRef;
    return () => {
      Object.values(urls.current).forEach((u) => URL.revokeObjectURL(u));
      urls.current = {};
    };
  }, []);

  return (
    <div className="space-y-4">
      {/* Thanh chọn Ngày & Ca riêng cho chế độ Ảnh check-in */}
      <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200/80 bg-[#F4F7F9] px-4 py-3">
        <div className="flex flex-wrap items-center gap-3">
          <div className="flex items-center gap-2">
            <label htmlFor="photo-view-date" className="text-[13px] font-medium text-slate-700">
              Ngày:
            </label>
            <select
              id="photo-view-date"
              value={effectiveDate}
              onChange={(e) => setSelectedDate(e.target.value)}
              className={`${inputClass} w-44`}
            >
              {availableDates.length === 0 ? (
                <option value="">Không có ngày làm việc</option>
              ) : (
                availableDates.map((d) => (
                  <option key={d} value={d}>
                    {d.split("-").reverse().join("/")}
                  </option>
                ))
              )}
            </select>
          </div>

          <div className="flex items-center gap-2">
            <label htmlFor="photo-view-shift" className="text-[13px] font-medium text-slate-700">
              Ca:
            </label>
            <select
              id="photo-view-shift"
              value={effectiveShift}
              onChange={(e) => setSelectedShift(e.target.value)}
              className={`${inputClass} w-44`}
            >
              <option value="all">Tất cả ca ({dayRows.length})</option>
              {shiftOptions.map((name) => (
                <option key={name} value={name}>
                  {name}
                </option>
              ))}
            </select>
          </div>
        </div>

        <p className="text-[12.5px] text-slate-600">
          Đã check-in: <strong className="text-[#0F172A]">{checkedInRows.length}</strong> • Chưa check-in:{" "}
          <strong className="text-[#0F172A]">{notCheckedInRows.length}</strong>
        </p>
      </div>

      {/* Bố cục 2 phần: Lưới ảnh check-in (trái) + Danh sách Chưa check-in (phải) */}
      <div className="grid gap-5 lg:grid-cols-3 items-start">
        <div className="lg:col-span-2">
          {checkedInRows.length === 0 ? (
            <div className="rounded-2xl border border-dashed border-slate-200 bg-slate-50/50 p-10 text-center text-[14px] text-slate-500">
              Chưa có nhân viên nào check-in trong ngày/ca đã chọn.
            </div>
          ) : (
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
              {checkedInRows.map((row) => (
                <PhotoCard
                  key={row.phan_cong_ca_id}
                  row={row}
                  blobUrl={blobMap[row.phan_cong_ca_id]}
                  loadError={errMap[row.phan_cong_ca_id]}
                  onZoom={setZoomed}
                  onMarkFraud={(r) => setFraudAction({ type: "mark", row: r })}
                  onCancelFraud={(r) => setFraudAction({ type: "cancel", row: r })}
                />
              ))}
            </div>
          )}
        </div>

        <aside className="rounded-2xl border border-slate-200/90 bg-white p-4 shadow-2xs space-y-3">
          <div className="flex items-center justify-between border-b border-slate-100 pb-2.5">
            <div className="flex items-center gap-2">
              <span className="grid h-8 w-8 place-items-center rounded-xl bg-[#CBE3F0] text-[#0F172A]">
                <Users className="h-4 w-4" />
              </span>
              <h3 className="text-[15px] font-semibold text-[#0F172A]">
                Chưa check-in ({notCheckedInRows.length})
              </h3>
            </div>
          </div>

          {notCheckedInRows.length === 0 ? (
            <p className="py-6 text-center text-[13px] text-slate-500">
              Tất cả nhân viên trong ca đã check-in.
            </p>
          ) : (
            <ul className="divide-y divide-slate-100 max-h-[520px] overflow-y-auto">
              {notCheckedInRows.map((r) => (
                <li key={r.phan_cong_ca_id} className="py-2.5 flex items-center justify-between gap-2">
                  <div className="min-w-0">
                    <p className="text-[13.5px] font-medium text-[#0F172A] truncate">{r.employeeName}</p>
                    <p className="text-[12px] text-slate-500 truncate">
                      {r.employeeId} • {formatShiftName(r.shiftName)} ({r.scheduled})
                    </p>
                  </div>
                  <StatusPill hex={STATUS_HEX[r.status]}>{STATUS_VI[r.status] ?? r.status}</StatusPill>
                </li>
              ))}
            </ul>
          )}
        </aside>
      </div>

      {/* Modal phóng to ảnh check-in */}
      <Modal
        open={Boolean(zoomed)}
        title={zoomed ? `Ảnh check-in: ${zoomed.row.employeeName}` : "Ảnh check-in"}
        onClose={() => setZoomed(null)}
        maxWidth="max-w-lg"
      >
        {zoomed && (
          <div className="space-y-3 text-left">
            <div className="overflow-hidden rounded-2xl border border-slate-200 bg-slate-950">
              <img
                src={zoomed.blobUrl}
                alt={`Ảnh check-in ${zoomed.row.employeeName}`}
                className="w-full max-h-[65vh] object-contain mx-auto"
              />
            </div>
            <div className="flex flex-wrap items-center justify-between gap-2 text-[13px] text-slate-600">
              <span>
                {formatShiftName(zoomed.row.shiftName)} ({zoomed.row.date}) • Giờ vào:{" "}
                <strong className="text-[#0F172A]">{zoomed.row.checkIn || "—"}</strong>
              </span>
              {zoomed.row.khoang_cach_vao != null && (
                <span>
                  Cách cửa hàng: <strong className="text-[#0F172A]">{zoomed.row.khoang_cach_vao} m</strong>
                  {zoomed.row.do_chinh_xac_vao != null ? ` (sai số ±${Math.round(zoomed.row.do_chinh_xac_vao)} m)` : ""}
                </span>
              )}
            </div>
            {zoomed.row.canh_bao?.length > 0 && (
              <div className="flex items-center gap-1.5 text-[12.5px] text-amber-800">
                <AlertTriangle className="h-4 w-4 shrink-0" />
                <WarningBadges warnings={zoomed.row.canh_bao} />
              </div>
            )}
            <div className="flex justify-end">
              {zoomed.row.gian_lan ? (
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  icon={Undo2}
                  onClick={() => {
                    setFraudAction({ type: "cancel", row: zoomed.row });
                    setZoomed(null);
                  }}
                >
                  Hủy đánh dấu gian lận
                </Button>
              ) : (
                <Button
                  type="button"
                  variant="danger"
                  size="sm"
                  icon={ShieldAlert}
                  onClick={() => {
                    setFraudAction({ type: "mark", row: zoomed.row });
                    setZoomed(null);
                  }}
                >
                  Đánh dấu gian lận (tính vắng)
                </Button>
              )}
            </div>
          </div>
        )}
      </Modal>

      <FraudDialog
        key={fraudAction ? `${fraudAction.type}-${fraudAction.row.phan_cong_ca_id}` : "none"}
        action={fraudAction}
        onClose={() => setFraudAction(null)}
        onDone={(msg) => {
          setFraudAction(null);
          onChanged?.(msg);
        }}
      />
    </div>
  );
}
