/** FILE NÀY LÀM GÌ: Modal đổi mật khẩu và modal hủy thay đổi hồ sơ | Loại: Giao diện Staff | US: US02, US07 */

import { useState } from "react";
import { Eye, EyeOff } from "lucide-react";
import { Button, Modal } from "../../../components/FormKit";
import { changeStaffPassword, updateMyEmail } from "../../../services/employeeService";
import { validatePassword } from "../../../lib/validators";

export function CancelEditModal({ open, onClose, onConfirm }) {
  return (
    <Modal open={open} onClose={onClose} title="Hủy các thay đổi?" size="sm">
      <div className="space-y-4">
        <p className="text-[14px] text-slate-600">
          Bạn có các thông tin đã chỉnh sửa nhưng chưa lưu. Bạn có chắc chắn muốn bỏ qua các thay đổi này không?
        </p>
        <div className="flex justify-end gap-2 pt-2 border-t border-slate-100">
          <Button variant="outline" size="md" onClick={onClose}>
            Tiếp tục chỉnh sửa
          </Button>
          <Button variant="danger" size="md" onClick={onConfirm}>
            Bỏ thay đổi
          </Button>
        </div>
      </div>
    </Modal>
  );
}

export function ChangePasswordModal({ open, onClose, onSuccess }) {
  const [currentPass, setCurrentPass] = useState("");
  const [newPass, setNewPass] = useState("");
  const [confirmPass, setConfirmPass] = useState("");

  const [showCurrent, setShowCurrent] = useState(false);
  const [showNew, setShowNew] = useState(false);
  const [showConfirm, setShowConfirm] = useState(false);

  const [currentError, setCurrentError] = useState("");
  const [newError, setNewError] = useState("");
  const [confirmError, setConfirmError] = useState("");
  const [submitting, setSubmitting] = useState(false);

  const handleClose = () => {
    setCurrentPass("");
    setNewPass("");
    setConfirmPass("");
    setCurrentError("");
    setNewError("");
    setConfirmError("");
    onClose();
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setCurrentError("");
    setNewError("");
    setConfirmError("");

    let hasErr = false;
    if (!currentPass) {
      setCurrentError("Vui lòng nhập mật khẩu hiện tại.");
      hasErr = true;
    }
    const passCheck = validatePassword(newPass);
    if (!passCheck.valid) {
      setNewError(passCheck.error);
      hasErr = true;
    } else if (newPass === currentPass) {
      setNewError("Mật khẩu mới phải khác mật khẩu hiện tại.");
      hasErr = true;
    }

    if (!confirmPass) {
      setConfirmError("Vui lòng xác nhận mật khẩu mới.");
      hasErr = true;
    } else if (confirmPass !== newPass) {
      setConfirmError("Mật khẩu xác nhận không khớp.");
      hasErr = true;
    }

    if (hasErr) return;

    setSubmitting(true);
    try {
      // BACKEND: Xác thực mật khẩu cũ bằng bcrypt và băm lưu mật khẩu mới
      await changeStaffPassword(currentPass, newPass, confirmPass);
      handleClose();
      onSuccess();
    } catch (err) {
      const msg = err.response?.data?.message || err?.message || "Không thể đổi mật khẩu. Vui lòng thử lại.";
      const field = err.response?.data?.field || err?.field;
      if (field === "currentPassword") {
        setCurrentError(msg);
      } else if (field === "newPassword") {
        setNewError(msg);
      } else if (field === "confirmPassword") {
        setConfirmError(msg);
      } else {
        setCurrentError(msg);
      }
    } finally {
      setSubmitting(false);
    }
  };

  const passwordFields = [
    { key: "cur", label: "Mật khẩu hiện tại", val: currentPass, set: setCurrentPass, err: currentError, show: showCurrent, toggle: setShowCurrent, holder: "Nhập mật khẩu hiện tại" },
    { key: "new", label: "Mật khẩu mới", val: newPass, set: setNewPass, err: newError, show: showNew, toggle: setShowNew, holder: "Tối thiểu 8 ký tự gồm chữ và số" },
    { key: "cfm", label: "Xác nhận mật khẩu mới", val: confirmPass, set: setConfirmPass, err: confirmError, show: showConfirm, toggle: setShowConfirm, holder: "Nhập lại mật khẩu mới" },
  ];

  return (
    <Modal open={open} onClose={handleClose} title="Đổi mật khẩu" size="sm">
      <form onSubmit={handleSubmit} className="space-y-4">
        {passwordFields.map((f) => (
          <div key={f.key}>
            <label className="block text-[13px] font-medium text-slate-700 mb-1">{f.label}</label>
            <div className="relative">
              <input
                type={f.show ? "text" : "password"}
                value={f.val}
                onChange={(e) => f.set(e.target.value)}
                placeholder={f.holder}
                className="h-10 w-full rounded-xl border border-slate-200 bg-white px-3.5 pr-10 text-[14px] text-slate-900 outline-none focus:border-[#0F172A] focus:ring-2 focus:ring-[#0F172A]/15"
              />
              <button
                type="button"
                onClick={() => f.toggle((s) => !s)}
                className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 cursor-pointer"
                tabIndex={-1}
              >
                {f.show ? <EyeOff size={16} /> : <Eye size={16} />}
              </button>
            </div>
            {f.err && <p className="mt-1 text-[12px] text-rose-600">{f.err}</p>}
          </div>
        ))}
        <div className="flex justify-end gap-2 pt-2 border-t border-slate-100">
          <Button type="button" variant="outline" size="md" onClick={handleClose} disabled={submitting}>
            Hủy
          </Button>
          <Button type="submit" variant="primary" size="md" loading={submitting}>
            Lưu mật khẩu
          </Button>
        </div>
      </form>
    </Modal>
  );
}

