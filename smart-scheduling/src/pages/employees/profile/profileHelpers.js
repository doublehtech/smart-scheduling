/** FILE NÀY LÀM GÌ: Hàm hỗ trợ chuẩn hóa và kiểm tra dữ liệu hồ sơ nhân viên | Loại: Giao diện Staff | US: US07 */

import { resolveAssetUrl } from "../../../services/httpClient";

export const MAX_AVATAR_SIZE = 2 * 1024 * 1024; // 2 MB

const SYSTEM_RBAC_ROLES = new Set(["staff", "manager", "admin", "employee"]);

export function normalizeProfile(source, user) {
  const s = source?.profile ?? source?.user ?? source?.data ?? source ?? {};
  const avatar = s.avatar_url ?? s.avatarUrl ?? s.avatar ?? user?.avatar_url ?? user?.avatarUrl ?? "";

  // 1. Phân biệt rõ: Role_Tag (vị trí công việc: Phục vụ, Pha chế, Thu ngân) với vai trò hệ thống RBAC (staff)
  const candidateRoles = [];
  if (Array.isArray(s.roles) && s.roles.length > 0) {
    candidateRoles.push(...s.roles);
  }
  if (s.role_tag || s.roleTag || s.role_name || s.position) {
    candidateRoles.push(s.role_tag || s.roleTag || s.role_name || s.position);
  }
  if (Array.isArray(s.roleTags) && s.roleTags.length > 0) {
    candidateRoles.push(...s.roleTags);
  }
  if (user?.roleTag || user?.role_tag || user?.role_name) {
    candidateRoles.push(user.roleTag || user.role_tag || user.role_name);
  }

  // Lọc bỏ triệt để các nhãn RBAC hệ thống: staff, manager, admin
  const validRoles = candidateRoles
    .map((r) => (typeof r === "object" && r?.ten_role ? r.ten_role : String(r || "").trim()))
    .filter((r) => r && !SYSTEM_RBAC_ROLES.has(r.toLowerCase()));

  const roles = validRoles.length > 0 ? Array.from(new Set(validRoles)) : ["Chưa cập nhật"];
  const roleTag = roles[0];

  // 2. Chuẩn hóa Loại hợp đồng: Toàn thời gian / Bán thời gian / Chưa cập nhật
  const rawContract =
    s.contract_type ??
    s.contractType ??
    s.loai_hop_dong ??
    user?.contract_type ??
    user?.contractType ??
    user?.loai_hop_dong;

  let contractType = "Chưa cập nhật";
  if (rawContract) {
    const uc = String(rawContract).trim().toUpperCase();
    if (uc === "PART_TIME" || uc === "BAN_THOI_GIAN" || uc === "BÁN THỜI GIAN") {
      contractType = "Bán thời gian";
    } else if (uc === "FULL_TIME" || uc === "TOAN_THOI_GIAN" || uc === "TOÀN THỜI GIAN") {
      contractType = "Toàn thời gian";
    } else {
      contractType = String(rawContract).trim();
    }
  }

  const employeeCode =
    s.employee_id ??
    s.employeeId ??
    s.ma_nhan_vien ??
    s.code ??
    user?.employeeId ??
    user?.employeeCode ??
    user?.ma_nhan_vien ??
    (s.id && String(s.id).startsWith("NV") ? s.id : "Chưa cập nhật");

  const fullName =
    s.full_name ??
    s.fullName ??
    s.ho_ten ??
    s.name ??
    user?.full_name ??
    user?.fullName ??
    user?.ho_ten ??
    user?.name ??
    "Chưa cập nhật";

  const email = s.email ?? user?.email ?? "Chưa cập nhật";
  const phone = s.phone ?? s.so_dien_thoai ?? s.phone_number ?? s.mobile ?? user?.phone ?? user?.so_dien_thoai ?? "";
  const address = s.address ?? s.dia_chi ?? s.home_address ?? user?.address ?? user?.dia_chi ?? "";

  return {
    id: employeeCode,
    employeeId: employeeCode,
    fullName,
    email,
    phone,
    address,
    contractType,
    roles,
    roleTag,
    avatarUrl: resolveAssetUrl(typeof avatar === "string" ? avatar : avatar?.url ?? ""),
  };
}

export function validateVietnamesePhone(raw) {
  const clean = String(raw || "").replace(/[\s().-]/g, "");
  if (!clean) return { valid: false, error: "Vui lòng nhập số điện thoại." };
  if (!/^(?:0|\+84)(?:3|5|7|8|9)\d{8}$/.test(clean)) {
    return { valid: false, error: "Số điện thoại không hợp lệ (10 số Việt Nam, ví dụ: 0912345678)." };
  }
  return { valid: true, value: clean.startsWith("+84") ? "0" + clean.slice(3) : clean };
}
