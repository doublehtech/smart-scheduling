import { useState, useMemo, useEffect } from "react";
import { useNavigate } from "react-router-dom";
import { getEmployees } from "../../../../services/employeeService";
import {
  initialConstraints,
  initialShiftDemands,
  saveSchedules,
  confirmSchedule,
  getShiftInfo,
  getWeekDays,
  getCurrentWeekLabel,
  getScheduleInputConfig,
  saveScheduleDemand,
  generateScheduleORTools,
  getWeeklySchedule,
  addScheduleAssignment,
  removeScheduleAssignment,
  confirmWeeklySchedule,
} from "../scheduleShared";
import { mondayOf, addDays, toISO, getNow } from "../../../../lib/dateUtils";

/**
 * Hook quản lý cấu hình đầu vào, nhu cầu nhân sự (US10), xếp lịch tự động (US11) và phân công lịch (US12)
 */
export function useScheduleManagement() {
  const navigate = useNavigate();

  // 1. Quản lý tuần làm việc
  const initialMonday = useMemo(() => toISO(mondayOf(getNow())), []);
  const [currentWeekMonday, setCurrentWeekMonday] = useState(initialMonday);

  const days = useMemo(() => {
    const [y, m, d] = currentWeekMonday.split("-").map(Number);
    const mon = new Date(y, m - 1, d);
    return getWeekDays(mon);
  }, [currentWeekMonday]);

  const weekLabel = useMemo(() => {
    const [y, m, d] = currentWeekMonday.split("-").map(Number);
    const mon = new Date(y, m - 1, d);
    return getCurrentWeekLabel(mon);
  }, [currentWeekMonday]);

  const handlePrevWeek = () => {
    const [y, m, d] = currentWeekMonday.split("-").map(Number);
    const prevMon = addDays(new Date(y, m - 1, d), -7);
    setCurrentWeekMonday(toISO(prevMon));
  };

  const handleNextWeek = () => {
    const [y, m, d] = currentWeekMonday.split("-").map(Number);
    const nextMon = addDays(new Date(y, m - 1, d), 7);
    setCurrentWeekMonday(toISO(nextMon));
  };

  // 2. Ràng buộc từ Backend MySQL
  const [constraints, setConstraints] = useState(initialConstraints);

  // Danh sách ca mẫu ACTIVE từ Database
  const [activeShifts, setActiveShifts] = useState([]);

  // Hàm đối chiếu danh sách nhu cầu với danh sách ca mẫu ACTIVE:
  // - Ca đã có trong cấu hình: giữ nguyên số lượng từng vai trò
  // - Ca chưa có: bổ sung với số lượng = 0
  // - Ca ngừng hoạt động: loại bỏ
  // Danh mục vai trò (động) dùng cho bảng nhu cầu: [{ id, name }]
  const [roleList, setRoleList] = useState([]);

  const LEGACY_FIELD = (name) => {
    const n = String(name || "").toLowerCase();
    if (n.includes("phục vụ")) return "phucVu";
    if (n.includes("pha chế")) return "phaChe";
    if (n.includes("thu ngân")) return "thuNgan";
    return null;
  };

  // Số lượng theo từng vai trò của một ca: ưu tiên roles[id], sau đó trường cũ, vai trò mới = 0
  const roleCountsOf = (item, roles) => {
    const saved = item?.roles && typeof item.roles === "object" ? item.roles : {};
    const out = {};
    roles.forEach((r) => {
      const v = saved[r.id];
      if (v !== undefined && v !== null && !Number.isNaN(Number(v))) {
        out[r.id] = Math.max(0, Number(v));
      } else {
        const f = LEGACY_FIELD(r.name);
        out[r.id] = f ? Math.max(0, Number(item?.[f] ?? 0)) : 0;
      }
    });
    return out;
  };

  // Đồng bộ trường cũ (phucVu/phaChe/thuNgan) + tổng từ roles
  const withTotals = (item, roles) => {
    const counts = roleCountsOf(item, roles);
    const legacy = { phucVu: 0, phaChe: 0, thuNgan: 0 };
    roles.forEach((r) => {
      const f = LEGACY_FIELD(r.name);
      if (f) legacy[f] = counts[r.id];
    });
    return { ...item, ...legacy, roles: counts, total: Object.values(counts).reduce((a, b) => a + b, 0) };
  };

  // Hàm đối chiếu danh sách nhu cầu với danh sách ca mẫu ACTIVE và danh mục vai trò:
  // - Ca đã có trong cấu hình: giữ nguyên số lượng từng vai trò (vai trò mới = 0)
  // - Ca chưa có: bổ sung với số lượng = 0
  // - Ca ngừng hoạt động: loại bỏ
  const reconcileDemands = (demandsList, shiftsList, rolesArg) => {
    const roles = rolesArg && rolesArg.length > 0 ? rolesArg : roleList;
    if (!Array.isArray(shiftsList) || shiftsList.length === 0) {
      return Array.isArray(demandsList) ? demandsList.map((d) => withTotals(d, roles)) : [];
    }

    const demandsMap = new Map();
    (demandsList || []).forEach((d) => {
      if (d.shiftId !== undefined && d.shiftId !== null) demandsMap.set(`id_${d.shiftId}`, d);
      if (d.id) demandsMap.set(`code_${d.id}`, d);
    });

    return shiftsList.map((s) => {
      const shiftId = s.id;
      const code = s.code || `shift_${shiftId}`;
      const existing = demandsMap.get(`id_${shiftId}`) || demandsMap.get(`code_${code}`);

      const timeRange = s.startTime && s.endTime ? `${s.startTime.slice(0, 5)} - ${s.endTime.slice(0, 5)}` : "";
      const defaultName = s.name ? (timeRange ? `${s.name} (${timeRange})` : s.name) : `Ca ${shiftId}`;

      // Tên, nhãn, giờ, màu luôn lấy theo ca mẫu hiện tại (backend). Cấu hình đã lưu trước đây có thể mang
      // nhãn sai (vd ca đêm từng bị lưu nhãn "Sáng"), chỉ giữ lại số lượng nhân sự từ cấu hình đã lưu.
      const base = existing
        ? {
            ...existing,
            id: code,
            shiftId,
            name: defaultName || existing.name,
            shortName: s.shortName || s.name || existing.shortName,
            time: timeRange || existing.time,
            color: s.color || existing.color || "blue",
          }
        : {
            id: code,
            shiftId,
            name: defaultName,
            shortName: s.shortName || s.name || `Ca ${shiftId}`,
            time: timeRange,
            color: s.color || "blue",
          };
      return withTotals(base, roles);
    });
  };

  // 3. Quản lý nhu cầu nhân sự (Chế độ A - Dùng chung vs Chế độ B - Cuối tuần riêng)
  const [selectedDayId, setSelectedDayId] = useState("T2");
  const [useSameConfigForWeekend, setUseSameConfigForWeekend] = useState(true);
  const [weekdayDemand, setWeekdayDemand] = useState(initialShiftDemands);
  const [weekendDemand, setWeekendDemand] = useState(initialShiftDemands);
  const [saturdayDemand, setSaturdayDemand] = useState(null);
  const [sundayDemand, setSundayDemand] = useState(null);
  const [isSavingDemand, setIsSavingDemand] = useState(false);
  const [saveSuccess, setSaveSuccess] = useState(false);

  // Lấy danh sách nhu cầu nhân sự theo từng ngày (T2-T6 dùng chung, T7/CN dùng riêng ở Chế độ B)
  const getDemandsForDay = (dayId) => {
    let target = weekdayDemand;
    if (!useSameConfigForWeekend) {
      if (dayId === "T7") {
        target = saturdayDemand || weekendDemand || weekdayDemand;
      } else if (dayId === "CN") {
        target = sundayDemand || weekendDemand || weekdayDemand;
      }
    }
    return activeShifts.length > 0 ? reconcileDemands(target, activeShifts) : target;
  };

  // Nhu cầu nhân sự hiển thị và điều chỉnh hiện tại (luôn đảm bảo đủ ca mẫu ACTIVE)
  const shiftDemands = useMemo(
    () => getDemandsForDay(selectedDayId),
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [useSameConfigForWeekend, selectedDayId, weekdayDemand, weekendDemand, saturdayDemand, sundayDemand, activeShifts, roleList]
  );

  // Nhãn trạng thái đang điều chỉnh
  const activeTargetLabel = useMemo(() => {
    if (useSameConfigForWeekend) {
      return "Toàn bộ tuần (Dùng chung T2–CN)";
    }
    if (selectedDayId === "T7") {
      return "Cuối tuần - Thứ 7 (T7)";
    }
    if (selectedDayId === "CN") {
      return "Cuối tuần - Chủ nhật (CN)";
    }
    return "Ngày thường (T2–T6)";
  }, [useSameConfigForWeekend, selectedDayId]);

  // Đồng bộ cấu hình đầu vào từ Backend Laravel/MySQL mỗi khi đổi tuần hoặc mở trang
  useEffect(() => {
    let isMounted = true;
    getScheduleInputConfig(currentWeekMonday)
      .then((cfg) => {
        if (!isMounted || !cfg) return;

        const rolesFromApi = Array.isArray(cfg.roles) ? cfg.roles.filter((r) => r && r.id !== undefined) : [];
        if (rolesFromApi.length > 0) setRoleList(rolesFromApi);

        const shiftsList = Array.isArray(cfg.shifts) && cfg.shifts.length > 0 ? cfg.shifts : [];
        if (shiftsList.length > 0) {
          setActiveShifts(shiftsList);
        }

        if (Array.isArray(cfg.constraints) && cfg.constraints.length > 0) {
          setConstraints(cfg.constraints);
        }

        if (cfg.demandConfig) {
          const dc = cfg.demandConfig;
          if (dc.useSameConfigForWeekend !== undefined) {
            setUseSameConfigForWeekend(Boolean(dc.useSameConfigForWeekend));
          }
          if (Array.isArray(dc.weekdayDemand) && dc.weekdayDemand.length > 0) {
            setWeekdayDemand(reconcileDemands(dc.weekdayDemand, shiftsList, rolesFromApi));
          } else if (shiftsList.length > 0) {
            setWeekdayDemand(reconcileDemands([], shiftsList, rolesFromApi));
          }

          if (Array.isArray(dc.weekendDemand) && dc.weekendDemand.length > 0) {
            setWeekendDemand(reconcileDemands(dc.weekendDemand, shiftsList, rolesFromApi));
          } else if (shiftsList.length > 0) {
            setWeekendDemand(reconcileDemands([], shiftsList, rolesFromApi));
          }

          if (Array.isArray(dc.saturdayDemand)) {
            setSaturdayDemand(reconcileDemands(dc.saturdayDemand, shiftsList, rolesFromApi));
          } else {
            setSaturdayDemand(null);
          }

          if (Array.isArray(dc.sundayDemand)) {
            setSundayDemand(reconcileDemands(dc.sundayDemand, shiftsList, rolesFromApi));
          } else {
            setSundayDemand(null);
          }
        }
      })
      .catch((err) => console.warn("Lỗi tải dữ liệu đầu vào lịch:", err));

    return () => {
      isMounted = false;
    };
  }, [currentWeekMonday]);

  // 4. Các tương tác nhu cầu nhân sự
  const updateDemandField = (shiftId, roleId, delta) => {
    const updater = (list) =>
      list.map((item) => {
        const idMatches = item.id === shiftId || item.shiftId === shiftId;
        if (!idMatches) return item;
        const counts = roleCountsOf(item, roleList);
        counts[roleId] = Math.min(50, Math.max(0, (counts[roleId] ?? 0) + delta));
        return withTotals({ ...item, roles: counts }, roleList);
      });

    if (useSameConfigForWeekend) {
      setWeekdayDemand((prev) => updater(prev));
    } else {
      if (selectedDayId === "T7") {
        setSaturdayDemand((prev) => updater(prev || weekendDemand || weekdayDemand));
      } else if (selectedDayId === "CN") {
        setSundayDemand((prev) => updater(prev || weekendDemand || weekdayDemand));
      } else {
        setWeekdayDemand((prev) => updater(prev));
      }
    }
  };

  const handleToggleSharedMode = (useShared) => {
    setUseSameConfigForWeekend(useShared);
    // Khi bật Chế độ B lần đầu nếu chưa có weekendDemand, sao chép từ weekdayDemand
    if (!useShared && (!weekendDemand || weekendDemand.length === 0)) {
      setWeekendDemand(JSON.parse(JSON.stringify(weekdayDemand)));
    }
  };

  const handleCopyWeekdayToWeekend = () => {
    const cloned = JSON.parse(JSON.stringify(weekdayDemand));
    setWeekendDemand(cloned);
    setSaturdayDemand(JSON.parse(JSON.stringify(weekdayDemand)));
    setSundayDemand(JSON.parse(JSON.stringify(weekdayDemand)));
  };

  const handleCustomWeekendDemand = () => {
    setUseSameConfigForWeekend(false);
    setSelectedDayId("T7");
    if (!weekendDemand || weekendDemand.length === 0) {
      setWeekendDemand(JSON.parse(JSON.stringify(weekdayDemand)));
    }
  };

  const handleSaveDemand = async () => {
    try {
      setIsSavingDemand(true);
      await saveScheduleDemand({
        weekMonday: currentWeekMonday,
        useSameConfigForWeekend,
        weekdayDemand,
        weekendDemand,
        saturdayDemand,
        sundayDemand,
      });
      setSaveSuccess(true);
      setTimeout(() => setSaveSuccess(false), 3000);
    } catch (err) {
      alert("Lỗi lưu nhu cầu nhân sự: " + (err.response?.data?.message || err.message));
    } finally {
      setIsSavingDemand(false);
    }
  };

  // 5. Quản lý phân công lịch & Modal (US11, US12)
  const [activeModal, setActiveModal] = useState(null);
  const [schedules, setSchedules] = useState({});
  const [selectedShiftKey, setSelectedShiftKey] = useState("morning_T2");
  const [isConfirmedState, setIsConfirmedState] = useState(false);

  // Tải lịch làm việc thực tế từ Backend MySQL khi đổi tuần hoặc mở trang
  useEffect(() => {
    let isMounted = true;
    getWeeklySchedule(currentWeekMonday).then((res) => {
      if (!isMounted || !res) return;
      if (res.has_schedule && res.schedules && Object.keys(res.schedules).length > 0) {
        setSchedules(res.schedules);
        saveSchedules(res.schedules);
        setIsConfirmedState(res.trang_thai === "CONFIRMED" || res.trang_thai === "APPROVED");
      } else {
        setSchedules({});
        saveSchedules({});
        setIsConfirmedState(false);
      }
    }).catch(() => {
      if (!isMounted) return;
      setSchedules({});
      setIsConfirmedState(false);
    });
    return () => {
      isMounted = false;
    };
  }, [currentWeekMonday]);

  const [realEmployees, setRealEmployees] = useState([]);

  useEffect(() => {
    let mounted = true;
    getEmployees({ per_page: 200 })
      .then((res) => {
        if (!mounted) return;
        const list = Array.isArray(res?.items) ? res.items : Array.isArray(res) ? res : [];
        setRealEmployees(list);
      })
      .catch(() => {});
    return () => {
      mounted = false;
    };
  }, []);

  const [editEmployeesList, setEditEmployeesList] = useState([]);
  const [showAddEmployeeDropdown, setShowAddEmployeeDropdown] = useState(false);
  const [isGenerating, setIsGenerating] = useState(false);
  const [generationSuccess, setGenerationSuccess] = useState(false);

  const selectedInfo = useMemo(() => {
    const [, dayId] = String(selectedShiftKey || "").split("_");
    const dayDemands = getDemandsForDay(dayId || selectedDayId);
    return getShiftInfo(schedules, dayDemands, days, selectedShiftKey);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [schedules, days, selectedShiftKey, selectedDayId, useSameConfigForWeekend, weekdayDemand, weekendDemand, saturdayDemand, sundayDemand, activeShifts, roleList]);

  const handleCellClick = (shiftId, dayId) => {
    setSelectedShiftKey(`${shiftId}_${dayId}`);
    setActiveModal("shiftDetail");
  };

  const handleOpenEditModal = () => {
    if (isConfirmedState) {
      alert("Lịch tuần này đã được xác nhận chính thức, không thể chỉnh sửa.");
      return;
    }
    setEditEmployeesList([...(schedules[selectedShiftKey]?.assigned || [])]);
    setShowAddEmployeeDropdown(false);
    setActiveModal("editShift");
  };

  const handleGoToOpenShift = (targetShift) => {
    setActiveModal(null);
    navigate("/manager/open-shifts", {
      state: { shift: targetShift || selectedInfo, fromSchedule: true },
    });
  };

  const toggleConstraint = (id) =>
    setConstraints((prev) => prev.map((c) => (c.id === id ? { ...c, enabled: !c.enabled } : c)));

  const updateConstraintValue = (id, val) =>
    setConstraints((prev) => prev.map((c) => (c.id === id ? { ...c, value: val } : c)));

  const handleRemoveFromEditShift = (empId) =>
    setEditEmployeesList((prev) => prev.filter((e) => e.id !== empId));

  const handleAddEmployeeToEditShift = (emp) => {
    if (!editEmployeesList.some((e) => e.id === emp.id)) {
      setEditEmployeesList((prev) => [...prev, emp]);
    }
    setShowAddEmployeeDropdown(false);
  };

  const handleSaveEditShift = async () => {
    if (isConfirmedState) {
      alert("Lịch tuần này đã được xác nhận chính thức, không thể chỉnh sửa.");
      setActiveModal(null);
      return;
    }

    const cell = schedules[selectedShiftKey] || {};
    const oldList = Array.isArray(cell.assigned) ? cell.assigned : [];
    const removed = oldList.filter((o) => !editEmployeesList.some((n) => n.id === o.id));
    const added = editEmployeesList.filter((n) => !oldList.some((o) => o.id === n.id));
    const shiftId =
      cell.caMauId ??
      cell.demand?.caMauId ??
      { morning: 1, afternoon: 2, evening: 3 }[cell.shiftId] ??
      selectedInfo?.demand?.caMauId ??
      selectedInfo?.shiftId;
    const date = cell.date ?? selectedInfo?.day?.iso;

    try {
      for (const emp of removed) {
        if (emp.phan_cong_ca_id) {
          await removeScheduleAssignment(emp.phan_cong_ca_id);
        }
      }
      for (const emp of added) {
        await addScheduleAssignment({ date, shiftId, employeeId: emp.id });
      }

      const weeklyRes = await getWeeklySchedule(currentWeekMonday);
      if (weeklyRes && weeklyRes.has_schedule && weeklyRes.schedules) {
        setSchedules(weeklyRes.schedules);
        saveSchedules(weeklyRes.schedules);
      } else {
        setSchedules((prev) => {
          const next = { ...prev, [selectedShiftKey]: { ...prev[selectedShiftKey], assigned: editEmployeesList } };
          saveSchedules(next);
          return next;
        });
      }
      setActiveModal(null);
    } catch (err) {
      alert(err?.response?.data?.message || err?.message || "Không thể lưu thay đổi phân công ca.");
    }
  };

  const handleConfirmSchedule = async () => {
    try {
      const res = await confirmWeeklySchedule(currentWeekMonday);
      if (res && res.status) {
        setIsConfirmedState(true);
        confirmSchedule(schedules);
        setActiveModal(null);
        alert(res.message || "Lịch làm việc tuần đã được xác nhận chính thức.");
      } else {
        alert(res?.message || "Không thể xác nhận lịch.");
      }
    } catch (err) {
      console.warn("Lỗi xác nhận lịch lên Backend:", err);
      alert(err.response?.data?.message || err.message || "Lỗi khi xác nhận lịch.");
    }
  };

  const handleRunORTools = async () => {
    setIsGenerating(true);
    try {
      const res = await generateScheduleORTools(currentWeekMonday);
      if (res && res.status) {
        // Cập nhật ngay từ response của OR-Tools nếu có ma trận schedules
        if (res.schedules && Object.keys(res.schedules).length > 0) {
          setSchedules(res.schedules);
          saveSchedules(res.schedules);
          setIsConfirmedState(false);
        }

        // Tải lại lịch mới tạo từ MySQL để đồng bộ trọn vẹn
        const weeklyRes = await getWeeklySchedule(currentWeekMonday);
        if (weeklyRes && weeklyRes.has_schedule && weeklyRes.schedules) {
          setSchedules(weeklyRes.schedules);
          saveSchedules(weeklyRes.schedules);
          setIsConfirmedState(weeklyRes.trang_thai === "CONFIRMED" || weeklyRes.trang_thai === "APPROVED");
        }
        setIsGenerating(false);
        setGenerationSuccess(true);
        setTimeout(() => {
          setGenerationSuccess(false);
          setActiveModal(null);
          // Mở ngay lịch nháp vừa tạo (đúng tuần) để xem phân bổ, ca thiếu và giải thích trước khi xác nhận
          navigate("/manager/schedule/created", {
            state: { weekMonday: currentWeekMonday, view: "grid", justGenerated: true },
          });
        }, 900);
      } else {
        throw new Error(res?.message || "Không thể tạo lịch");
      }
    } catch (err) {
      console.warn("Lỗi gọi Python OR-Tools solver qua Laravel:", err);
      alert(err.response?.data?.message || err.message || "Lỗi tạo lịch tự động");
      setIsGenerating(false);
      setGenerationSuccess(false);
    }
  };

  const uniqueEmployeesCount = useMemo(() => {
    const s = new Set();
    Object.values(schedules).forEach((shift) => shift.assigned?.forEach((e) => s.add(e.id)));
    return s.size || 0;
  }, [schedules]);

  return {
    currentWeekMonday,
    weekLabel,
    handlePrevWeek,
    handleNextWeek,
    activeModal,
    setActiveModal,
    constraints,
    days,
    selectedDayId,
    setSelectedDayId,
    useSameConfigForWeekend,
    activeTargetLabel,
    shiftDemands,
    roleList,
    schedules,
    selectedShiftKey,
    isConfirmedState,
    editEmployeesList,
    showAddEmployeeDropdown,
    setShowAddEmployeeDropdown,
    isGenerating,
    generationSuccess,
    selectedInfo,
    uniqueEmployeesCount,
    employeeRoster: realEmployees,
    isSavingDemand,
    saveSuccess,
    handleCellClick,
    handleOpenEditModal,
    handleGoToOpenShift,
    toggleConstraint,
    updateConstraintValue,
    updateDemandField,
    handleToggleSharedMode,
    handleCopyWeekdayToWeekend,
    handleCustomWeekendDemand,
    handleSaveDemand,
    handleRemoveFromEditShift,
    handleAddEmployeeToEditShift,
    handleSaveEditShift,
    handleConfirmSchedule,
    handleRunORTools,
  };
}
