// Chạy backend Laravel với NHIỀU tiến trình PHP trên Windows (thay cho "php artisan serve").
//
// Vì sao cần: "php artisan serve" chỉ có 1 tiến trình, xử lý từng request một. Một câu hỏi Trợ lý AI
// (10-60 giây) sẽ chặn toàn bộ request khác. Trên Windows không dùng được PHP_CLI_SERVER_WORKERS
// (PHP báo "forking is not supported on this platform").
//
// Script này bật N tiến trình "php -S" ở cổng nội bộ (8101, 8102, ...) và mở cổng chung (mặc định 8000),
// chuyển mỗi request tới tiến trình đang rảnh nhất. Tiến trình nào bị tắt sẽ tự khởi động lại.
//
// Cách chạy:   node serve-multi.mjs            (hoặc bấm đúp chay-backend.bat)
// Tùy chọn:    PORT=8000  WORKERS=6  PHP_BINARY=C:\php83\php.exe  WORKER_BASE_PORT=8101

import http from "node:http";
import { spawn } from "node:child_process";
import { existsSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";

const ROOT = dirname(fileURLToPath(import.meta.url));
const PUBLIC_DIR = join(ROOT, "public");
const ROUTER = join(ROOT, "vendor", "laravel", "framework", "src", "Illuminate", "Foundation", "resources", "server.php");

const PORT = Number(process.env.PORT || 8000);
const HOST = process.env.HOST || "127.0.0.1";
const WORKERS = Math.max(1, Number(process.env.WORKERS || 6));
const BASE_PORT = Number(process.env.WORKER_BASE_PORT || 8101);
const PHP = process.env.PHP_BINARY || (existsSync("C:\\php83\\php.exe") ? "C:\\php83\\php.exe" : "php");

if (!existsSync(ROUTER)) {
  console.error("Không tìm thấy vendor/. Hãy chạy 'composer install' trước.");
  process.exit(1);
}

const workers = Array.from({ length: WORKERS }, (_, i) => ({ port: BASE_PORT + i, inflight: 0, proc: null, alive: false }));
let shuttingDown = false;

function startWorker(w) {
  const proc = spawn(PHP, ["-S", `127.0.0.1:${w.port}`, ROUTER], {
    cwd: PUBLIC_DIR,
    env: { ...process.env, PHP_CLI_SERVER_WORKERS: "1" },
    stdio: ["ignore", "ignore", "pipe"],
    windowsHide: true,
  });
  w.proc = proc;
  w.alive = true;
  // php -S ghi log truy cập ra stderr: chỉ in dòng lỗi
  proc.stderr.on("data", (buf) => {
    for (const line of buf.toString().split(/\r?\n/)) {
      if (/(Fatal|Warning|Error|Failed)/i.test(line)) console.error(`[php:${w.port}] ${line}`);
    }
  });
  proc.on("exit", (code) => {
    w.alive = false;
    if (shuttingDown) return;
    console.error(`[php:${w.port}] dừng (mã ${code}), khởi động lại sau 1 giây...`);
    setTimeout(() => startWorker(w), 1000);
  });
}

function pickWorker() {
  let best = null;
  for (const w of workers) {
    if (!w.alive) continue;
    if (!best || w.inflight < best.inflight) best = w;
  }
  return best;
}

const server = http.createServer((req, res) => {
  const w = pickWorker();
  if (!w) {
    res.writeHead(503, { "content-type": "application/json" });
    res.end(JSON.stringify({ status: false, message: "Backend đang khởi động, vui lòng thử lại." }));
    return;
  }
  w.inflight++;
  let released = false;
  const release = () => {
    if (!released) {
      released = true;
      w.inflight--;
    }
  };

  const headers = { ...req.headers };
  const clientIp = req.socket.remoteAddress || "";
  headers["x-forwarded-for"] = headers["x-forwarded-for"] ? `${headers["x-forwarded-for"]}, ${clientIp}` : clientIp;

  const upstream = http.request(
    { host: "127.0.0.1", port: w.port, method: req.method, path: req.url, headers },
    (up) => {
      res.writeHead(up.statusCode || 502, up.headers);
      up.pipe(res);
      up.on("end", release);
      up.on("error", release);
    }
  );
  upstream.on("error", (err) => {
    release();
    if (!res.headersSent) {
      res.writeHead(502, { "content-type": "application/json" });
      res.end(JSON.stringify({ status: false, message: "Không kết nối được tiến trình PHP: " + err.message }));
    } else {
      res.destroy();
    }
  });
  res.on("close", release);
  req.pipe(upstream);
});

server.on("error", (err) => {
  console.error(err.code === "EADDRINUSE" ? `Cổng ${PORT} đang bị chiếm. Tắt tiến trình đang giữ cổng hoặc đặt PORT khác.` : err);
  shutdown(1);
});

function shutdown(code = 0) {
  shuttingDown = true;
  for (const w of workers) w.proc?.kill();
  server.close();
  setTimeout(() => process.exit(code), 300);
}
process.on("SIGINT", () => shutdown(0));
process.on("SIGTERM", () => shutdown(0));

workers.forEach(startWorker);
server.listen(PORT, HOST, () => {
  console.log(`Backend Laravel: http://${HOST === "0.0.0.0" ? "localhost" : HOST}:${PORT}  (${WORKERS} tiến trình PHP, ${PHP})`);
  console.log("Nhấn Ctrl+C để dừng.");
});
