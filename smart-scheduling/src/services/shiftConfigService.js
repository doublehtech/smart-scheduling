// =============================================================================
// File: src/services/shiftConfigService.js
// Tầng: Dịch Vụ Cấu Hình Ca (Shift Config Service) - Kết nối Backend Laravel thực tế
// =============================================================================

import httpClient from "./httpClient";

// Danh mục vai trò mặc định dự phòng toàn hệ thống
export const STANDARD_ROLES = ["Phục vụ", "Pha chế", "Thu ngân"];

// Kho vai trò dùng chung: mọi trang đọc từ đây, khi thêm/sửa/xóa vai trò thì tất cả trang tự cập nhật.
// Mảng STANDARD_ROLES được cập nhật tại chỗ để các nơi đang giữ tham chiếu vẫn thấy dữ liệu mới.
const roleListeners = new Set();
let roleVersion = 0;
let roleLoadPromise = null;
const NON_SCHEDULABLE_ROLES = new Set(["quản lý"]);

export const subscribeRoleTags = (cb) => {
  roleListeners.add(cb);
  return () => roleListeners.delete(cb);
};
export const getRoleVersion = () => roleVersion;

export function setSharedRoleTags(list) {
  if (!Array.isArray(list)) return;
  const clean = [...new Set(list.map((r) => String(r || "").trim()).filter((r) => r && !NON_SCHEDULABLE_ROLES.has(r.toLowerCase())))];
  if (clean.length === 0) return;
  STANDARD_ROLES.splice(0, STANDARD_ROLES.length, ...clean);
  roleVersion += 1;
  roleListeners.forEach((fn) => {
    try {
      fn();
    } catch (e) {
      console.error(e);
    }
  });
}

/** Nạp danh mục vai trò từ Backend (1 lần, hoặc force=true để nạp lại) */
export function ensureRoleTagsLoaded(force = false) {
  if (!roleLoadPromise || force) {
    roleLoadPromise = httpClient
      .get("/role-tags")
      .then((res) => {
        if (Array.isArray(res.data?.roles)) setSharedRoleTags(res.data.roles);
        else if (Array.isArray(res.data?.data)) setSharedRoleTags(res.data.data.map((r) => r.name || r.ten_role || r));
      })
      .catch(() => {
        roleLoadPromise = null;
      });
  }
  return roleLoadPromise;
}

const publishRoles = (list) => {
  setSharedRoleTags(list);
  return list;
};

/**
 * 1. Lấy dữ liệu cấu hình tổng hợp: Ca mẫu + 11 Ràng buộc + Cấu hình chung + Role_Tags
 * Endpoint: GET /api/shift-config
 */
export const getShiftConfig = async () => {
  const res = await httpClient.get("/shift-config");
  return res.data?.data || res.data;
};

/**
 * 2. Lưu dữ liệu cấu hình tổng hợp
 * Endpoint: PUT /api/shift-config
 */
export const saveShiftConfig = async (payload) => {
  const res = await httpClient.put("/shift-config", payload);
  return res.data?.data || res.data;
};

/**
 * 3. Lấy danh mục vai trò (Role_Tag)
 * Endpoint: GET /api/role-tags
 */
export const getRoleTags = async () => {
  const res = await httpClient.get("/role-tags");
  if (Array.isArray(res.data?.roles)) {
    return publishRoles(res.data.roles);
  }
  if (Array.isArray(res.data?.data)) {
    return publishRoles(res.data.data.map((r) => r.name || r.ten_role || r));
  }
  return STANDARD_ROLES;
};

/**
 * Danh mục vai trò đầy đủ (kể cả vai trò đang tắt) cho trang quản lý vai trò:
 * [{ id, name, active, holder_count }]
 * Endpoint: GET /api/role-tags?all=1
 */
export const getRoleCatalog = async () => {
  const res = await httpClient.get("/role-tags", { params: { all: 1 } });
  return Array.isArray(res.data?.data) ? res.data.data : [];
};

/**
 * Bật / tắt vai trò. Tắt: không còn hiện ở các nơi tạo / gán vai trò; người đang giữ vẫn giữ nguyên.
 * Endpoint: PATCH /api/role-tags/{id}/status
 */
export const setRoleTagActive = async (id, active) => {
  const res = await httpClient.patch(`/role-tags/${id}/status`, { active });
  // Cập nhật danh sách vai trò dùng chung (chỉ vai trò đang bật) cho mọi ô chọn trong ứng dụng
  if (Array.isArray(res.data?.roles)) publishRoles(res.data.roles);
  return {
    catalog: Array.isArray(res.data?.data) ? res.data.data : [],
    message: res.data?.message || "",
  };
};

/**
 * 4. Thêm vai trò mới
 * Endpoint: POST /api/role-tags
 */
export const addRoleTag = async (roleName) => {
  const res = await httpClient.post("/role-tags", { name: roleName });
  if (Array.isArray(res.data?.roles)) {
    return publishRoles(res.data.roles);
  }
  if (Array.isArray(res.data?.data)) {
    return publishRoles(res.data.data.map((r) => r.name || r.ten_role || r));
  }
  return [];
};

/**
 * 5. Cập nhật tên vai trò
 * Endpoint: PUT /api/role-tags
 */
export const updateRoleTag = async (oldRole, newRole) => {
  const res = await httpClient.put("/role-tags", { oldRole, newRole });
  if (Array.isArray(res.data?.roles)) {
    return publishRoles(res.data.roles);
  }
  if (Array.isArray(res.data?.data)) {
    return publishRoles(res.data.data.map((r) => r.name || r.ten_role || r));
  }
  return [];
};

/**
 * 6. Xóa vai trò (có kiểm tra khóa ngoại nhân viên và nhu cầu ca)
 * Endpoint: DELETE /api/role-tags
 */
export const deleteRoleTag = async (roleName, id = null) => {
  const url = id != null ? `/role-tags/${id}` : "/role-tags";
  const res = await httpClient.delete(url, id != null ? undefined : { params: { roleName } });
  if (Array.isArray(res.data?.roles)) {
    return publishRoles(res.data.roles);
  }
  if (Array.isArray(res.data?.data)) {
    return publishRoles(res.data.data.map((r) => r.name || r.ten_role || r));
  }
  return [];
};

/**
 * 7. Xóa ca mẫu độc lập theo ID (kiểm tra an toàn dữ liệu lịch sử)
 * Endpoint: DELETE /api/shifts/{id}
 */
export const deleteShift = async (shiftId) => {
  const res = await httpClient.delete(`/shifts/${shiftId}`);
  return res.data;
};

/**
 * 8. Tạm dừng ca mẫu
 * Endpoint: PATCH /api/shifts/{id}/status
 */
export const pauseShift = async (shiftId) => {
  const res = await httpClient.patch(`/shifts/${shiftId}/status`, { status: "PAUSED" });
  return res.data;
};

export default {
  getShiftConfig,
  saveShiftConfig,
  getRoleTags,
  addRoleTag,
  updateRoleTag,
  deleteRoleTag,
  deleteShift,
  pauseShift,
  STANDARD_ROLES,
};
