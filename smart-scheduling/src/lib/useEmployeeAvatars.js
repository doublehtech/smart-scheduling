import { useCallback, useEffect, useState } from "react";
import { list as listEmployees, subscribeEmployees } from "../services/employeeService";

// Kho ảnh đại diện nhân viên dùng chung (tải 1 lần từ danh sách nhân viên, chỉ quản lý có quyền)
let byCode = new Map();
let byName = new Map();
let loadPromise = null;
let version = 0;
const listeners = new Set();

const norm = (s) => String(s || "").trim().toLowerCase();

function load(force = false) {
  if (!loadPromise || force) {
    loadPromise = listEmployees()
      .then((rows) => {
        const c = new Map();
        const n = new Map();
        (rows || []).forEach((e) => {
          const url = e.avatar || e.hinh_anh || "";
          if (!url) return;
          if (e.id) c.set(String(e.id).toUpperCase(), url);
          if (e.name) n.set(norm(e.name), url);
        });
        byCode = c;
        byName = n;
        version += 1;
        listeners.forEach((fn) => fn());
      })
      .catch(() => {
        loadPromise = null; // lỗi quyền hoặc mạng: thử lại lần sau
      });
  }
  return loadPromise;
}

/**
 * Trả về hàm avatarOf({ id, employeeId, name }) -> đường dẫn ảnh ("" nếu nhân viên chưa có ảnh).
 * Tự cập nhật khi nhân viên đổi ảnh đại diện.
 */
export function useEmployeeAvatars() {
  const [, setTick] = useState(version);
  useEffect(() => {
    const fn = () => setTick(version);
    listeners.add(fn);
    const unsub = subscribeEmployees?.(() => load(true));
    load();
    return () => {
      listeners.delete(fn);
      if (typeof unsub === "function") unsub();
    };
  }, []);

  return useCallback((emp) => {
    if (!emp) return "";
    const direct = emp.avatar || emp.avatarUrl || emp.hinh_anh;
    if (direct) return direct;
    const code = emp.id || emp.employeeId || emp.employee_id || emp.ma_nhan_vien;
    return (code && byCode.get(String(code).toUpperCase())) || byName.get(norm(emp.name || emp.employeeName)) || "";
  }, []);
}

export default useEmployeeAvatars;
