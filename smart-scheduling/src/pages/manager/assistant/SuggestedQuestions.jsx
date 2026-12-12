// Danh sách câu hỏi gợi ý theo nhóm. Tiêu đề đứng yên, danh sách bên dưới cuộn độc lập.
const QUESTIONS = [
  {
    group: "Báo cáo & Tổng kết",
    items: [
      "Tóm tắt tình hình tuần này",
      "Đánh giá nhân viên trong 7 ngày qua",
      "Tổng hợp giờ làm thực tế trong tuần",
    ],
  },
  {
    group: "Vận hành & Kỷ luật",
    items: [
      "Ai đi trễ nhiều nhất tuần này?",
      "Nhân viên nào có ca chưa hoàn thành?",
      "Có ca nào thiếu giờ ra không?",
    ],
  },
  {
    group: "Nhân sự & Lịch trực",
    items: [
      "Ai nghỉ tuần này?",
      "Những ca nào đang thiếu người?",
      "Lịch làm việc hôm nay thế nào?",
    ],
  },
];

export default function SuggestedQuestions({ disabled, onAsk }) {
  return (
    <section className="flex min-h-0 flex-1 flex-col border-t border-slate-200 pt-3">
      <h3 className="mb-2 shrink-0 text-[13.5px] font-semibold text-slate-900">Câu hỏi gợi ý</h3>
      <div className="min-h-0 flex-1 space-y-3 overflow-y-auto pr-1">
        {QUESTIONS.map((g) => (
          <div key={g.group}>
            <p className="mb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-400">{g.group}</p>
            <div className="space-y-1">
              {g.items.map((q) => (
                <button
                  key={q}
                  type="button"
                  onClick={() => onAsk(q)}
                  disabled={disabled}
                  className="block w-full rounded-lg border border-slate-200 px-3 py-2 text-left text-[12.5px] text-slate-700 transition-colors hover:border-[#3F62C4]/40 hover:bg-[#EEF2FB] hover:text-[#3F62C4] disabled:opacity-50"
                >
                  {q}
                </button>
              ))}
            </div>
          </div>
        ))}
      </div>
    </section>
  );
}
