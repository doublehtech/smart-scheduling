/**
 * Tầng: Trang quản lý (Manager / Assistant)
 * Chức năng: Trợ lý AI hội thoại (US31)
 * Quy tắc: Dùng chung PageCard (tiêu đề h1 + nút hành động ở hàng 1, mô tả ở hàng 2)
 */

import { useEffect, useRef, useState } from "react";
import { Plus, Send, Sparkles } from "lucide-react";
import { Button } from "../../../components/FormKit";
import { PageCard } from "../../../components/PageKit";
import { askAssistant, blocksToText, IS_MOCK } from "../../../services/assistantService";
import MessageBubble, { Typing } from "./MessageBubble";
import HistoryCard from "./HistoryCard";
import SuggestedQuestions from "./SuggestedQuestions";
import TipCard from "./TipCard";

const WELCOME = [
  "Tóm tắt tình hình tuần này",
  "Đánh giá nhân viên trong 7 ngày qua",
  "Ai đi trễ nhiều nhất tuần này?",
  "Nhân viên nào có ca chưa hoàn thành?",
  "Tổng hợp giờ làm thực tế trong tuần",
  "Những ca nào đang thiếu người?",
];

const CHIPS = [
  "Tóm tắt tuần này",
  "Đánh giá nhân viên 7 ngày",
  "Ai nghỉ tuần này?",
  "Ai đi trễ tuần này?",
  "Ca nào đang thiếu người?",
];

const uid = () => Math.random().toString(36).slice(2);

const STORAGE_KEY = "assistant_conversations_v1";
const MAX_CONVERSATIONS = 30;
const loadConversations = () => {
  try {
    return JSON.parse(localStorage.getItem(STORAGE_KEY)) ?? [];
  } catch {
    return [];
  }
};

const toHistory = (msgs) =>
  msgs
    .filter((m) => m.role === "user" || m.role === "assistant")
    .slice(-6)
    .map((m) => ({ role: m.role, text: m.role === "user" ? m.text : blocksToText(m.blocks) }));

