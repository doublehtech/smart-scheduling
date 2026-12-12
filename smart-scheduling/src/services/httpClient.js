import axios from "axios";

const httpClient = axios.create({
  baseURL: import.meta.env?.VITE_API_URL || "http://localhost:8000/api",
});

// Gắn JWT vào mỗi request (ưu tiên sessionStorage của tab hiện tại)
httpClient.interceptors.request.use((config) => {
  const token =
    (typeof sessionStorage !== "undefined" && sessionStorage.getItem("token")) ||
    (typeof localStorage !== "undefined" && localStorage.getItem("token"));
  if (token) config.headers.Authorization = `Bearer ${token}`;
  return config;
});

// Hết hạn token -> về trang đăng nhập (không chuyển hướng nếu đang ở route đăng nhập)
httpClient.interceptors.response.use(
  (res) => res,
  (err) => {
    if (err.response?.status === 401) {
      const isLoginRequest = err.config?.url?.includes("/login");
      if (!isLoginRequest) {
        const sentToken = String(err.config?.headers?.Authorization || "").replace(/^Bearer\s+/i, "");
        if (typeof sessionStorage !== "undefined" && sessionStorage.getItem("token") === sentToken) {
          sessionStorage.removeItem("token");
          sessionStorage.removeItem("user");
        }
        // Chỉ xóa localStorage nếu token hết hạn chính là token đang lưu ở đó
        if (typeof localStorage !== "undefined" && localStorage.getItem("token") === sentToken) {
          localStorage.removeItem("token");
          localStorage.removeItem("user");
        }
        if (typeof window !== "undefined" && window.location.pathname !== "/login") {
          window.location.href =
            err.response?.data?.code === "SESSION_REPLACED" ? "/login?replaced=1" : "/login?expired=1";
        }
      }
    }
    return Promise.reject(err);
  }
);

export default httpClient;

/** Chuyển đường dẫn tương đối của Backend (vd: /api/avatars/x.jpg) thành URL tuyệt đối để dùng trong <img> */
export function resolveAssetUrl(url) {
  if (!url || typeof url !== "string") return "";
  if (/^(https?:|blob:|data:)/i.test(url)) return url;
  try {
    const origin = new URL(httpClient.defaults.baseURL, window.location.origin).origin;
    return origin + (url.startsWith("/") ? url : "/" + url);
  } catch {
    return url;
  }
}
