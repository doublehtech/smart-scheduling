import { AlertTriangle, CalendarCheck, Clock, UserX, Wallet } from "lucide-react";
import { StatStrip } from "../../../../components/PageKit";
import { fmtNum, fmtMoney } from "../reportData";

export default function ReportStatsOverview({ overview }) {
  if (!overview || overview.empty) return null;
  const c = overview.cards;

  const items = [
    {
      key: "actual",
      icon: <Clock size={16} strokeWidth={1.8} className="text-[#0F172A]" />,
      dot: "#2B9FCF",
      label: "Giờ làm thực tế",
      value: `${fmtNum(c.actualHours)}h`,
      note: `Theo lịch ${fmtNum(c.scheduledHours)}h`,
      footer: (
        <>
          <span>Kế hoạch:</span>
          <span className="font-semibold text-[#0F172A] tabular-nums">{fmtNum(c.scheduledHours)}h</span>
        </>
      ),
    },
    {
      key: "payroll",
      icon: <Wallet size={16} strokeWidth={1.8} className="text-[#0F172A]" />,
      dot: "#0F172A",
      label: "Tổng chi phí lương",
      value: fmtMoney(c.payrollCost),
      note: `${fmtNum(c.totalShifts)} ca đối soát`,
      footer: (
        <>
          <span>Số ca:</span>
          <span className="font-semibold text-[#0F172A] tabular-nums">{fmtNum(c.totalShifts)} ca</span>
        </>
      ),
    },
    {
      key: "shifts",
      icon: <CalendarCheck size={16} strokeWidth={1.8} className="text-[#0F172A]" />,
      dot: "#2A9D8F",
      label: "Số ca đã làm",
      value: `${fmtNum(c.totalShifts)} ca`,
      note: "Ca đã hoàn thành",
      footer: (
        <>
          <span>Tổng ca:</span>
          <span className="font-semibold text-emerald-700 tabular-nums">{fmtNum(c.totalShifts)} ca</span>
        </>
      ),
    },
    {
      key: "late",
      icon: <AlertTriangle size={16} strokeWidth={1.8} className="text-[#0F172A]" />,
      dot: "#F4A261",
      label: "Tỷ lệ đi trễ",
      value: `${fmtNum(c.lateRate)}%`,
      note: `${c.lateCount}/${c.totalShifts} ca`,
      footer: (
        <>
          <span>Số ca trễ:</span>
          <span className="font-semibold text-amber-700 tabular-nums">{c.lateCount} ca</span>
        </>
      ),
    },
    {
      key: "absent",
      icon: <UserX size={16} strokeWidth={1.8} className="text-[#0F172A]" />,
      dot: "#E76F51",
      label: "Tỷ lệ vắng",
      value: `${fmtNum(c.absentRate)}%`,
      note: `${c.absentCount}/${c.totalShifts} ca`,
      footer: (
        <>
          <span>Số ca vắng:</span>
          <span className="font-semibold text-rose-700 tabular-nums">{c.absentCount} ca</span>
        </>
      ),
    },
  ];

  return <StatStrip items={items} />;
}
