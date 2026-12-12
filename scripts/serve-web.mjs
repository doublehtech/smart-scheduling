// Gateway web cho VPS Windows (không Docker):
// - Serve React build (smart-scheduling/dist)
// - Proxy /api và /storage sang Laravel (serve-multi)
// Chạy qua PM2: xem ecosystem.config.cjs

import http from "node:http";
import { createReadStream, existsSync, statSync } from "node:fs";
import { extname, join, normalize, sep } from "node:path";
import { fileURLToPath } from "node:url";
import { dirname } from "node:path";

const ROOT = dirname(fileURLToPath(import.meta.url));
const REPO = join(ROOT, "..");
const DIST = process.env.DIST_DIR || join(REPO, "smart-scheduling", "dist");
const PORT = Number(process.env.WEB_PORT || 8088);
const HOST = process.env.WEB_HOST || "0.0.0.0";
const BACKEND = (process.env.BACKEND_URL || "http://127.0.0.1:8000").replace(/\/$/, "");

const MIME = {
  ".html": "text/html; charset=utf-8",
  ".js": "application/javascript; charset=utf-8",
  ".css": "text/css; charset=utf-8",
  ".json": "application/json; charset=utf-8",
  ".svg": "image/svg+xml",
  ".png": "image/png",
  ".jpg": "image/jpeg",
  ".jpeg": "image/jpeg",
  ".webp": "image/webp",
  ".ico": "image/x-icon",
  ".woff": "font/woff",
  ".woff2": "font/woff2",
  ".map": "application/json",
};

if (!existsSync(DIST)) {
  console.error(`Không thấy dist: ${DIST}\nChạy: cd smart-scheduling && npm ci && npm run build`);
  process.exit(1);
}

function safeJoin(root, reqPath) {
  const decoded = decodeURIComponent(reqPath.split("?")[0]);
  const cleaned = decoded.replace(/^\/+/, "").replace(/\0/g, "");
  const full = normalize(join(root, cleaned));
  if (!full.startsWith(normalize(root) + sep) && full !== normalize(root)) return null;
  return full;
}

function sendFile(res, filePath) {
  const st = statSync(filePath);
  if (!st.isFile()) return false;
  const type = MIME[extname(filePath).toLowerCase()] || "application/octet-stream";
  res.writeHead(200, { "Content-Type": type, "Content-Length": st.size });
  createReadStream(filePath).pipe(res);
  return true;
}

function proxy(req, res) {
  const target = new URL(req.url, BACKEND);
  const headers = { ...req.headers, host: target.host };
  delete headers["content-length"]; // để Node tự tính nếu body stream

  const upstream = http.request(
    {
      protocol: target.protocol,
      hostname: target.hostname,
      port: target.port,
      path: target.pathname + target.search,
      method: req.method,
      headers,
      timeout: 120_000,
    },
    (up) => {
      res.writeHead(up.statusCode || 502, up.headers);
      up.pipe(res);
    }
  );

  upstream.on("timeout", () => {
    upstream.destroy();
    if (!res.headersSent) res.writeHead(504);
    res.end("Gateway Timeout");
  });
  upstream.on("error", (err) => {
    console.error("[proxy]", err.message);
    if (!res.headersSent) res.writeHead(502);
    res.end("Bad Gateway");
  });

  req.pipe(upstream);
}

const server = http.createServer((req, res) => {
  const url = req.url || "/";
  if (url.startsWith("/api") || url.startsWith("/storage")) {
    return proxy(req, res);
  }

  let filePath = safeJoin(DIST, url === "/" ? "index.html" : url);
  if (filePath && existsSync(filePath) && statSync(filePath).isFile()) {
    return void sendFile(res, filePath);
  }

  // SPA fallback
  const index = join(DIST, "index.html");
  if (existsSync(index)) return void sendFile(res, index);

  res.writeHead(404);
  res.end("Not Found");
});

server.listen(PORT, HOST, () => {
  console.log(`ss-web listening http://${HOST}:${PORT} -> dist=${DIST} backend=${BACKEND}`);
});
