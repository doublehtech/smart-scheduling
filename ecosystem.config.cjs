// PM2 process list — Smart Scheduling (Windows VPS, không Docker).
// Tên process đều có prefix "ss-" để không đụng app Klear.
//
// Lần đầu:
//   cd C:\smart-scheduling
//   pm2 start ecosystem.config.cjs
//   pm2 save
//
// Deploy lại:
//   powershell -ExecutionPolicy Bypass -File .\scripts\deploy-vps.ps1
//   (script tự pm2 reload)

const path = require("path");

const ROOT = __dirname;
const PHP = process.env.PHP_BINARY || "C:\\tools\\php83\\php.exe";
const WEB_PORT = process.env.WEB_PORT || "8081";
const BACKEND_URL = process.env.BACKEND_URL || "http://127.0.0.1:8000";

const fs = require("fs");
const schedulingPython = path.join(ROOT, "scheduling-service", "venv", "Scripts", "python.exe");
const aiPythonCandidates = [
  path.join(ROOT, "ai-service", ".venv", "Scripts", "python.exe"),
  path.join(ROOT, "ai-service", "venv", "Scripts", "python.exe"),
];
const aiPython = aiPythonCandidates.find((p) => fs.existsSync(p)) || aiPythonCandidates[0];

module.exports = {
  apps: [
    {
      name: "ss-backend",
      cwd: path.join(ROOT, "Be_tao_lich"),
      script: "serve-multi.mjs",
      interpreter: "node",
      env: {
        PORT: "8000",
        HOST: "127.0.0.1",
        WORKERS: "6",
        PHP_BINARY: PHP,
      },
      max_memory_restart: "512M",
    },
    {
      name: "ss-queue",
      cwd: path.join(ROOT, "Be_tao_lich"),
      script: PHP,
      args: "artisan queue:work --tries=3 --sleep=3 --timeout=90",
      interpreter: "none",
      autorestart: true,
      max_memory_restart: "256M",
    },
    {
      name: "ss-scheduler",
      cwd: path.join(ROOT, "Be_tao_lich"),
      script: PHP,
      args: "artisan schedule:work",
      interpreter: "none",
      autorestart: true,
      max_memory_restart: "128M",
    },
    {
      name: "ss-scheduling",
      cwd: path.join(ROOT, "scheduling-service"),
      script: "main.py",
      interpreter: schedulingPython,
      autorestart: true,
      max_memory_restart: "512M",
    },
    {
      name: "ss-ai",
      cwd: path.join(ROOT, "ai-service"),
      script: aiPython,
      args: "-m app.main",
      interpreter: "none",
      autorestart: true,
      max_memory_restart: "256M",
      env: {
        AI_HOST: "127.0.0.1",
        AI_PORT: "8003",
      },
    },
    {
      name: "ss-web",
      cwd: ROOT,
      script: path.join("scripts", "serve-web.mjs"),
      interpreter: "node",
      env: {
        WEB_PORT,
        WEB_HOST: "0.0.0.0",
        BACKEND_URL,
      },
      max_memory_restart: "256M",
    },
  ],
};