export function ChangeEmailModal({ open, currentEmail, onClose, onSuccess }) {
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [showPass, setShowPass] = useState(false);
  const [emailError, setEmailError] = useState("");
  const [passError, setPassError] = useState("");
  const [submitting, setSubmitting] = useState(false);

  const handleClose = () => {
    setEmail("");
    setPassword("");
    setEmailError("");
    setPassError("");
    onClose();
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setEmailError("");
    setPassError("");
    const value = email.trim();
    let hasErr = false;
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
      setEmailError("Vui lòng nhập địa chỉ email hợp lệ.");
      hasErr = true;
    } else if (value.toLowerCase() === String(currentEmail || "").toLowerCase()) {
      setEmailError("Email mới trùng với email hiện tại.");
      hasErr = true;
    }
    if (!password) {
      setPassError("Vui lòng nhập mật khẩu hiện tại để xác nhận.");
      hasErr = true;
    }
    if (hasErr) return;

    setSubmitting(true);
    try {
      const res = await updateMyEmail(value, password);
      handleClose();
      onSuccess(res);
    } catch (err) {
      const data = err.response?.data;
      const msg = data?.errors?.email?.[0] || data?.errors?.password?.[0] || data?.message || err?.message || "Không thể đổi email. Vui lòng thử lại.";
      if (data?.field === "password") setPassError(msg);
      else setEmailError(msg);
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <Modal open={open} onClose={handleClose} title="Đổi email đăng nhập" size="sm">
      <form onSubmit={handleSubmit} className="space-y-4">
        <p className="text-[13px] text-slate-500">
          Email hiện tại: <span className="font-semibold text-slate-800">{currentEmail}</span>. Hệ thống sẽ gửi liên kết xác nhận tới email hiện tại; chỉ khi bạn bấm vào liên kết đó thì email mới được áp dụng.
        </p>
        <div>
          <label className="block text-[13px] font-medium text-slate-700 mb-1">Email mới</label>
          <input
            type="email"
            autoComplete="email"
            value={email}
            onChange={(e) => { setEmail(e.target.value); if (emailError) setEmailError(""); }}
            placeholder="ten@example.com"
            className="h-10 w-full rounded-xl border border-slate-200 bg-white px-3.5 text-[14px] text-slate-900 outline-none focus:border-[#0F172A] focus:ring-2 focus:ring-[#0F172A]/15"
          />
          {emailError && <p className="mt-1 text-[12px] text-rose-600">{emailError}</p>}
        </div>
        <div>
          <label className="block text-[13px] font-medium text-slate-700 mb-1">Mật khẩu hiện tại</label>
          <div className="relative">
            <input
              type={showPass ? "text" : "password"}
              autoComplete="current-password"
              value={password}
              onChange={(e) => { setPassword(e.target.value); if (passError) setPassError(""); }}
              placeholder="Nhập mật khẩu để xác nhận"
              className="h-10 w-full rounded-xl border border-slate-200 bg-white px-3.5 pr-10 text-[14px] text-slate-900 outline-none focus:border-[#0F172A] focus:ring-2 focus:ring-[#0F172A]/15"
            />
            <button
              type="button"
              onClick={() => setShowPass((v) => !v)}
              className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 cursor-pointer"
              tabIndex={-1}
            >
              {showPass ? <EyeOff size={16} /> : <Eye size={16} />}
            </button>
          </div>
          {passError && <p className="mt-1 text-[12px] text-rose-600">{passError}</p>}
        </div>
        <div className="flex justify-end gap-2 pt-2 border-t border-slate-100">
          <Button type="button" variant="outline" size="md" onClick={handleClose} disabled={submitting}>
            Hủy
          </Button>
          <Button type="submit" variant="primary" size="md" loading={submitting}>
            Gửi email xác nhận
          </Button>
        </div>
      </form>
    </Modal>
  );
}
