import { useEffect, useMemo, useState } from "react";
import {
  STANDARD_ROLES,
  ensureRoleTagsLoaded,
  getRoleVersion,
  subscribeRoleTags,
} from "../services/shiftConfigService";

/**
 * Danh sách vai trò dùng chung (luôn mới nhất).
 * Tự tải từ Backend và tự cập nhật khi vai trò được thêm / sửa / xóa ở bất kỳ trang nào.
 */
export function useRoleTags() {
  const [version, setVersion] = useState(getRoleVersion());
  useEffect(() => {
    const unsub = subscribeRoleTags(() => setVersion(getRoleVersion()));
    ensureRoleTagsLoaded();
    return unsub;
  }, []);
  // eslint-disable-next-line react-hooks/exhaustive-deps
  return useMemo(() => [...STANDARD_ROLES], [version]);
}

export default useRoleTags;
