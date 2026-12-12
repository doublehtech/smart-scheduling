import { useCallback, useEffect, useRef, useState } from "react";
import { useLocation } from "react-router-dom";
import { ChevronDown, ChevronUp, Search, X } from "lucide-react";

/**
 * Thanh tìm kiếm kiểu Ctrl+F: tìm chữ trong nội dung trang đang xem,
 * tô sáng mọi kết quả, nhảy tới kết quả kế tiếp / trước đó.
 *  - Ctrl+F (Cmd+F): đưa con trỏ vào ô tìm kiếm
 *  - Enter / Shift+Enter: kết quả sau / trước
 *  - Esc: xóa và thoát
 * Dùng CSS Custom Highlight API nên không sửa DOM của React.
 */
const ROOT_SELECTOR = "#app-panel-scroll";
const HAS_HIGHLIGHT = typeof CSS !== "undefined" && "highlights" in CSS && typeof Highlight !== "undefined";

// Chuẩn hóa không phân biệt hoa/thường và dấu, GIỮ NGUYÊN độ dài chuỗi để ánh xạ vị trí
const fold = (str) =>
  Array.from(str, (c) => {
    if (c === "đ" || c === "Đ") return "d";
    const base = c.normalize("NFD")[0] || c;
    return base.toLowerCase();
  }).join("");

function collectRanges(root, query) {
  const needle = fold(query.trim());
  if (!root || !needle) return [];
  const ranges = [];
  const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
    acceptNode(node) {
      const el = node.parentElement;
      if (!el || /^(SCRIPT|STYLE|NOSCRIPT|TEXTAREA|OPTION)$/.test(el.tagName)) return NodeFilter.FILTER_REJECT;
      if (!node.nodeValue || !node.nodeValue.trim()) return NodeFilter.FILTER_REJECT;
      if (!el.getClientRects().length) return NodeFilter.FILTER_REJECT; // đang ẩn
      return NodeFilter.FILTER_ACCEPT;
    },
  });
  let node;
  while ((node = walker.nextNode())) {
    const text = fold(node.nodeValue);
    let from = 0;
    let at;
    while ((at = text.indexOf(needle, from)) !== -1) {
      const r = document.createRange();
      r.setStart(node, at);
      r.setEnd(node, at + needle.length);
      ranges.push(r);
      from = at + needle.length;
    }
  }
  return ranges;
}

export default function FindInPage({ placeholder = "Tìm kiếm trong trang..." }) {
  const location = useLocation();
  const inputRef = useRef(null);
  const rangesRef = useRef([]);
  const [query, setQuery] = useState("");
  const [total, setTotal] = useState(0);
  const [current, setCurrent] = useState(0); // 0-based

  const paint = useCallback((ranges, index) => {
    if (!HAS_HIGHLIGHT) return;
    CSS.highlights.delete("find-all");
    CSS.highlights.delete("find-current");
    if (!ranges.length) return;
    CSS.highlights.set("find-all", new Highlight(...ranges));
    if (ranges[index]) CSS.highlights.set("find-current", new Highlight(ranges[index]));
  }, []);

  const goTo = useCallback(
    (ranges, index) => {
      paint(ranges, index);
      const r = ranges[index];
      const el = r?.startContainer?.parentElement;
      if (el) el.scrollIntoView({ block: "center", behavior: "smooth" });
    },
    [paint]
  );

  const search = useCallback(
    (q, keepIndex = false) => {
      const ranges = collectRanges(document.querySelector(ROOT_SELECTOR), q);
      rangesRef.current = ranges;
      setTotal(ranges.length);
      const idx = keepIndex ? Math.min(current, Math.max(ranges.length - 1, 0)) : 0;
      setCurrent(idx);
      if (ranges.length) goTo(ranges, idx);
      else paint([], 0);
    },
    [current, goTo, paint]
  );

  // Tìm khi gõ (trễ nhẹ để không giật)
  useEffect(() => {
    const t = setTimeout(() => search(query), 150);
    return () => clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [query]);

  // Đổi trang thì xóa kết quả cũ
  useEffect(() => {
    setQuery("");
    setTotal(0);
    setCurrent(0);
    rangesRef.current = [];
    if (HAS_HIGHLIGHT) {
      CSS.highlights.delete("find-all");
      CSS.highlights.delete("find-current");
    }
  }, [location.pathname]);

  // Dọn khi tháo component
  useEffect(
    () => () => {
      if (HAS_HIGHLIGHT) {
        CSS.highlights.delete("find-all");
        CSS.highlights.delete("find-current");
      }
    },
    []
  );

  // Ctrl+F / Cmd+F
  useEffect(() => {
    const onKey = (e) => {
      if ((e.ctrlKey || e.metaKey) && !e.altKey && e.key.toLowerCase() === "f") {
        e.preventDefault();
        inputRef.current?.focus();
        inputRef.current?.select();
      }
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, []);

  const step = (dir) => {
    // Nội dung có thể đã đổi: tìm lại rồi mới nhảy
    const ranges = collectRanges(document.querySelector(ROOT_SELECTOR), query);
    rangesRef.current = ranges;
    setTotal(ranges.length);
    if (!ranges.length) return;
    const next = (current + dir + ranges.length) % ranges.length;
    setCurrent(next);
    goTo(ranges, next);
  };

  const clear = () => {
    setQuery("");
    setTotal(0);
    setCurrent(0);
    rangesRef.current = [];
    paint([], 0);
  };

  const onKeyDown = (e) => {
    if (e.key === "Enter") {
      e.preventDefault();
      step(e.shiftKey ? -1 : 1);
    } else if (e.key === "Escape") {
      clear();
      inputRef.current?.blur();
    }
  };

  const hasQuery = query.trim() !== "";

  return (
    <div className="relative w-full">
      <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
      <input
        ref={inputRef}
        type="text"
        value={query}
        onChange={(e) => setQuery(e.target.value)}
        onKeyDown={onKeyDown}
        placeholder={placeholder}
        aria-label="Tìm trong trang"
        className="h-9 w-full rounded-full border border-slate-200 bg-white pl-10 pr-[116px] text-[13.5px] outline-none placeholder:text-slate-400 focus:border-[#0F172A] focus:ring-2 focus:ring-[#0F172A]/10 transition-all shadow-2xs"
      />
      {hasQuery && (
        <div className="absolute right-1.5 top-1/2 flex -translate-y-1/2 items-center gap-0.5">
          <span className={`px-1.5 text-[12px] tabular-nums ${total ? "text-slate-600" : "text-rose-600"}`}>
            {total ? `${current + 1}/${total}` : "0/0"}
          </span>
          <button type="button" onClick={() => step(-1)} disabled={!total} aria-label="Kết quả trước" className="grid h-6 w-6 place-items-center rounded-full text-slate-500 hover:bg-slate-100 disabled:opacity-40 cursor-pointer">
            <ChevronUp size={14} />
          </button>
          <button type="button" onClick={() => step(1)} disabled={!total} aria-label="Kết quả sau" className="grid h-6 w-6 place-items-center rounded-full text-slate-500 hover:bg-slate-100 disabled:opacity-40 cursor-pointer">
            <ChevronDown size={14} />
          </button>
          <button type="button" onClick={clear} aria-label="Xóa tìm kiếm" className="grid h-6 w-6 place-items-center rounded-full text-slate-500 hover:bg-slate-100 cursor-pointer">
            <X size={14} />
          </button>
        </div>
      )}
    </div>
  );
}
