import { useEffect, useMemo, useState } from "react";
import { useAuth } from "../../../../context/AuthContext";
import { getReportOptions, getReportData, getReportOverview, downloadReportExcel } from "../../../../services/reportService";
import { REPORT_TYPES, PREVIEW_LIMIT, fmtCell } from "../reportData";

export function useReportData() {
  const { user } = useAuth();

  const [type, setType] = useState("hours");
  const [period, setPeriod] = useState("week");
  const [fromDate, setFromDate] = useState("");
  const [toDate, setToDate] = useState("");
  const [roleTag, setRoleTag] = useState("all");

  const [roleTags, setRoleTags] = useState([]);
  const [overview, setOverview] = useState(null);
  const [report, setReport] = useState(null);
  const [loadingOverview, setLoadingOverview] = useState(true);
  const [loadingReport, setLoadingReport] = useState(true);
  const [error, setError] = useState("");
  const [exporting, setExporting] = useState(false);
  const [exportError, setExportError] = useState("");
  const [notice, setNotice] = useState("");

  const meta = useMemo(() => REPORT_TYPES.find((t) => t.value === type), [type]);

  const canClear = period !== "week" || fromDate !== "" || toDate !== "" || roleTag !== "all";

  const resetFilters = () => {
    setPeriod("week");
    setFromDate("");
    setToDate("");
    setRoleTag("all");
    setExportError("");
  };

  const rangeError = useMemo(() => {
    if (period !== "range") return "";
    if (!fromDate || !toDate) return "Vui lòng chọn đủ Từ ngày và Đến ngày.";
    if (fromDate > toDate) return "“Từ ngày” không được lớn hơn “Đến ngày”.";
    return "";
  }, [period, fromDate, toDate]);

  useEffect(() => {
    getReportOptions()
      .then((o) => setRoleTags(o.roleTags))
      .catch(() => setRoleTags([]));
  }, []);

  // Thẻ chỉ số + biểu đồ: đồng bộ theo kỳ (period, fromDate, toDate) và vị trí công việc (roleTag)
  useEffect(() => {
    if (rangeError) return undefined;
    let cancelled = false;
    queueMicrotask(() => {
      if (!cancelled) {
        setLoadingOverview(true);
        setError("");
      }
    });
    getReportOverview({ period, from: fromDate, to: toDate, roleTag })
      .then((d) => !cancelled && setOverview(d))
      .catch(() => !cancelled && setError("Không tải được dữ liệu báo cáo"))
      .finally(() => !cancelled && setLoadingOverview(false));
    return () => {
      cancelled = true;
    };
  }, [period, fromDate, toDate, roleTag, rangeError]);

  // Bảng xem trước: phụ thuộc kỳ, Role_Tag và loại báo cáo
  useEffect(() => {
    if (rangeError) {
      queueMicrotask(() => setLoadingReport(false));
      return undefined;
    }
    let cancelled = false;
    queueMicrotask(() => {
      if (!cancelled) {
        setLoadingReport(true);
      }
    });
    getReportData(type, { period, from: fromDate, to: toDate, employeeId: "all", roleTag })
      .then((d) => !cancelled && setReport(d))
      .catch(() => !cancelled && setError("Không tải được dữ liệu báo cáo"))
      .finally(() => !cancelled && setLoadingReport(false));
    return () => {
      cancelled = true;
    };
  }, [type, period, fromDate, toDate, roleTag, rangeError]);

  useEffect(() => {
    if (!notice) return undefined;
    const t = setTimeout(() => setNotice(""), 3000);
    return () => clearTimeout(t);
  }, [notice]);

  const handleExport = async () => {
    setExporting(true);
    setExportError("");
    try {
      const blob = await downloadReportExcel({ period, from: fromDate, to: toDate, roleTag });
      const d = new Date();
      const pad = (n) => String(n).padStart(2, "0");
      const dateStr = `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
      const fileName = `SMART_SCHEDULING_MANAGEMENT_REPORT_${period}_${dateStr}.xlsx`;

      const url = window.URL.createObjectURL(new Blob([blob]));
      const link = document.createElement("a");
      link.href = url;
      link.setAttribute("download", fileName);
      document.body.appendChild(link);
      link.click();
      link.remove();
      window.URL.revokeObjectURL(url);

      setNotice(`Đã xuất file ${fileName}`);
    } catch {
      setExportError("Không tạo được file Excel. Vui lòng thử lại.");
    } finally {
      setExporting(false);
    }
  };

  const preview = useMemo(() => {
    if (!report) return null;
    return {
      columns: report.columns.map((c) => ({
        key: c.key,
        label: c.label,
        align: c.align,
        render: (r) => fmtCell(c, r[c.key]),
      })),
      footer: report.footer
        ? Object.fromEntries(report.columns.map((c) => [c.key, fmtCell(c, report.footer[c.key])]))
        : null,
      rows: report.rows.slice(0, PREVIEW_LIMIT),
    };
  }, [report]);

  const showOverview = !!overview && !overview.empty && !error;
  const exportDisabled = !report || report.rows.length === 0 || exporting || !!rangeError;

  return {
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
  };
}
