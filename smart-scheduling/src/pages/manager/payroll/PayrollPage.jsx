// =============================================================================
// File: src/pages/manager/payroll/PayrollPage.jsx
// Tầng: Giao diện (Page) - Quản lý bảng lương và chốt sổ kỳ lương
// Liên quan: US27 (Bảng lương & Chốt kỳ lương)
// =============================================================================

import { useState, useEffect, useMemo } from "react";
import { Link } from "react-router-dom";
import { useAuth } from "../../../context/AuthContext";
import { Loading } from "../../../components/FormKit";
import { ErrorMessage } from "../../../components/FormKit";
import { Button } from "../../../components/FormKit";
import { Table, EmptyState } from "../../../components/TableKit";
import { Modal } from "../../../components/FormKit";
import { StatusBadge } from "../../../components/TableKit";
import {
  PageCard,
  StatStrip,
  PeriodControl,
  DateRangeInputs,
  SearchInput,
  ExportButton,
  Toolbar,
  Alert,
  NoticeBar,
  Pagination,
  contractLabel,
  inputClass,
} from "../../../components/PageKit";
import PayrollDetailModal from "./PayrollDetailModal";
import { formatMoney, fmtHours } from "../../../lib/formatters";

import { PERIOD_OPTIONS, CONTRACTS, PAY_COLORS, I } from "./payrollData";
import { getPayrollColumns, getPayrollFooter } from "./payrollColumns";
import { exportPayrollExcel } from "./exportPayrollExcel";
import { usePayrollData } from "./hooks/usePayrollData";
import { usePagination } from "../../../lib/hooks";

import { lockPayrollPeriod } from "../../../services/payrollService";

function Icon({ d }) {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" className="h-[18px] w-[18px]" aria-hidden="true">
      <path d={d} />
    </svg>
  );
}

/**
 * US27 - Bảng lương (Manager)
 * Hoàn thiện: Dữ liệu thật từ chấm công đối soát, bỏ phụ trội ca đêm, giữ chính sách ngày lễ, giữ thưởng ca mở, xuất Excel và chốt kỳ snapshot an toàn.
 */
