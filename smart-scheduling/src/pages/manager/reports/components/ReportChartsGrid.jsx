import {
  Bar,
  BarChart,
  CartesianGrid,
  Cell,
  Legend,
  Pie,
  PieChart,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from "recharts";
import { AXIS_TICK, GRID_COLOR, PIE_COLORS, fmtNum, fmtMoney } from "../reportData";

// Màu cố định theo trạng thái để không đổi khi có trạng thái bằng 0 bị ẩn
const ATTENDANCE_COLORS = { "Đúng giờ": "#6EE7B7", "Đi trễ": "#FCD34D", "Vắng mặt": "#FDA4AF" };

function ChartCard({ title, subtitle, empty = false, emptyText = "Chưa có dữ liệu trong kỳ này", scrollMinWidth = 0, children }) {
  return (
    <section className="min-w-0 rounded-xl border border-slate-200 bg-white p-4">
      <div className="mb-3">
        <h2 className="text-[15px] font-semibold text-slate-900">{title}</h2>
        {subtitle && <p className="text-[13px] text-slate-600">{subtitle}</p>}
      </div>
      {/* Chiều cao cố định bằng style để biểu đồ luôn có kích thước, không phụ thuộc class CSS */}
      {empty ? (
        <div style={{ height: 240, width: "100%", minWidth: 0 }}>
          <div className="flex h-full items-center justify-center rounded-lg bg-slate-50 text-[13px] text-slate-500">{emptyText}</div>
        </div>
      ) : (
        <div className={scrollMinWidth > 0 ? "overflow-x-auto pb-1" : ""}>
          <div style={{ height: 240, width: "100%", minWidth: scrollMinWidth > 0 ? scrollMinWidth : 0 }}>
            <ResponsiveContainer width="100%" height={240} minWidth={0} initialDimension={{ width: 320, height: 240 }}>
              {children}
            </ResponsiveContainer>
          </div>
        </div>
      )}
    </section>
  );
}

export default function ReportChartsGrid({ overview }) {
  if (!overview || overview.empty) return null;

  const payrollData = (overview.charts?.payrollPerEmployee || []).filter((r) => Number(r.total) > 0);
  const hoursData = overview.charts?.hoursPerEmployee || [];
  const attendanceData = (overview.charts?.attendance || []).filter((r) => Number(r.value) > 0);

  return (
    <div className="grid min-w-0 gap-4 border-b border-slate-200 py-5 lg:grid-cols-3">
      {/* 1. Chi phí lương */}
      <ChartCard
        title="Chi phí lương theo nhân viên"
        subtitle={overview.periodLabel}
        empty={payrollData.length === 0}
        emptyText="Chưa có chi phí lương trong kỳ này"
        scrollMinWidth={payrollData.length * 56}
      >
        <BarChart data={payrollData}>
          <CartesianGrid stroke={GRID_COLOR} vertical={false} />
          <XAxis
            dataKey="name"
            tick={AXIS_TICK}
            tickLine={false}
            axisLine={false}
            tickFormatter={(v) => v.split(" ").slice(-1)[0]}
            interval={0}
          />
          <YAxis
            tick={AXIS_TICK}
            tickLine={false}
            axisLine={false}
            width={48}
            tickFormatter={(v) => `${Math.round(v / 1000)}k`}
          />
          <Tooltip cursor={{ fill: "#F1F5F9" }} formatter={(v) => fmtMoney(v)} />
          <Bar dataKey="total" name="Tổng lương" fill="#93C5FD" radius={[4, 4, 0, 0]} maxBarSize={32} />
        </BarChart>
      </ChartCard>

      {/* 2. Giờ làm */}
      <ChartCard
        title="Giờ theo lịch so với giờ thực tế"
        subtitle={overview.periodLabel}
        empty={hoursData.length === 0}
        scrollMinWidth={hoursData.length * 60}
      >
        <BarChart data={hoursData}>
          <CartesianGrid stroke={GRID_COLOR} vertical={false} />
          <XAxis
            dataKey="name"
            tick={AXIS_TICK}
            tickLine={false}
            axisLine={false}
            tickFormatter={(v) => v.split(" ").slice(-1)[0]}
            interval={0}
          />
          <YAxis tick={AXIS_TICK} tickLine={false} axisLine={false} width={36} />
          <Tooltip cursor={{ fill: "#F1F5F9" }} formatter={(v) => `${fmtNum(v)} giờ`} />
          <Legend
            iconType="circle"
            iconSize={8}
            formatter={(v) => <span className="text-xs text-slate-600">{v}</span>}
          />
          <Bar dataKey="scheduled" name="Giờ theo lịch" fill="#A5B4FC" radius={[4, 4, 0, 0]} maxBarSize={20} />
          <Bar dataKey="actual" name="Giờ thực tế" fill="#6EE7B7" radius={[4, 4, 0, 0]} maxBarSize={20} />
        </BarChart>
      </ChartCard>

      {/* 3. Tình hình chấm công */}
      <ChartCard title="Tình hình chấm công" subtitle={overview.periodLabel} empty={attendanceData.length === 0} emptyText="Chưa có ca chấm công trong kỳ này">
        <PieChart>
          <Pie
            data={attendanceData}
            dataKey="value"
            nameKey="name"
            innerRadius={55}
            outerRadius={85}
            paddingAngle={2}
            stroke="none"
          >
            {attendanceData.map((d, i) => (
              <Cell key={i} fill={ATTENDANCE_COLORS[d.name] || PIE_COLORS[i % PIE_COLORS.length]} />
            ))}
          </Pie>
          <Tooltip formatter={(v, n) => [`${v} ca`, n]} />
          <Legend
            iconType="circle"
            iconSize={8}
            formatter={(v) => <span className="text-xs text-slate-600">{v}</span>}
          />
        </PieChart>
      </ChartCard>
    </div>
  );
}
