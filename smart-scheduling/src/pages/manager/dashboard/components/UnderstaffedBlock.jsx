import { useNavigate } from "react-router-dom";
import Block from "./Block";
import { Table } from "../../../../components/TableKit";
import { StatusPill, RowActions } from "../../../../components/TableKit";
import { roleLabel } from "../../../../components/PageKit";
import { STATUS_HEX } from "../../attendance/attendanceHelpers";
import { ChevronLeft, ChevronRight } from "lucide-react";

export default function UnderstaffedBlock({
  understaffed = [],
  pagination = null,
  onPageChange = () => {},
  loading = false,
}) {
  const navigate = useNavigate();

  const rows = Array.isArray(understaffed) ? understaffed : (understaffed?.rows ?? []);
  const total = pagination?.total ?? rows.length;
  const currentPage = pagination?.current_page ?? 1;
  const lastPage = pagination?.last_page ?? 1;

  const understaffedColumns = [
    {
      key: "date",
      label: "Ngày",
      className: "whitespace-nowrap font-medium text-slate-800",
      render: (r) => r.dateFormatted || r.date,
    },
    {
      key: "shift",
      label: "Ca",
      className: "whitespace-nowrap font-medium text-slate-800",
      render: (r) => r.shift,
    },
    {
      key: "roleTag",
      label: "Vị trí công việc",
      className: "whitespace-nowrap text-slate-600",
      render: (r) => roleLabel(r.roleTag),
    },
    {
      key: "required",
      label: "Cần",
      align: "right",
      className: "tabular-nums font-semibold text-slate-800",
      render: (r) => r.required,
    },
    {
      key: "assigned",
      label: "Đã xếp",
      align: "right",
      className: "tabular-nums text-slate-600",
      render: (r) => r.assigned,
    },
    {
      key: "missing",
      label: "Thiếu",
      render: (r) => (
        <StatusPill hex={STATUS_HEX.Absent}>
          • Thiếu {r.missing}
        </StatusPill>
      ),
    },
    {
      key: "actions",
      label: "",
      align: "right",
      render: () => (
        <RowActions
          label="Thao tác với ca thiếu người"
          items={[
            {
              label: "Mở ca trực mở",
              onClick: () => navigate("/manager/open-shifts"),
            },
            {
              label: "Xem lịch làm việc",
              onClick: () => navigate("/manager/schedule"),
            },
          ]}
        />
      ),
    },
  ];

  return (
    <Block title="Ca còn thiếu người" subtitle="14 ngày tới, không phụ thuộc kỳ đang lọc">
      {rows.length === 0 && !loading ? (
        <p className="py-8 text-center text-[14px] text-slate-500">Các ca trong 14 ngày tới đều đã đủ người.</p>
      ) : (
        <div className="space-y-3">
          <Table
            variant="clean"
            minWidth={640}
            maxHeight={360}
            columns={understaffedColumns}
            rows={rows}
          />

          {lastPage > 1 && (
            <div className="flex items-center justify-between border-t border-slate-100 pt-2 text-[13px] text-slate-500">
              <span>
                Tổng cộng <b className="font-semibold text-slate-900">{total}</b> ca còn thiếu người
              </span>
              <div className="flex items-center gap-1">
                <button
                  type="button"
                  disabled={currentPage <= 1 || loading}
                  onClick={() => onPageChange(currentPage - 1)}
                  className="inline-flex h-8 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 text-[13px] font-medium text-slate-700 transition-colors hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                >
                  <ChevronLeft size={14} /> Trước
                </button>
                <span className="px-2 font-medium text-slate-700">
                  {currentPage} / {lastPage}
                </span>
                <button
                  type="button"
                  disabled={currentPage >= lastPage || loading}
                  onClick={() => onPageChange(currentPage + 1)}
                  className="inline-flex h-8 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 text-[13px] font-medium text-slate-700 transition-colors hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                >
                  Sau <ChevronRight size={14} />
                </button>
              </div>
            </div>
          )}
        </div>
      )}
    </Block>
  );
}
