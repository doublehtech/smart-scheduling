import { useState } from "react";
import { Calendar, Clock, LocateFixed, MapPin, RotateCcw, Save } from "lucide-react";
import { Button } from "../../../../components/FormKit";
import { Field, inputClass } from "../../../../components/PageKit";
import { initialGeneralSettings } from "../shiftConfigData";
import HolidaysConfigCard from "./HolidaysConfigCard";

const DEADLINE_DAYS = [
  { value: "thursday", label: "Thứ Năm (trước tuần làm việc)" },
  { value: "friday", label: "Thứ Sáu (trước tuần làm việc)" },
  { value: "saturday", label: "Thứ Bảy (trước tuần làm việc)" },
  { value: "sunday", label: "Chủ Nhật (trước tuần làm việc)" },
];

export default function GeneralSettingsTab({ saved, onSave }) {
  const [settings, setSettings] = useState(saved || initialGeneralSettings);
  const [dirty, setDirty] = useState(false);

  const update = (key, val) => {
    setSettings((prev) => ({ ...prev, [key]: val }));
    setDirty(true);
  };

  // Đặt lại mặc định KHÔNG xóa vị trí cửa hàng (tránh làm mất cấu hình chấm công)
  const handleReset = () => {
    setSettings((prev) => ({
      ...initialGeneralSettings,
      storeLat: prev.storeLat ?? "",
      storeLng: prev.storeLng ?? "",
      storeAddress: prev.storeAddress ?? "",
      allowedRadiusMeters: prev.allowedRadiusMeters ?? 50,
    }));
    setDirty(true);
  };

  const [geoState, setGeoState] = useState({ loading: false, error: "" });

  const useMyLocation = () => {
    if (!navigator.geolocation) {
      setGeoState({ loading: false, error: "Trình duyệt không hỗ trợ định vị." });
      return;
    }
    setGeoState({ loading: true, error: "" });
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        update("storeLat", Number(pos.coords.latitude.toFixed(6)));
        update("storeLng", Number(pos.coords.longitude.toFixed(6)));
        setGeoState({ loading: false, error: "" });
      },
      () => setGeoState({ loading: false, error: "Không lấy được vị trí. Hãy cấp quyền vị trí cho trình duyệt hoặc nhập tay." }),
      { enableHighAccuracy: true, timeout: 10000 },
    );
  };

  const toNum = (v) => (v === "" || v === null || v === undefined || Number.isNaN(Number(v)) ? "" : Number(v));
  const latNum = toNum(settings.storeLat);
  const lngNum = toNum(settings.storeLng);
  const latErr = latNum !== "" && (latNum < -90 || latNum > 90) ? "Vĩ độ từ -90 đến 90" : "";
  const lngErr = lngNum !== "" && (lngNum < -180 || lngNum > 180) ? "Kinh độ từ -180 đến 180" : "";
  const pairErr = (latNum === "") !== (lngNum === "") ? "Cần nhập đủ cả vĩ độ và kinh độ" : "";
  const radius = Number(settings.allowedRadiusMeters);
  const radiusErr = !(radius >= 10 && radius <= 1000) ? "Bán kính từ 10 đến 1000 mét" : "";
  const locationInvalid = Boolean(latErr || lngErr || pairErr || radiusErr);

  const handleSave = () => {
    if (locationInvalid) return;
    onSave({
      ...settings,
      storeLat: toNum(settings.storeLat),
      storeLng: toNum(settings.storeLng),
      storeAddress: String(settings.storeAddress || "").trim(),
      allowedRadiusMeters: radius,
    });
    setDirty(false);
  };

  return (
    <div className="space-y-6 pt-1">
      {/* 1. Hạn chót đăng ký lịch rảnh */}
      <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div className="mb-4 flex items-center gap-2.5 border-b border-slate-100 pb-3">
          <div className="flex h-9 w-9 items-center justify-center rounded-xl bg-[#CBE3F0] text-[#0F172A]">
            <Calendar size={18} />
          </div>
          <div>
            <h3 className="text-[15px] font-semibold text-slate-900">Hạn chót đăng ký lịch rảnh & nguyện vọng</h3>
            <p className="text-[13px] text-slate-500">
              Thời hạn tối đa để nhân viên nộp đăng ký thời gian rảnh trước khi quản lý chốt lịch tuần mới.
            </p>
          </div>
        </div>

        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Ngày trong tuần">
            <select
              value={settings.availabilityDeadlineDay || "friday"}
              onChange={(e) => update("availabilityDeadlineDay", e.target.value)}
              className={inputClass}
            >
              {DEADLINE_DAYS.map((d) => (
                <option key={d.value} value={d.value}>
                  {d.label}
                </option>
              ))}
            </select>
          </Field>

          <Field label="Giờ chót nộp">
            <input
              type="time"
              value={settings.availabilityDeadlineTime || "23:59"}
              onChange={(e) => update("availabilityDeadlineTime", e.target.value)}
              className={inputClass}
            />
          </Field>
        </div>
      </div>

      {/* 2. Ân hạn chấm công */}
      <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div className="mb-4 flex items-center gap-2.5 border-b border-slate-100 pb-3">
          <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600">
            <Clock size={18} />
          </div>
          <div>
            <h3 className="text-[15px] font-semibold text-slate-900">Thời gian ân hạn chấm công</h3>
            <p className="text-[13px] text-slate-500">
              Số phút cho phép nhân viên check-in trễ hoặc check-out sớm mà không bị tính vi phạm.
            </p>
          </div>
        </div>

        <div className="max-w-xs">
          <Field label="Số phút ân hạn (0 – 30 phút)">
            <div className="flex items-center gap-2">
              <input
                type="number"
                min="0"
                max="30"
                value={settings.gracePeriodMin ?? 5}
                onChange={(e) => update("gracePeriodMin", Math.max(0, Math.min(30, Number(e.target.value) || 0)))}
                className={inputClass}
              />
              <span className="shrink-0 text-[14px] font-medium text-slate-600">phút</span>
            </div>
          </Field>
        </div>
        <p className="mt-2 text-[13px] text-slate-500">
          Mặc định hệ thống là 5 phút. Ví dụ ca 06:00, nhân viên check-in lúc 06:05 vẫn được coi là đúng giờ (On-Time).
        </p>
      </div>

      {/* 2b. Vị trí cửa hàng cho chấm công */}
      <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div className="mb-4 flex items-center gap-2.5 border-b border-slate-100 pb-3">
          <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-sky-50 text-sky-600">
            <MapPin size={18} />
          </div>
          <div>
            <h3 className="text-[15px] font-semibold text-slate-900">Vị trí chấm công của cửa hàng</h3>
            <p className="text-[13px] text-slate-500">
              Nhân viên chỉ chấm công được khi đang ở trong bán kính quanh vị trí này. Hệ thống chỉ kiểm tra tại thời điểm bấm chấm công.
            </p>
          </div>
        </div>

        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Vĩ độ (latitude)" error={latErr || pairErr}>
            <input
              type="number"
              step="any"
              inputMode="decimal"
              placeholder="Ví dụ 16.05079"
              value={settings.storeLat ?? ""}
              onChange={(e) => update("storeLat", e.target.value)}
              className={inputClass}
            />
          </Field>
          <Field label="Kinh độ (longitude)" error={lngErr}>
            <input
              type="number"
              step="any"
              inputMode="decimal"
              placeholder="Ví dụ 108.18267"
              value={settings.storeLng ?? ""}
              onChange={(e) => update("storeLng", e.target.value)}
              className={inputClass}
            />
          </Field>
          <Field label="Địa chỉ cửa hàng (hiển thị)">
            <input
              type="text"
              maxLength={200}
              placeholder="Số nhà, đường, quận, thành phố"
              value={settings.storeAddress ?? ""}
              onChange={(e) => update("storeAddress", e.target.value)}
              className={inputClass}
            />
          </Field>
          <Field label="Bán kính cho phép (10 – 1000 m)" error={radiusErr}>
            <div className="flex items-center gap-2">
              <input
                type="number"
                min="10"
                max="1000"
                value={settings.allowedRadiusMeters ?? 50}
                onChange={(e) => update("allowedRadiusMeters", e.target.value)}
                className={inputClass}
              />
              <span className="shrink-0 text-[14px] font-medium text-slate-600">mét</span>
            </div>
          </Field>
        </div>

        <div className="mt-3 flex flex-wrap items-center gap-3">
          <Button type="button" variant="outline" icon={<LocateFixed size={16} />} onClick={useMyLocation} disabled={geoState.loading}>
            {geoState.loading ? "Đang lấy vị trí..." : "Dùng vị trí hiện tại của tôi"}
          </Button>
          {latNum !== "" && lngNum !== "" && !latErr && !lngErr && (
            <a
              href={`https://www.google.com/maps?q=${latNum},${lngNum}`}
              target="_blank"
              rel="noreferrer"
              className="text-[13px] font-medium text-sky-700 hover:underline"
            >
              Xem trên Google Maps
            </a>
          )}
          {geoState.error && <span className="text-[13px] text-rose-600">{geoState.error}</span>}
        </div>
        {latNum === "" && lngNum === "" && (
          <p className="mt-2 text-[13px] text-amber-600">Chưa cấu hình vị trí: nhân viên sẽ không chấm công được cho tới khi bạn nhập tọa độ.</p>
        )}
        <p className="mt-2 text-[13px] text-slate-500">
          Mẹo: dùng điện thoại tại cửa hàng rồi bấm "Dùng vị trí hiện tại" cho chính xác. Máy tính thường định vị lệch hàng trăm mét.
        </p>
      </div>

      {/* 3. Danh sách ngày lễ & Hệ số lương */}
      <HolidaysConfigCard
        holidays={settings.holidays || []}
        onChangeHolidays={(hols) => update("holidays", hols)}
      />

      {/* Thanh hành động lưu */}
      <div className="flex items-center justify-between border-t border-slate-200 pt-4">
        <Button type="button" variant="outline" size="lg" icon={<RotateCcw size={16} />} onClick={handleReset}>
          Đặt lại mặc định
        </Button>
        <Button
          type="button"
          size="lg"
          icon={<Save size={16} />}
          disabled={!dirty || locationInvalid}
          onClick={handleSave}
        >
          Lưu cấu hình chung
        </Button>
      </div>
    </div>
  );
}
