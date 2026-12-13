import { useState, useEffect } from "react";
import { useNavigate } from "react-router-dom";
import { Cpu, Calendar } from "lucide-react";
import {
  PageCard,
  StatStrip,
  PeriodControl,
  SearchInput,
  ExportButton,
  Toolbar,
  Alert,
  NoticeBar,
  Pagination,
  SCHEDULE_TABS,
  inputClass,
} from "../../../components/PageKit";
import { Button } from "../../../components/FormKit";
import CreatedScheduleGridView from "./components/CreatedScheduleGridView";
import CreatedScheduleListView from "./components/CreatedScheduleListView";
import ScheduleExplanationView from "./components/ScheduleExplanationView";
import ShiftAssignmentModal from "./components/ShiftAssignmentModal";
import ConfirmScheduleModal from "./components/ConfirmScheduleModal";
import { confirmWeeklySchedule, notifyScheduleChange } from "./scheduleShared";
import { exportScheduleExcel } from "./exportScheduleExcel";
import { useCreatedScheduleData } from "./hooks/useCreatedScheduleData.js";
import { usePagination } from "../../../lib/hooks";
import { formatShiftName } from "../../../lib/formatters";

import { useRoleTags } from "../../../lib/useRoleTags";
const PERIOD_OPTIONS = [
  { value: "week", label: "Tuần này" },
  { value: "prev", label: "Tuần trước" },
  { value: "next", label: "Tuần sau" },
];

