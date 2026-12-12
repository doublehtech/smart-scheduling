import { Link } from "react-router-dom";
import { CheckCircle2 } from "lucide-react";
import { Loading } from "../../../components/FormKit";
import { ErrorMessage } from "../../../components/FormKit";
import { Table } from "../../../components/TableKit";
import { PageCard, ExportButton, Toolbar, Alert, inputClass } from "../../../components/PageKit";
import { PERIOD_OPTIONS } from "../../../components/PageKit";
import { REPORT_TYPES, PREVIEW_LIMIT } from "./reportData";
import ReportStatsOverview from "./components/ReportStatsOverview";
import ReportChartsGrid from "./components/ReportChartsGrid";
import { useReportData } from "./hooks/useReportData";

export default function ReportPage() {
  const {
    type,
    setType,
    period,
    setPeriod,
    fromDate,
    setFromDate,
    toDate,
    setToDate,
    roleTag,
    setRoleTag,
    roleTags,
    overview,
    report,
    loadingOverview,
    loadingReport,
    error,
    exporting,
    exportError,
    notice,
    meta,
    canClear,
    resetFilters,
    rangeError,
    handleExport,
    preview,
    showOverview,
    exportDisabled,
  } = useReportData();

  return (
    <PageCard
      icon="barChart"
      breadcrumb={["Báo cáo & Phân tích", "Báo cáo"]}
      title="Báo cáo"
      subtitle="Xem nhanh số liệu tháng hiện tại và xuất báo cáo ra file Excel: lịch làm việc, giờ làm, chấm công, bảng lương, Dashboard."
      stats={showOverview ? <ReportStatsOverview overview={overview} /> : null}
    >
      {/* Thông báo */}
      {notice && (
        <div role="status" className="fixed bottom-6 right-6 z-50 flex items-center gap-2 rounded-lg bg-slate-900 px-4 py-3 text-[14px] font-medium text-white shadow-lg">
          <CheckCircle2 size={16} className="text-emerald-400" />
          <span>{notice}</span>
        </div>
      )}

      {/* Biểu đồ tổng quan (cùng kỳ với thẻ chỉ số) */}
      {showOverview && (
        <div className="pt-4">
          <ReportChartsGrid overview={overview} />
        </div>
      )}

      {/* 3. THANH CÔNG CỤ (Toolbar chuẩn) */}
      <Toolbar
        filters={
          <>
            <select aria-label="Loại báo cáo" value={type} onChange={(e) => setType(e.target.value)} className={`${inputClass} w-60`}>
              {REPORT_TYPES.map((t) => (
                <option key={t.value} value={t.value}>
                  {t.label}
                </option>
              ))}
            </select>

            <select aria-label="Khoảng ngày" value={period} onChange={(e) => setPeriod(e.target.value)} className={`${inputClass} w-36`}>
              {PERIOD_OPTIONS.map((o) => (
                <option key={o.value} value={o.value}>
                  {o.label}
                </option>
              ))}
            </select>

            <select aria-label="Vị trí công việc" value={roleTag} onChange={(e) => setRoleTag(e.target.value)} className={`${inputClass} w-44`}>
              <option value="all">Tất cả vị trí công việc</option>
              {roleTags.map((tag) => (
                <option key={tag} value={tag}>
                  {tag}
                </option>
              ))}
            </select>
          </>
        }
        onClear={resetFilters}
        canClear={canClear}
        actions={<ExportButton onClick={handleExport} disabled={exportDisabled} loading={exporting} />}
      />

      {/* Khoảng ngày tùy chọn */}
      {period === "range" && (
        <div className="mb-3 flex flex-wrap items-center gap-3 text-[14px] text-slate-700">
          <label className="flex items-center gap-2">
            <span className="font-medium">Từ ngày</span>
            <input type="date" value={fromDate} max={toDate || undefined} onChange={(e) => setFromDate(e.target.value)} className={`${inputClass} w-44`} />
          </label>
          <label className="flex items-center gap-2">
            <span className="font-medium">Đến ngày</span>
            <input type="date" value={toDate} min={fromDate || undefined} onChange={(e) => setToDate(e.target.value)} className={`${inputClass} w-44`} />
          </label>
        </div>
      )}

      {(rangeError || exportError) && <Alert tone="error">{rangeError || exportError}</Alert>}

      {/* 4. BẢNG XEM TRƯỚC của loại báo cáo đang chọn */}
      {error && <ErrorMessage message={error} />}
      {(loadingOverview || loadingReport) && !error && <Loading />}
      {!loadingOverview && !loadingReport && !error && rangeError && (
        <p className="py-10 text-center text-[15px] text-slate-500">{rangeError}</p>
      )}

      {!loadingOverview && !loadingReport && !error && !rangeError && report && (
        <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
          <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-4 py-3">
            <p className="text-[14px] text-slate-600">
              Xem trước tối đa {PREVIEW_LIMIT} dòng • Tổng cộng <b className="font-semibold text-slate-900">{meta?.totalRows ?? report?.rows?.length ?? 0}</b> dòng trong kỳ
            </p>
            {report.sourcePage && (
              <Link to={report.sourcePage} className="text-[14px] font-medium text-slate-700 hover:text-slate-900">
                Đến trang {REPORT_TYPES.find((t) => t.value === type)?.label.toLowerCase()} →
              </Link>
            )}
          </div>
          <Table
            variant="clean"
            minWidth={800}
            columns={preview?.columns ?? report.columns ?? []}
            rows={preview?.rows ?? []}
            footer={preview?.footer}
          />
        </div>
      )}
    </PageCard>
  );
}
