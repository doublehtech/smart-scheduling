// =============================================================================
// File: src/services/assistantService.js
// US31 - Dịch vụ Trợ lý AI hội thoại (Manager)
// =============================================================================

import httpClient from "./httpClient";

export const IS_MOCK = false;
export const TIMEOUT_MS = 20000;

export const ROUTES = {
  dashboard: "/manager/dashboard",
  schedule: "/manager/schedule",
  openShifts: "/manager/open-shifts",
  leave: "/manager/leave",
  attendance: "/manager/attendance",
  hours: "/manager/work-hours",
  payroll: "/manager/payroll",
  reports: "/manager/reports",
};

export class AssistantError extends Error {
  constructor(code) {
    super(code);
    this.code = code;
  }
}

const blockText = (b) =>
  b.type === "text" ? b.text
  : b.type === "list" ? (b.items || []).join("; ")
  : b.type === "insight" ? `${b.title ?? "Nhận xét"}: ${b.text}`
  : b.type === "stats" || b.type === "bars" ? (b.items || []).map((i) => `${i.label} ${i.display ?? i.value}`).join(", ")
  : "";
export const blocksToText = (blocks = []) => blocks.map(blockText).filter(Boolean).join(" ");

export async function askAssistant(question, history = []) {
  try {
    const res = await httpClient.post("/manager/assistant/chat", { question, history });
    if (res.data?.success) {
      return {
        text: res.data.text || "",
        blocks: res.data.blocks || [],
        suggestions: res.data.suggestions || [],
      };
    }
    throw new AssistantError(res.data?.message || "server_error");
  } catch (err) {
    if (err instanceof AssistantError) {
      throw err;
    }
    if (err.code === "ECONNABORTED" || err.message?.includes("timeout")) {
      throw new AssistantError("timeout");
    }
    if (err.response?.status === 429) {
      throw new AssistantError("rate_limit");
    }
    const message = err.response?.data?.message || err.message || "server_error";
    throw new AssistantError(message);
  }
}

export default {
  IS_MOCK,
  ROUTES,
  AssistantError,
  blocksToText,
  askAssistant,
};
