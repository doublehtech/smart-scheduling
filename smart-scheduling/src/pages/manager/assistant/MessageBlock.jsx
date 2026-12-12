import { Link } from "react-router-dom";
import { AlertTriangle, ArrowRight, CheckCircle2, Database, Lightbulb, BarChart2 } from "lucide-react";
import {
  ResponsiveContainer,
  BarChart,
  Bar,
  XAxis,
  YAxis,
  Tooltip,
  CartesianGrid,
  Cell,
} from "recharts";

const INSIGHT = {
  info: { box: "border-sky-200 bg-sky-50 text-sky-900", Icon: Lightbulb },
  warn: { box: "border-amber-200 bg-amber-50 text-amber-900", Icon: AlertTriangle },
  good: { box: "border-emerald-200 bg-emerald-50 text-emerald-900", Icon: CheckCircle2 },
};
const NOTE_TONE = { good: "text-emerald-600", bad: "text-rose-600", warn: "text-amber-600", info: "text-sky-600" };
const actionClass =
  "inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-[13px] font-medium text-slate-900 hover:bg-slate-100";

export default function MessageBlock({ block }) {
  switch (block.type) {
    case "text":
      return <p className="whitespace-pre-wrap text-[14px] leading-relaxed text-slate-800">{block.text}</p>;

    case "list":
      return (
        <ul className="space-y-3 pl-1">
          {block.items.map((item, idx) => (
            <li key={idx} className="whitespace-pre-wrap text-[13.5px] leading-relaxed text-slate-800">
              {typeof item === "string" ? item : JSON.stringify(item)}
            </li>
          ))}
        </ul>
      );

    case "chart": {
      const rawData = block.data || [];
      const chartType = block.chartType || "bar";
      const title = block.title || "Biểu đồ thống kê";
      const isHours = chartType === "bar_hours";
      const isLate = chartType === "bar_late";
      const isShiftsByDay = chartType === "bar_shifts_by_day";

      // Chuẩn hóa dữ liệu cho Recharts: hỗ trợ cả { day, shifts }, { name, hours }, { name, value }
      const chartData = (Array.isArray(rawData) ? rawData : []).map((entry) => {
        const name = entry.name ?? entry.day ?? entry.label ?? "";
        const rawVal = entry.value ?? entry.shifts ?? entry.hours ?? entry.late ?? 0;
        const value = typeof rawVal === "number" ? rawVal : parseFloat(rawVal) || 0;
        return {
          ...entry,
          name,
          value,
        };
      });

      // Nếu không có dữ liệu, hiển thị trạng thái rỗng rõ ràng thay vì khung trắng
      if (!chartData || chartData.length === 0) {
        return (
          <div className="space-y-2.5 rounded-xl border border-slate-200 bg-white p-4 shadow-2xs">
            <div className="flex items-center justify-between">
              <h4 className="flex items-center gap-1.5 text-[13px] font-semibold text-slate-900">
                <BarChart2 size={15} className="text-[#3F62C4]" />
                {title}
              </h4>
              <span className="text-[11px] font-medium uppercase tracking-wider text-slate-400">Phân tích dữ liệu</span>
            </div>
            <div className="flex h-44 flex-col items-center justify-center rounded-lg border border-dashed border-slate-200 bg-slate-50 text-center">
              <BarChart2 size={24} className="text-slate-300" />
              <p className="mt-1.5 text-[13px] font-medium text-slate-500">Chưa có dữ liệu phân công ca trong khoảng thời gian này</p>
            </div>
          </div>
        );
      }

      return (
        <div className="space-y-2.5 rounded-xl border border-slate-200 bg-white p-4 shadow-2xs">
          <div className="flex items-center justify-between">
            <h4 className="flex items-center gap-1.5 text-[13px] font-semibold text-slate-900">
              <BarChart2 size={15} className="text-[#3F62C4]" />
              {title}
            </h4>
            <span className="text-[11px] font-medium uppercase tracking-wider text-slate-400">Phân tích dữ liệu</span>
          </div>
          <div className="h-56 min-h-[224px] w-full pt-1">
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={chartData} margin={{ top: 10, right: 10, left: -20, bottom: 25 }}>
                <CartesianGrid stroke="#f1f5f9" vertical={false} />
                <XAxis
                  dataKey="name"
                  tick={{ fontSize: 11, fill: "#64748b" }}
                  tickLine={false}
                  axisLine={{ stroke: "#e2e8f0" }}
                  interval={0}
                  tickFormatter={(v) => {
                    const str = String(v ?? "");
                    if (str.length > 18) {
                      return str.split(" ").slice(-2).join(" ");
                    }
                    return str;
                  }}
                />
                <YAxis
                  tick={{ fontSize: 11, fill: "#64748b" }}
                  tickLine={false}
                  axisLine={false}
                  allowDecimals={isHours}
                />
                <Tooltip
                  cursor={{ fill: "#f8fafc" }}
                  contentStyle={{
                    backgroundColor: "#0f172a",
                    border: "none",
                    borderRadius: "8px",
                    color: "#fff",
                    fontSize: "12px",
                    padding: "6px 10px",
                  }}
                  formatter={(val) => [
                    `${val} ${isHours ? "giờ" : isLate ? "lần" : "ca"}`,
                    isHours ? "Tổng giờ làm" : isLate ? "Số lần trễ" : "Số ca làm"
                  ]}
                />
                <Bar dataKey="value" radius={[6, 6, 0, 0]} maxBarSize={38}>
                  {chartData.map((entry, index) => (
                    <Cell
                      key={`cell-${index}`}
                      fill={entry.color || (isLate ? "#F59E0B" : isHours ? "#3F62C4" : isShiftsByDay ? "#6366F1" : "#10B981")}
                    />
                  ))}
                </Bar>
              </BarChart>
            </ResponsiveContainer>
          </div>
        </div>
      );
    }

    case "table":
      return (
        <div className="space-y-2">
          {block.title && <h4 className="text-[13px] font-semibold text-slate-900">{block.title}</h4>}
          <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-2xs">
            <table className="w-full text-[13px]">
              <thead className="border-b border-slate-200 bg-slate-50 text-left text-slate-700">
                <tr>
                  {block.columns.map((c) => (
                    <th key={c} className="px-3.5 py-2.5 font-semibold text-[12px] uppercase tracking-wider text-slate-600">
                      {c}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {block.rows.map((row, i) => (
                  <tr key={i} className={`hover:bg-slate-50/70 transition-colors ${i % 2 === 1 ? "bg-slate-50/30" : "bg-white"}`}>
                    {row.map((cell, j) => (
                      <td key={j} className="whitespace-nowrap px-3.5 py-2.5 text-slate-700">
                        {cell}
                      </td>
                    ))}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      );

    case "stats":
      return (
        <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
          {block.items.map((i) => (
            <div key={i.label} className="rounded-xl border border-slate-200 bg-white px-3 py-2.5">
              <p className="text-[12px] text-slate-500">{i.label}</p>
              <p className="text-[18px] font-semibold leading-tight tabular-nums text-slate-900">{i.value}</p>
              {i.note && <p className={`text-[11.5px] mt-0.5 ${NOTE_TONE[i.tone] ?? "text-slate-500"}`}>{i.note}</p>}
            </div>
          ))}
        </div>
      );

    case "bars": {
      const max = block.max ?? Math.max(...block.items.map((i) => i.value), 1);
      return (
        <div className="space-y-2.5 rounded-xl border border-slate-200 bg-white px-3.5 py-3">
          {block.title && <p className="text-[12px] font-medium text-slate-500">{block.title}</p>}
          {block.items.map((i) => (
            <div key={i.label}>
              <div className="mb-1 flex justify-between gap-3 text-[13px]">
                <span>{i.label}</span>
                <span className="tabular-nums text-slate-600">{i.display ?? i.value}</span>
              </div>
              <div className="h-2 rounded-full bg-slate-100">
                <div
                  className="h-2 rounded-full"
                  style={{
                    width: `${Math.min(100, (i.value / max) * 100)}%`,
                    backgroundColor: i.color ?? "#0f172a",
                  }}
                />
              </div>
            </div>
          ))}
        </div>
      );
    }

    case "insight": {
      const { box, Icon } = INSIGHT[block.tone] ?? INSIGHT.info;
      return (
        <div className={`flex gap-2.5 rounded-xl border px-3.5 py-3 ${box}`}>
          <Icon size={16} className="mt-0.5 shrink-0" />
          <div>
            <p className="text-[13px] font-semibold">{block.title ?? "Nhận xét"}</p>
            <p className="text-[13px] leading-relaxed">{block.text}</p>
          </div>
        </div>
      );
    }

    case "actions":
      return (
        <div className="flex flex-wrap gap-2">
          {block.items.map((a) => (
            <Link key={a.label} to={a.to} className={actionClass}>
              {a.label} <ArrowRight size={14} />
            </Link>
          ))}
        </div>
      );

    case "link":
      return (
        <Link to={block.to} className={`${actionClass} w-fit`}>
          {block.label} <ArrowRight size={14} />
        </Link>
      );

    case "source":
      return (
        <p className="flex items-center gap-1.5 text-[12px] text-slate-400">
          <Database size={12} /> {block.text}
        </p>
      );

    default:
      return null;
  }
}
