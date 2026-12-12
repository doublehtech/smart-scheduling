import React, { useState, useEffect, useMemo } from "react";
import { Clock, Wallet, AlarmClock, UserX, Users } from "lucide-react";
import {
  getDashboardOptions,
  getDashboardStats,
  getDashboardWeeklySchedule,
  getDashboardUnderstaffedShifts,
  subscribeDashboard,
} from "../../../../services/dashboardService";
import { STATUS_HEX } from "../../attendance/attendanceHelpers";
import { fmtNum, fmtMoney } from "../dashboardData";
import { mondayOf, addDays, toISO, getNow } from "../../../../lib/dateUtils";

/**
 * Hook quản lý trạng thái, dữ liệu và bộ lọc của Dashboard quản lý (US28)
 * Kết nối Single Source of Truth từ MySQL Backend
 */
export function useDashboardData() {
  const [period, setPeriodState] = useState("month");
  const [fromDate, setFromDate] = useState("");
  const [toDate, setToDate] = useState("");
  const [shiftName, setShiftName] = useState("all");
  const [roleTag, setRoleTag] = useState("all");

  const [shifts, setShifts] = useState(["Ca sáng", "Ca chiều", "Ca tối"]);
  const [roleTags, setRoleTags] = useState([]);

  // Dữ liệu tổng quan
  const [data, setData] = useState(null);
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(true);
  const [refreshKey, setRefreshKey] = useState(0);

  // Phân trang lịch nhân viên tuần này
  const [schedulePage, setSchedulePage] = useState(1);
  const [schedulePerPage, setSchedulePerPage] = useState(7);
  const [scheduleData, setScheduleData] = useState(null);
  const [loadingSchedule, setLoadingSchedule] = useState(false);

  // Phân trang ca còn thiếu người
  const [understaffedPage, setUnderstaffedPage] = useState(1);
  const [understaffedData, setUnderstaffedData] = useState(null);
  const [loadingUnderstaffed, setLoadingUnderstaffed] = useState(false);

  // Chọn "Tùy chọn" lần đầu: tự điền sẵn tuần hiện tại để có dữ liệu ngay, thay vì để trống
  const setPeriod = (next) => {
    setPeriodState(next);
    if (next === "range" && !fromDate && !toDate) {
      const monday = mondayOf(getNow());
      setFromDate(toISO(monday));
      setToDate(toISO(addDays(monday, 6)));
    }
  };

  const canClear =
    period !== "month" ||
    fromDate !== "" ||
    toDate !== "" ||
    shiftName !== "all" ||
    roleTag !== "all";

  const resetFilters = () => {
    setPeriodState("month");
    setFromDate("");
    setToDate("");
    setShiftName("all");
    setRoleTag("all");
    setSchedulePage(1);
    setUnderstaffedPage(1);
  };

  const rangeError = useMemo(() => {
    if (period !== "range") return "";
    if (!fromDate || !toDate) return "Vui lòng chọn đủ Từ ngày và Đến ngày.";
    if (fromDate > toDate) return "“Từ ngày” không được lớn hơn “Đến ngày”.";
    return "";
  }, [period, fromDate, toDate]);

  // 1. Tải danh mục tùy chọn (Ca và Vị trí công việc) từ MySQL
  useEffect(() => {
    getDashboardOptions()
      .then((opts) => {
        if (opts.shifts?.length) setShifts(opts.shifts);
        if (opts.roleTags?.length) setRoleTags(opts.roleTags);
      })
      .catch(() => {
        setShifts(["Ca sáng", "Ca chiều", "Ca tối"]);
        setRoleTags([]);
      });
  }, []);

  // Lắng nghe cập nhật Single Source of Truth
  useEffect(() => {
    const unsub = subscribeDashboard(() => {
      setRefreshKey((k) => k + 1);
    });
    return unsub;
  }, []);

  // Reset trang lịch khi đổi bộ lọc
  useEffect(() => {
    setSchedulePage(1);
  }, [period, fromDate, toDate, shiftName, roleTag]);

  // 2. Tải số liệu tổng quan Dashboard (5 KPI + 4 Biểu đồ + Khối Cần xử lý)
  useEffect(() => {
    if (rangeError) {
      setData(null);
      setError("");
      setLoading(false);
      return;
    }

    let cancelled = false;
    setLoading(true);
    setError("");

    getDashboardStats({ period, from: fromDate, to: toDate, shiftName, roleTag })
      .then((d) => {
        if (!cancelled) setData(d);
      })
      .catch(() => {
        if (!cancelled) setError("Không tải được dữ liệu bảng điều khiển");
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });

    return () => {
      cancelled = true;
    };
  }, [period, fromDate, toDate, shiftName, roleTag, rangeError, refreshKey]);

  // 3. Tải Lịch làm việc tuần này (CÓ PHÂN TRANG THEO NHÂN VIÊN)
  useEffect(() => {
    let cancelled = false;
    setLoadingSchedule(true);

    getDashboardWeeklySchedule({
      page: schedulePage,
      per_page: schedulePerPage,
      shiftName,
      roleTag,
    })
      .then((res) => {
        if (!cancelled) setScheduleData(res);
      })
      .catch(() => {
        if (!cancelled) setScheduleData(null);
      })
      .finally(() => {
        if (!cancelled) setLoadingSchedule(false);
      });

    return () => {
      cancelled = true;
    };
  }, [schedulePage, schedulePerPage, shiftName, roleTag, refreshKey]);

  // 4. Tải danh sách ca còn thiếu người (14 ngày tới)
  useEffect(() => {
    let cancelled = false;
    setLoadingUnderstaffed(true);

    getDashboardUnderstaffedShifts({
      days: 14,
      page: understaffedPage,
      per_page: 10,
    })
      .then((res) => {
        if (!cancelled) setUnderstaffedData(res);
      })
      .catch(() => {
        if (!cancelled) setUnderstaffedData(null);
      })
      .finally(() => {
        if (!cancelled) setLoadingUnderstaffed(false);
      });

    return () => {
      cancelled = true;
    };
  }, [understaffedPage, refreshKey]);

  const c = data?.cards;
  const showStats = !!data && !data.empty && !rangeError && !error;
  const hoursPct =
    showStats && c?.scheduledHours > 0
      ? Math.round((c.actualHours / c.scheduledHours) * 1000) / 10
      : 0;

  const statItems = useMemo(() => {
    if (!showStats || !c) return null;
    return [
      {
        key: "hours",
        icon: React.createElement(Clock, { size: 16, strokeWidth: 1.8, className: "text-[#0F172A]" }),
        dot: "#2B9FCF",
        label: "Giờ làm thực tế",
        value: `${fmtNum(c.actualHours)}h`,
        note: `${fmtNum(hoursPct)}% theo kế hoạch`,
        footer: React.createElement(
          React.Fragment,
          null,
          React.createElement("span", null, "Theo lịch:"),
          React.createElement("span", { className: "font-semibold text-[#0F172A] tabular-nums" }, `${fmtNum(c.scheduledHours)}h`)
        ),
      },
      {
        key: "cost",
        icon: React.createElement(Wallet, { size: 16, strokeWidth: 1.8, className: "text-[#0F172A]" }),
        dot: "#0F172A",
        label: "Chi phí lương",
        value: fmtMoney(c.payrollCost),
        note: `${fmtNum(c.totalShifts)} ca đối soát`,
        footer: React.createElement(
          React.Fragment,
          null,
          React.createElement("span", null, "Tổng số ca:"),
          React.createElement("span", { className: "font-semibold text-[#0F172A] tabular-nums" }, `${fmtNum(c.totalShifts)} ca`)
        ),
      },
      {
        key: "late",
        icon: React.createElement(AlarmClock, { size: 16, strokeWidth: 1.8, className: "text-[#0F172A]" }),
        dot: STATUS_HEX.Late,
        label: "Tỷ lệ đi trễ",
        value: `${fmtNum(c.lateRate)}%`,
        note: `${c.lateCount}/${c.totalShifts} ca`,
        footer: React.createElement(
          React.Fragment,
          null,
          React.createElement("span", null, "Số ca trễ:"),
          React.createElement("span", { className: "font-semibold text-amber-700 tabular-nums" }, `${c.lateCount} ca`)
        ),
      },
      {
        key: "absent",
        icon: React.createElement(UserX, { size: 16, strokeWidth: 1.8, className: "text-[#0F172A]" }),
        dot: STATUS_HEX.Absent,
        label: "Tỷ lệ vắng",
        value: `${fmtNum(c.absentRate)}%`,
        note: `${c.absentCount}/${c.totalShifts} ca`,
        footer: React.createElement(
          React.Fragment,
          null,
          React.createElement("span", null, "Số ca vắng:"),
          React.createElement("span", { className: "font-semibold text-rose-700 tabular-nums" }, `${c.absentCount} ca`)
        ),
      },
      {
        key: "fill",
        icon: React.createElement(Users, { size: 16, strokeWidth: 1.8, className: "text-[#0F172A]" }),
        dot: STATUS_HEX["On-Time"],
        label: "Lấp đầy ca",
        value: `${fmtNum(c.fillRate)}%`,
        note: `${c.fillFilled}/${c.fillRequired} vị trí`,
        footer: React.createElement(
          React.Fragment,
          null,
          React.createElement("span", null, "Vị trí đạt:"),
          React.createElement("span", { className: "font-semibold text-emerald-700 tabular-nums" }, `${c.fillFilled}/${c.fillRequired}`)
        ),
      },
    ];
  }, [showStats, c, hoursPct]);

  // Các câu hỏi gợi ý cho Trợ lý AI theo đúng yêu cầu đề bài
  const suggestions = useMemo(() => {
    const understaffedCount = data?.todo?.understaffed ?? understaffedData?.total ?? 0;
    return [
      "Tóm tắt tình hình kỳ này",
      ...(c?.lateRate > 0 ? [`Vì sao tỷ lệ đi trễ là ${fmtNum(c.lateRate)}%?`] : ["Vì sao tỷ lệ đi trễ cao?"]),
      ...(understaffedCount > 0 ? [`Có ${understaffedCount} ca thiếu người, nên xếp ai?`] : ["Có ca nào thiếu người, nên xếp ai?"]),
      "Nhân viên nào làm thấp hơn lịch nhiều nhất?",
    ];
  }, [data, c, understaffedData]);

  return {
    period,
    setPeriod,
    fromDate,
    setFromDate,
    toDate,
    setToDate,
    shiftName,
    setShiftName,
    roleTag,
    setRoleTag,
    shifts,
    roleTags,
    data,
    error,
    loading,
    canClear,
    resetFilters,
    rangeError,
    statItems,
    suggestions,
    // Phân trang lịch tuần
    schedulePage,
    setSchedulePage,
    schedulePerPage,
    setSchedulePerPage,
    scheduleData,
    loadingSchedule,
    // Phân trang ca thiếu người
    understaffedPage,
    setUnderstaffedPage,
    understaffedData,
    loadingUnderstaffed,
    refresh: () => setRefreshKey((k) => k + 1),
  };
}
