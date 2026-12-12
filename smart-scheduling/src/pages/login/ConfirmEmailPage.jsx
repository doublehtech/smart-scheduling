import { useEffect, useRef, useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { CheckCircle2, AlertCircle, LoaderCircle } from "lucide-react";
import { confirmEmailChange } from "../../services/employeeService";
import { Logo } from "../../components/NoticeKit";

// Trang mở từ liên kết trong email: xác nhận đổi email đăng nhập
export default function ConfirmEmailPage() {
  const [params] = useSearchParams();
  const token = params.get("token") || "";
  const [state, setState] = useState({ status: "loading", message: "" });
  const ran = useRef(false);

  useEffect(() => {
    if (ran.current) return;
    ran.current = true;
    if (!token) {
      setState({ status: "error", message: "Liên kết xác nhận không hợp lệ." });
      return;
    }
    confirmEmailChange(token)
      .then((res) => setState({ status: "ok", message: res?.message || "Đổi email thành công." }))
      .catch((err) =>
        setState({ status: "error", message: err.response?.data?.message || "Không thể xác nhận. Vui lòng thử lại." })
      );
  }, [token]);

  return (
    <div className="min-h-screen bg-[var(--page-bg,#F4F7F9)] grid place-items-center p-4">
      <div className="w-full max-w-[440px] rounded-3xl border border-slate-200/90 bg-white p-8 text-center shadow-sm space-y-4">
        <div className="flex justify-center"><Logo /></div>
        {state.status === "loading" && (
          <>
            <LoaderCircle className="mx-auto h-10 w-10 animate-spin text-slate-400" />
            <p className="text-[14px] text-slate-600">Đang xác nhận đổi email...</p>
          </>
        )}
        {state.status === "ok" && (
          <>
            <CheckCircle2 className="mx-auto h-12 w-12 text-emerald-600" />
            <h1 className="text-xl font-bold text-[#0F172A]">Đã đổi email</h1>
            <p className="text-[14px] text-slate-600">{state.message}</p>
          </>
        )}
        {state.status === "error" && (
          <>
            <AlertCircle className="mx-auto h-12 w-12 text-rose-500" />
            <h1 className="text-xl font-bold text-[#0F172A]">Không thể xác nhận</h1>
            <p className="text-[14px] text-slate-600">{state.message}</p>
          </>
        )}
        {state.status !== "loading" && (
          <Link to="/login" className="inline-flex h-10 items-center rounded-xl bg-[#0F172A] px-5 text-[14px] font-semibold text-white hover:bg-[#1E293B]">
            Về trang đăng nhập
          </Link>
        )}
      </div>
    </div>
  );
}