export default function AssistantPage() {
  const [messages, setMessages] = useState([]);
  const [input, setInput] = useState("");
  const [loading, setLoading] = useState(false);
  const [conversations, setConversations] = useState(loadConversations);
  const [activeId, setActiveId] = useState(null);
  const scrollRef = useRef(null);
  const requestId = useRef(0);
  const prevMsgCount = useRef(0);

  // Chỉ cuộn mượt xuống đáy khi có tin nhắn mới hoặc vừa gửi câu hỏi
  useEffect(() => {
    const el = scrollRef.current;
    if (!el) return;

    if (messages.length > prevMsgCount.current || loading) {
      el.scrollTo({ top: el.scrollHeight, behavior: "smooth" });
    }
    prevMsgCount.current = messages.length;
  }, [messages, loading]);

  useEffect(() => {
    if (messages.length === 0 || !activeId) return;
    setConversations((prev) => {
      const old = prev.find((c) => c.id === activeId);
      if (old?.messages === messages) return prev;
      const title = messages.find((m) => m.role === "user")?.text.slice(0, 40) ?? "Cuộc trò chuyện";
      const updated = { id: activeId, title, updatedAt: Date.now(), messages };
      return [updated, ...prev.filter((c) => c.id !== activeId)].slice(0, MAX_CONVERSATIONS);
    });
  }, [messages, activeId]);

  useEffect(() => {
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(conversations));
    } catch {
      /* Bỏ qua lỗi bộ nhớ trình duyệt đầy */
    }
  }, [conversations]);

  const run = async (question, history) => {
    const id = ++requestId.current;
    setLoading(true);
    try {
      const answer = await askAssistant(question, history);
      if (id === requestId.current) setMessages((m) => [...m, { id: uid(), role: "assistant", ...answer }]);
    } catch (err) {
      if (id === requestId.current) setMessages((m) => [...m, { id: uid(), role: "error", code: err.code, question }]);
    } finally {
      if (id === requestId.current) setLoading(false);
    }
  };

  const send = (text = input) => {
    const question = text.trim();
    if (!question || loading) return;
    const history = toHistory(messages);
    if (!activeId) setActiveId(uid());
    setMessages((m) => [...m, { id: uid(), role: "user", text: question }]);
    setInput("");
    run(question, history);
  };

  const retry = (errorMsg) => {
    if (loading) return;
    const idx = messages.findIndex((m) => m.id === errorMsg.id);
    setMessages(messages.slice(0, idx));
    run(errorMsg.question, toHistory(messages.slice(0, idx - 1)));
  };

  const newChat = () => {
    requestId.current++;
    setActiveId(null);
    setMessages([]);
    setInput("");
    setLoading(false);
    prevMsgCount.current = 0;
  };

  const openConversation = (c) => {
    if (loading) return;
    setMessages(c.messages);
    setActiveId(c.id);
    setInput("");
    prevMsgCount.current = c.messages.length;
  };

  const deleteConversation = (id) => {
    setConversations((prev) => prev.filter((c) => c.id !== id));
    if (id === activeId) newChat();
  };

  return (
    <PageCard
      icon="bot"
      breadcrumb={["Trợ lý", "Trợ lý AI"]}
      title={
        <span className="flex items-center gap-3">
          Trợ lý AI
          {IS_MOCK && (
            <span className="rounded-full bg-amber-100 px-2.5 py-0.5 text-[12px] font-medium text-amber-800">
              Dữ liệu mẫu
            </span>
          )}
        </span>
      }
      subtitle="Trợ lý AI hỗ trợ Manager tra cứu và phân tích dữ liệu nhân viên, lịch làm việc, ca trực, nghỉ phép, chấm công và hoạt động vận hành."
      actions={
        <Button type="button" variant="outline" size="lg" onClick={newChat} icon={<Plus size={16} />}>
          Cuộc trò chuyện mới
        </Button>
      }
      contentClassName="p-0 overflow-hidden"
    >
      <div className="grid grid-cols-1 lg:grid-cols-[1fr_360px] h-[calc(100vh-215px)] min-h-[620px] max-h-[880px] overflow-hidden rounded-2xl border border-slate-200/90 bg-white shadow-2xs">
        {/* KHUNG CHAT BÊN TRÁI: CỐ ĐỊNH CHIỀU CAO, CHỈ VÙNG TIN NHẮN ĐƯỢC CUỘN */}
        <section className="flex flex-col h-full min-h-0 overflow-hidden bg-slate-100">
          {/* VÙNG CUỘN DUY NHẤT: TIN NHẮN */}
          <div ref={scrollRef} className="flex-1 min-h-0 space-y-4 overflow-y-auto overflow-x-hidden px-5 py-5 scroll-smooth">
            {messages.length === 0 ? (
              <div className="mx-auto flex h-full max-w-xl flex-col items-center justify-center text-center py-6">
                <span className="grid h-16 w-16 place-items-center rounded-2xl bg-slate-900 text-white shadow-sm">
                  <Sparkles size={28} />
                </span>
                <h2 className="mt-4 text-[18px] font-semibold text-slate-900">Xin chào, mình có thể giúp gì cho bạn?</h2>
                <p className="mt-1 text-[14px] text-slate-500">
                  Trợ lý hỗ trợ tra cứu lịch, chấm công, nghỉ phép và đánh giá vận hành từ dữ liệu thực tế của cửa hàng.
                </p>
                <div className="mt-6 grid w-full gap-2.5 sm:grid-cols-2">
                  {WELCOME.map((q) => (
                    <button
                      key={q}
                      type="button"
                      onClick={() => send(q)}
                      className="rounded-xl border border-slate-200 bg-white px-4 py-3 text-left text-[13.5px] font-medium text-slate-800 transition-colors hover:border-[#3F62C4]/40 hover:bg-[#EEF2FB] hover:text-[#3F62C4]"
                    >
                      {q}
                    </button>
                  ))}
                </div>
              </div>
            ) : (
              messages.map((m) => <MessageBubble key={m.id} message={m} onRetry={retry} onAsk={send} />)
            )}
            {loading && <Typing />}
          </div>

          {/* THANH NHẬP CÂU HỎI: LUÔN CỐ ĐỊNH Ở ĐÁY KHUNG CHAT */}
          <div className="shrink-0 px-4 pb-4 pt-2 bg-slate-100 border-t border-slate-200/70">
            {messages.length > 0 && (
              <div className="mb-2.5 flex flex-wrap justify-center gap-2">
                {CHIPS.map((chip) => (
                  <button
                    key={chip}
                    type="button"
                    disabled={loading}
                    onClick={() => send(chip)}
                    className="rounded-full border border-slate-200 bg-white px-3 py-1.5 text-[12px] font-medium text-slate-700 shadow-2xs transition-colors hover:border-[#3F62C4]/40 hover:bg-[#EEF2FB] hover:text-[#3F62C4] disabled:opacity-50"
                  >
                    {chip}
                  </button>
                ))}
              </div>
            )}
            <div className="rounded-2xl bg-gradient-to-r from-sky-300/70 via-white to-rose-300/70 p-[1.5px] shadow-sm">
              <div className="flex items-end gap-2 rounded-[14px] bg-white p-2">
                <textarea
                  rows={1}
                  maxLength={500}
                  value={input}
                  disabled={loading}
                  onChange={(e) => setInput(e.target.value)}
                  onKeyDown={(e) => {
                    if (e.key === "Enter" && !e.shiftKey) {
                      e.preventDefault();
                      send();
                    }
                  }}
                  placeholder="Nhập câu hỏi, ví dụ: Tóm tắt và đánh giá tình hình làm việc 7 ngày qua..."
                  aria-label="Câu hỏi cho Trợ lý AI"
                  className="max-h-32 min-h-9 flex-1 resize-none bg-transparent px-2 py-1.5 text-[14px] text-slate-900 outline-none placeholder:text-slate-400 disabled:opacity-60"
                />
                <button
                  type="button"
                  onClick={() => send()}
                  disabled={loading || !input.trim()}
                  className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-slate-900 px-3.5 text-[14px] font-medium text-white transition-colors hover:bg-slate-700 disabled:cursor-not-allowed disabled:opacity-40"
                >
                  <Send size={15} /> Gửi
                </button>
              </div>
            </div>
            <p className="mt-1.5 text-center text-[11.5px] text-slate-500">
              Dữ liệu được truy vấn trực tiếp từ dữ liệu thực tế của cửa hàng. Không gửi mật khẩu hoặc thông tin cá nhân nhạy cảm.
            </p>
            <p className="mt-0.5 text-center text-[11.5px] text-slate-500">
              AI có thể mắc lỗi. Câu trả lời chỉ mang tính tham khảo, hãy kiểm tra và xác thực kỹ trước khi ra quyết định. Quyết định cuối cùng thuộc về người thực hiện.
            </p>
          </div>
        </section>

        {/* CỘT PHẢI: LỊCH SỬ, CÂU HỎI GỢI Ý VÀ THẺ GỢI Ý (CỐ ĐỊNH, KHÔNG BỊ CUỘN THEO TIN NHẮN) */}
        <aside className="flex flex-col h-full min-h-0 overflow-hidden gap-4 border-t border-slate-200 bg-white p-5 lg:border-l lg:border-t-0">
          <HistoryCard
            conversations={conversations}
            activeId={activeId}
            disabled={loading}
            onOpen={openConversation}
            onDelete={deleteConversation}
          />
          <SuggestedQuestions disabled={loading} onAsk={send} />
          <TipCard disabled={loading} onAsk={send} />
        </aside>
      </div>
    </PageCard>
  );
}