export default function PayrollPage() {
  const { user } = useAuth();
  const {
    period,
    setPeriod,
    month,
    setMonth,
    weekMonday,
    prevWeek,
    nextWeek,
    fromDate,
    setFromDate,
    toDate,
    setToDate,
    contract,
    setContract,
    search,
    setSearch,
    canClear,
    resetFilters,
    rangeError,
    query,
    data,
    rows,
    totals,
    missing,
    calculated,
    partial,
    loading,
    error,
    runCalculation,
  } = usePayrollData();

  const [notice, setNotice] = useState("");
  const [exporting, setExporting] = useState(false);
  const [exportError, setExportError] = useState("");
  const [detailId, setDetailId] = useState(null);
  const [confirmModal, setConfirmModal] = useState(false); // boolean modal chốt kỳ
  const [lockLoading, setLockLoading] = useState(false);

  const {
    page,
    setPage,
    pageSize,
    setPageSize,
    pageCount,
    pagedItems: pageRows,
    resetPage,
  } = usePagination(rows, 7);

  // Về trang 1 khi thay đổi bộ lọc
  useEffect(() => {
    resetPage();
  }, [period, month, weekMonday, fromDate, toDate, contract, search]); // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    if (!notice) return undefined;
    const t = setTimeout(() => setNotice(""), 4000);
    return () => clearTimeout(t);
  }, [notice]);

  const share = (v) => (totals.total > 0 ? Math.round((v / totals.total) * 100) : 0);

  // Thống kê 6 chỉ số chính (Không có ca đêm)
  const statItems =
    calculated && !rangeError
      ? [
          {
            key: "employees",
            icon: <Icon d={I.users} />,
            dot: "#0F172A",
            label: "Số nhân viên",
            value: `${totals.employeeCount || 0} người`,
            note: totals.employeeCount > 0 ? "Có phát sinh lương trong kỳ" : "Chưa có phát sinh",
            footer: (
              <>
                <span className="whitespace-nowrap">Tổng ca làm:</span>
                <span className="font-semibold text-slate-700 tabular-nums whitespace-nowrap">{totals.shiftCount || 0} ca</span>
              </>
            ),
          },
          {
            key: "total",
            icon: <Icon d={I.wallet} />,
            dot: "#0F172A",
            label: "Tổng chi phí lương",
            value: formatMoney(totals.total || 0),
            note: `${totals.employeeCount || 0} nhân viên`,
            footer: (
              <>
                <span className="whitespace-nowrap">Trung bình/người:</span>
                <span className="font-semibold text-[#0F172A] tabular-nums whitespace-nowrap">
                  {totals.employeeCount > 0 ? formatMoney(Math.round(totals.total / totals.employeeCount)) : "0 ₫"}
                </span>
              </>
            ),
          },
          {
            key: "base",
            icon: <Icon d={I.coins} />,
            dot: PAY_COLORS.base,
            label: "Lương giờ thường",
            value: formatMoney(totals.basePay || 0),
            note: `${share(totals.basePay || 0)}% tổng quỹ`,
            footer: (
              <>
                <span className="whitespace-nowrap">Tỷ trọng:</span>
                <span className="font-semibold text-emerald-700 tabular-nums whitespace-nowrap">{share(totals.basePay || 0)}% tổng quỹ</span>
              </>
            ),
          },
          {
            key: "holiday",
            icon: <Icon d={I.calendar} />,
            dot: "#d97706",
            label: "Tiền ngày lễ",
            value: formatMoney(totals.holidayPay || 0),
            note: `${share(totals.holidayPay || 0)}% tổng quỹ`,
            footer: (
              <>
                <span className="whitespace-nowrap">Giờ lễ:</span>
                <span className="font-semibold text-amber-700 tabular-nums whitespace-nowrap">{fmtHours(totals.holidayHours || 0)} giờ</span>
              </>
            ),
          },
          {
            key: "bonus",
            icon: <Icon d={I.gift} />,
            dot: PAY_COLORS.bonus,
            label: "Thưởng ca trực mở",
            value: formatMoney(totals.openShiftBonus || 0),
            note: `${share(totals.openShiftBonus || 0)}% tổng quỹ`,
            footer: (
              <>
                <span className="whitespace-nowrap">Tỷ trọng:</span>
                <span className="font-semibold text-purple-700 tabular-nums whitespace-nowrap">{share(totals.openShiftBonus || 0)}% tổng quỹ</span>
              </>
            ),
          },
          {
            key: "hours",
            icon: <Icon d={I.clock} />,
            dot: "#64748B",
            label: "Giờ thực tế",
            value: `${fmtHours(totals.actualHours || 0)} giờ`,
            note: `${totals.shiftCount || 0} ca đối soát`,
            footer: (
              <>
                <span className="whitespace-nowrap">Đơn giá TB:</span>
                <span className="font-semibold text-[#0F172A] tabular-nums whitespace-nowrap">
                  {totals.actualHours > 0 ? `${formatMoney(Math.round(totals.total / totals.actualHours))}/h` : "0 ₫/h"}
                </span>
              </>
            ),
          },
        ]
      : null;

  const handleRun = async () => {
    try {
      const d = await runCalculation();
      if (d) setNotice(`Đã cập nhật tính lương ${d.periodLabel}`);
    } catch {
      // Error handled inside hook
    }
  };

  const handleExport = () => {
    if (!calculated || rows.length === 0) return;
    setExporting(true);
    setExportError("");
    try {
      exportPayrollExcel({ data, rows, totals, user });
    } catch {
      setExportError("Không tạo được file Excel. Vui lòng thử lại.");
    } finally {
      setExporting(false);
    }
  };

  const handleConfirmLock = async () => {
    if (!data?.periodKey) return;
    setLockLoading(true);
    setExportError("");
    try {
      await lockPayrollPeriod({
        from: data.from,
        to: data.to,
        periodKey: data.periodKey,
      });
      setNotice(`Đã chốt sổ kỳ lương ${data.periodLabel} thành công.`);
      setConfirmModal(false);
      await runCalculation();
    } catch (err) {
      setExportError(err?.response?.data?.message || err.message || "Thao tác chốt kỳ lương không thành công.");
      setConfirmModal(false);
    } finally {
      setLockLoading(false);
    }
  };

  const lockDisabledReason = useMemo(() => {
    if (loading || lockLoading) return "Đang xử lý dữ liệu...";
    if (rangeError) return rangeError;
    if (data?.isLocked) return "Kỳ lương đã được chốt sổ cố định.";
    if (!calculated || rows.length === 0) return "Chưa có dữ liệu bảng lương để chốt sổ.";
    if (missing > 0) return `Còn ${missing} ca thiếu giờ vào/ra chưa được đối soát. Vui lòng hoàn tất trước khi chốt.`;
    return "";
  }, [loading, lockLoading, rangeError, data?.isLocked, calculated, rows.length, missing]);

  const calcDisabledReason = useMemo(() => {
    if (loading) return "Đang tải dữ liệu...";
    if (rangeError) return rangeError;
    return "";
  }, [loading, rangeError]);

  const columns = getPayrollColumns({ onOpenDetail: setDetailId });
  const footer = getPayrollFooter(totals);

  return (
    <PageCard
      icon="wallet"
      breadcrumb={["Chấm công & Giờ làm", "Tính lương"]}
      title="Tính lương"
      subtitle="Tính lương theo giờ thực tế đã đối soát, ngày lễ và thưởng ca trực mở"
      actions={
        <PeriodControl label="Kiểu chọn kỳ lương" options={PERIOD_OPTIONS} value={period} onChange={setPeriod}>
          {period === "month" ? (
            <input aria-label="Tháng/năm" type="month" value={month} onChange={(e) => setMonth(e.target.value)} className="min-w-[170px] bg-transparent text-[14px] outline-none cursor-pointer" />
          ) : period === "range" ? (
            <DateRangeInputs from={fromDate} to={toDate} onFrom={setFromDate} onTo={setToDate} />
          ) : (
            <div className="flex items-center gap-1.5">
              <button
                type="button"
                aria-label="Tuần trước"
                onClick={prevWeek}
                className="flex h-6 w-6 items-center justify-center rounded hover:bg-slate-100 text-slate-600 hover:text-slate-900 font-bold"
              >
                ‹
              </button>
              <span className="whitespace-nowrap tabular-nums text-[13.5px] font-medium">{data?.periodLabel ?? query.label ?? "—"}</span>
              <button
                type="button"
                aria-label="Tuần sau"
                onClick={nextWeek}
                className="flex h-6 w-6 items-center justify-center rounded hover:bg-slate-100 text-slate-600 hover:text-slate-900 font-bold"
              >
                ›
              </button>
            </div>
          )}
        </PeriodControl>
      }
      stats={statItems && <StatStrip items={statItems} />}
      notices={
        missing > 0 && !rangeError && (
          <NoticeBar
            label="Cảnh báo đối soát"
            message={`Có ${missing} ca thiếu giờ ra (Missing-Checkout) chưa đối soát. Backend sẽ từ chối chốt kỳ lương nếu còn ca lỗi.`}
            badgeTone="warning"
            action={
              <Link to="/manager/attendance" className="font-semibold text-[#0F172A] underline underline-offset-2 hover:text-slate-600">
                Đến trang Chấm công
              </Link>
            }
          />
        )
      }
    >
      {notice && <Alert tone="success" className="mb-4">{notice}</Alert>}

      {/* THANH CÔNG CỤ (Toolbar chuẩn) */}
      <Toolbar
        search={<SearchInput value={search} onChange={setSearch} />}
        filters={
          <select aria-label="Loại hợp đồng" value={contract} onChange={(e) => setContract(e.target.value)} className={`${inputClass} w-44`}>
            <option value="all">Tất cả hợp đồng</option>
            {CONTRACTS.map((c) => (
              <option key={c} value={c}>{contractLabel(c)}</option>
            ))}
          </select>
        }
        onClear={resetFilters}
        canClear={canClear}
        actions={
          <div className="flex flex-col items-end gap-1">
            <div className="flex items-center gap-2">
              <ExportButton onClick={handleExport} disabled={!calculated || rows.length === 0 || exporting || !!rangeError} loading={exporting} />
              <span title={calcDisabledReason || undefined} className="inline-block">
                <Button type="button" size="md" onClick={handleRun} disabled={Boolean(calcDisabledReason) || loading} loading={loading}>
                  Tính lương
                </Button>
              </span>
              {data?.isLocked ? (
                <span title="Kỳ lương đã được chốt sổ snapshot cố định. Muốn điều chỉnh phải có quy trình riêng, không tự mở khóa.">
                  <Button type="button" variant="outline" size="md" disabled className="bg-emerald-50 text-emerald-800 border-emerald-300 font-semibold cursor-not-allowed">
                    ✓ Kỳ đã chốt
                  </Button>
                </span>
              ) : (
                <span title={lockDisabledReason || undefined} className="inline-block">
                  <Button
                    type="button"
                    variant="primary"
                    size="md"
                    onClick={() => {
                      if (missing > 0) {
                        setExportError(`Không thể chốt sổ: Còn ${missing} ca làm việc thiếu giờ vào/ra chưa được đối soát.`);
                        return;
                      }
                      setConfirmModal(true);
                    }}
                    disabled={Boolean(lockDisabledReason) || loading || lockLoading}
                  >
                    Chốt kỳ lương
                  </Button>
                </span>
              )}
            </div>
            {lockDisabledReason && !data?.isLocked && calculated && (
              <p className="text-[12px] font-medium text-amber-700">
                * {lockDisabledReason}
              </p>
            )}
          </div>
        }
      />

      {(rangeError || exportError) && <Alert tone="error">{rangeError || exportError}</Alert>}

      {/* BẢNG LƯƠNG */}
      <div>
        <div className="mb-2 flex flex-wrap items-center gap-2 text-[13px] text-slate-500">
          <span className="font-medium text-slate-800">{calculated ? data.periodLabel : query.label ?? "—"}</span>
          {data?.isLocked ? (
            <StatusBadge tone="success">Đã chốt snapshot ({data.lockedAt})</StatusBadge>
          ) : (
            <StatusBadge tone="neutral">Chưa chốt</StatusBadge>
          )}
          {partial && !data?.isLocked && <span className="font-medium text-amber-700">• Kỳ chưa kết thúc, số liệu tạm tính</span>}
          <span className="hidden lg:inline">• Bấm vào dòng để xem lương từng ca • Dữ liệu lương bảo mật nội bộ</span>
        </div>

        {error && <ErrorMessage message={error} />}
        {loading && !error && <Loading text="Đang tính toán bảng lương..." />}
        {!loading && !error && rangeError && <p className="py-10 text-center text-[15px] text-slate-500">{rangeError}</p>}

        {!loading && !error && !rangeError && calculated &&
          (data.rows.length === 0 ? (
            <EmptyState
              title="Chưa có dữ liệu trong kỳ đã chọn"
              description="Chưa có ca làm việc nào kết thúc hoặc có chấm công hợp lệ trong kỳ này."
            />
          ) : rows.length === 0 ? (
            <EmptyState
              title="Không tìm thấy kết quả phù hợp"
              description="Thử thay đổi từ khóa hoặc bộ lọc hợp đồng"
              onClear={resetFilters}
              canClear={Boolean(canClear)}
            />
          ) : (
            <>
              <Table variant="clean" minWidth={1000} columns={columns} rows={pageRows} footer={footer} onRowClick={(r) => setDetailId(r.employeeId)} />
              <Pagination
                page={page}
                pageCount={pageCount}
                total={rows.length}
                pageSize={pageSize}
                onPage={setPage}
                onPageSize={setPageSize}
                unit="nhân viên"
              />
            </>
          ))}
      </div>

      <PayrollDetailModal open={!!detailId} employeeId={detailId} query={query} periodLabel={data?.periodLabel} onClose={() => setDetailId(null)} />

      {/* Hộp thoại xác nhận chốt kỳ lương */}
      <Modal open={Boolean(confirmModal)} title="Xác nhận chốt kỳ lương" onClose={() => !lockLoading && setConfirmModal(false)} maxWidth="max-w-md">
        <div className="space-y-4 text-[14px] text-slate-600">
          <p>
            Bạn có chắc chắn muốn chốt kỳ lương <strong>&quot;{data?.periodLabel}&quot;</strong>?
          </p>
          <div className="rounded-lg bg-slate-50 p-3 text-[13px] border border-slate-200 space-y-1">
            <div>• Tổng nhân viên: <strong>{totals.employeeCount} người</strong></div>
            <div>• Tổng giờ thực tế: <strong>{fmtHours(totals.actualHours)} giờ</strong></div>
            <div>• Tổng tiền ngày lễ: <strong>{formatMoney(totals.holidayPay)}</strong></div>
            <div>• Tổng thưởng ca mở: <strong>{formatMoney(totals.openShiftBonus)}</strong></div>
            <div>• Tổng chi phí lương: <strong>{formatMoney(totals.total)}</strong></div>
          </div>
          <p className="text-[13px] text-amber-700">
            ⚠️ <em>Lưu ý:</em> Sau khi chốt, dữ liệu sẽ được lưu cố định làm snapshot bất biến trong hệ thống. Muốn điều chỉnh phải có quy trình riêng, không tự mở khóa.
          </p>
          <div className="flex justify-end gap-2 pt-2">
            <Button variant="ghost" size="md" onClick={() => setConfirmModal(false)} disabled={lockLoading}>Hủy</Button>
            <Button variant="primary" size="md" onClick={handleConfirmLock} loading={lockLoading}>
              Xác nhận chốt kỳ
            </Button>
          </div>
        </div>
      </Modal>
    </PageCard>
  );
}