export default function CreatedSchedulePage() {
  const liveRoles = useRoleTags();
  const navigate = useNavigate();
  const [notice, setNotice] = useState("");
  const showToast = (msg) => setNotice(msg);

  useEffect(() => {
    if (!notice) return undefined;
    const t = setTimeout(() => setNotice(""), 4000);
    return () => clearTimeout(t);
  }, [notice]);

  const {
    days,
    weekLabel,
    schedules,
    period,
    setPeriod,
    goPrevWeek,
    goNextWeek,
    justGenerated,
    search,
    setSearch,
    roleFilter,
    setRoleFilter,
    shiftFilter,
    setShiftFilter,
    view,
    setView,
    activeModalShiftKey,
    canClear,
    resetFilters,
    handleOpenShiftModal,
    handleCloseModal,
    handleSaveModal,
    handleGoToOpenShift,
    stats,
    statItems,
    filteredAssignments,
    filteredEmployees,
    modalData,
    isLoading,
    hasSchedule,
    scheduleInfo,
    availableEmployees,
    shiftDemands,
  } = useCreatedScheduleData({ showToast });

  const [confirmOpen, setConfirmOpen] = useState(false);
  const canConfirm = hasSchedule && scheduleInfo && scheduleInfo.trangThai !== "CONFIRMED";
  const handleConfirmApply = async () => {
    try {
      const res = await confirmWeeklySchedule(scheduleInfo.weekMonday);
      showToast(res?.message || "Đã xác nhận và áp dụng lịch làm việc.");
    } catch (err) {
      showToast(err?.response?.data?.message || err?.message || "Không thể xác nhận lịch.");
    } finally {
      setConfirmOpen(false);
      notifyScheduleChange();
    }
  };

  const activeItems = view === "list" ? filteredAssignments : filteredEmployees;
  const {
    page,
    setPage,
    pageSize,
    setPageSize,
    pageCount,
    pagedItems,
    resetPage,
  } = usePagination(activeItems, 7);

  // Về trang 1 khi đổi bộ lọc hoặc đổi kiểu xem
  useEffect(() => {
    resetPage();
  }, [period, roleFilter, shiftFilter, search, view]); // eslint-disable-line react-hooks/exhaustive-deps

  const handleExport = () => {
    try {
      exportScheduleExcel({ filteredAssignments, search, roleFilter });
      showToast("Xuất Excel lịch làm việc thành công!");
    } catch {
      showToast("Có lỗi khi tạo tệp Excel. Vui lòng thử lại.");
    }
  };

  return (
    <>
      <PageCard
        icon="calendar"
        breadcrumb={["Lịch làm việc", "Lịch đã tạo"]}
        title="Lịch đã tạo"
        subtitle="Xem và quản lý chi tiết toàn bộ lịch phân công ca làm việc theo tuần đã được hệ thống tạo hoặc chỉnh sửa trong hệ thống."
        tabs={SCHEDULE_TABS}
        actions={
          <div className="flex flex-wrap items-center gap-2.5">
            <PeriodControl
              label="Khoảng ngày"
              options={period === "custom" ? [...PERIOD_OPTIONS, { value: "custom", label: "Tuần đã chọn" }] : PERIOD_OPTIONS}
              value={period}
              onChange={setPeriod}
              onPrev={goPrevWeek}
              onNext={goNextWeek}
              prevTitle="Tuần trước"
              nextTitle="Tuần sau"
            >
              <span className="whitespace-nowrap tabular-nums">{weekLabel}</span>
            </PeriodControl>
            {canConfirm && (
              <Button variant="outline" onClick={() => setConfirmOpen(true)}>
                <span>Xác nhận & Áp dụng</span>
              </Button>
            )}
            <Button onClick={() => navigate("/manager/schedule")}>
              <Cpu size={16} />
              <span>Xếp lịch tự động</span>
            </Button>
          </div>
        }
        stats={<StatStrip items={statItems} />}
        notices={
          <>
            {hasSchedule && canConfirm && (
              <NoticeBar
                label={justGenerated ? "Lịch vừa tạo" : "Bản nháp"}
                message={
                  justGenerated
                    ? "Đây là lịch nháp vừa được OR-Tools tạo, nhân viên chưa thấy lịch này. Xem phân bổ ở Bảng lịch tuần, xem ca thiếu người và lý do chọn / không chọn ở tab Giải thích; chỉnh sửa xong mới bấm “Xác nhận & Áp dụng”."
                    : "Lịch tuần này đang là bản nháp, chưa công bố cho nhân viên. Có thể xem phân bổ, giải thích và chỉnh sửa trước khi xác nhận."
                }
                action={
                  view !== "explain" && (
                    <button
                      type="button"
                      onClick={() => setView("explain")}
                      className="font-semibold text-[#0F172A] underline underline-offset-2 hover:text-slate-600 cursor-pointer"
                    >
                      Mở tab Giải thích
                    </button>
                  )
                }
              />
            )}
            {hasSchedule && stats.deficientShiftsCount > 0 && (
              <NoticeBar
                label="Cảnh báo"
                message={`Có ${stats.deficientShiftsCount} ca chưa đủ định biên nhân sự theo quy định. Mở chi tiết ca để phân công thêm hoặc tạo ca mở.`}
                badgeTone="danger"
                action={
                  <button
                    type="button"
                    onClick={() => setView("explain")}
                    className="font-semibold text-[#0F172A] underline underline-offset-2 hover:text-slate-600 cursor-pointer"
                  >
                    Xem vì sao thiếu người
                  </button>
                }
              />
            )}
          </>
        }
      >
        {notice && <Alert tone="success" className="mb-4">{notice}</Alert>}

        {/* THANH CÔNG CỤ (Toolbar chuẩn) */}
        <Toolbar
          search={<SearchInput value={search} onChange={setSearch} placeholder="Tìm theo tên hoặc mã NV..." />}
          filters={
            <>
              <select
                aria-label="Vai trò"
                value={roleFilter}
                onChange={(e) => setRoleFilter(e.target.value)}
                className={`${inputClass} w-44`}
              >
                <option value="all">Tất cả vai trò</option>
                {liveRoles.map((r) => <option key={r} value={r}>{r}</option>)}
              </select>

              <select
                aria-label="Ca làm việc"
                value={shiftFilter}
                onChange={(e) => setShiftFilter(e.target.value)}
                className={`${inputClass} w-44`}
              >
                <option value="all">Tất cả các ca</option>
                {shiftDemands.map((sd) => (
                  <option key={sd.id} value={sd.id}>
                    {formatShiftName(sd.shortName || sd.name)} ({sd.time})
                  </option>
                ))}
              </select>
            </>
          }
          onClear={resetFilters}
          canClear={canClear}
          viewToggle={
            <div className="inline-flex h-10 items-center rounded-xl border border-slate-200 bg-slate-50 p-0.5 text-[13.5px]">
              {[["grid", "Bảng lịch tuần"], ["list", "Danh sách"], ["explain", "Giải thích"]].map(([v, label]) => (
                <button
                  key={v}
                  type="button"
                  aria-pressed={view === v}
                  onClick={() => setView(v)}
                  className={`h-full flex items-center rounded-lg px-3 font-medium transition-colors cursor-pointer ${
                    view === v ? "bg-white text-[#0F172A] shadow-xs font-semibold" : "text-slate-600 hover:text-[#0F172A]"
                  }`}
                >
                  {label}
                </button>
              ))}
            </div>
          }
          actions={<ExportButton onClick={handleExport} disabled={filteredAssignments.length === 0} />}
          legend={
            <div className="flex flex-wrap items-center gap-2 text-[13px] text-slate-500 font-normal">
              <span className="font-semibold text-slate-800">{weekLabel}</span>
              {scheduleInfo ? (
                <>
                  <span>•</span>
                  <span
                    className={`inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold ${
                      scheduleInfo.trangThai === "CONFIRMED" || scheduleInfo.trangThai === "APPROVED"
                        ? "bg-emerald-50 text-emerald-700 border border-emerald-200"
                        : "bg-amber-50 text-amber-700 border border-amber-200"
                    }`}
                  >
                    {scheduleInfo.trangThai === "CONFIRMED" || scheduleInfo.trangThai === "APPROVED"
                      ? "Chính thức (CONFIRMED)"
                      : "Bản nháp (DRAFT)"}
                  </span>
                  <span className="text-xs text-slate-400">
                    Phiên bản v{scheduleInfo.phienBan} • {scheduleInfo.totalAssignments} lượt phân công
                  </span>
                </>
              ) : (
                <span className="text-xs text-slate-400">• Chưa có lịch được lưu</span>
              )}
              <span className="ml-auto hidden lg:inline text-xs text-slate-400">
                {view === "grid" ? "Bấm vào ô để điều chỉnh phân công ca" : view === "explain" ? "Bấm vào từng suất để xem vì sao chọn / không chọn" : "Bấm vào dòng để xem chi tiết ca"}
              </span>
            </div>
          }
        />

        {/* NỘI DUNG CHÍNH (Xử lý các trạng thái Loading, Empty, Success) */}
        <div>
          {isLoading ? (
            <div className="flex flex-col items-center justify-center py-20 bg-white rounded-xl border border-slate-100">
              <div className="h-8 w-8 animate-spin rounded-full border-2 border-slate-300 border-t-[#0F172A]" />
              <p className="mt-3 text-sm text-slate-500 font-medium">Đang tải lịch làm việc...</p>
            </div>
          ) : !hasSchedule ? (
            <div className="flex flex-col items-center justify-center py-16 px-4 text-center bg-white rounded-xl border border-dashed border-slate-200">
              <div className="flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-50 text-slate-400 mb-3 border border-slate-100">
                <Calendar size={28} />
              </div>
              <h3 className="text-base font-bold text-slate-900">Chưa có lịch làm việc cho tuần này</h3>
              <p className="mt-1 text-xs text-slate-500 max-w-md">
                Chưa có dữ liệu phân công ca cho {weekLabel}. Bạn có thể tiến hành xếp lịch tự động bằng thuật toán Google OR-Tools.
              </p>
              <div className="mt-5">
                <Button onClick={() => navigate("/manager/schedule")}>
                  <Cpu size={16} />
                  <span>Xếp lịch tự động bằng OR-Tools</span>
                </Button>
              </div>
            </div>
          ) : view === "explain" ? (
            <ScheduleExplanationView
              key={scheduleInfo?.weekMonday || "none"}
              weekMonday={scheduleInfo?.weekMonday}
              search={search}
              refreshKey={scheduleInfo?.totalAssignments}
              onGoToCurrentWeek={() => setPeriod("week")}
            />
          ) : view === "list" ? (
            <CreatedScheduleListView
              filteredAssignments={filteredAssignments}
              pageListRows={pagedItems}
              onOpenShiftModal={handleOpenShiftModal}
            />
          ) : (
            <CreatedScheduleGridView
              days={days}
              pageGridEmployees={pagedItems}
              schedules={schedules}
              shiftFilter={shiftFilter}
              onOpenShiftModal={handleOpenShiftModal}
            />
          )}
        </div>

        {/* PHÂN TRANG */}
        {!isLoading && hasSchedule && view !== "explain" && activeItems.length > 0 && (
          <Pagination
            page={page}
            pageSize={pageSize}
            pageCount={pageCount}
            total={activeItems.length}
            unit={view === "list" ? "lượt phân công" : "nhân viên"}
            onPage={setPage}
            onPageSize={setPageSize}
            sizes={[7, 10, 20]}
          />
        )}

        <ConfirmScheduleModal
          open={confirmOpen}
          assignedEmployeesCount={stats?.uniqueEmployees?.size ?? 0}
          weekLabel={weekLabel}
          onClose={() => setConfirmOpen(false)}
          onConfirm={handleConfirmApply}
        />

        {/* MODAL CHI TIẾT CA & ĐIỀU CHỈNH PHÂN CÔNG */}
        <ShiftAssignmentModal
          key={activeModalShiftKey || "none"}
          modalData={modalData}
          employeeRoster={availableEmployees}
          isConfirmed={scheduleInfo?.trangThai === "CONFIRMED"}
          onClose={handleCloseModal}
          onSave={handleSaveModal}
          onGoToOpenShift={handleGoToOpenShift}
        />
      </PageCard>
    </>
  );
}
