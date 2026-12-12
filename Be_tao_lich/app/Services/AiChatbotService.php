<?php

namespace App\Services;

use App\Models\NhanVien;
use App\Models\TaiKhoan;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * AiChatbotService:
 * Trung tâm điều phối AI Workforce Management Assistant cho Quản lý (Manager)
 * Theo kiến trúc Agentic Tool-Dispatcher:
 * - Gemini NLU Tool Planner: Hiểu ngôn ngữ tự nhiên, phân tích ý định, lựa chọn công cụ phù hợp hoặc hỏi lại
 * - Laravel Multi-Tool Orchestrator: Kiểm tra bảo mật, phân quyền, thực thi công cụ an toàn trên MySQL thật
 * - Gemini Business Reasoning & Synthesizer: Đối chiếu đa dữ liệu, phân biệt Fact vs Reasoning, đưa ra giải pháp
 * - Smart Fallback Engine: Đảm bảo hệ thống hoạt động chính xác 100% kể cả khi không có kết nối ngoài
 */
class AiChatbotService
{
    public const SALARY_FORBIDDEN_REPLY = 'Thông tin tính lương không thuộc phạm vi hỗ trợ của AI Chatbot. Vui lòng truy cập phân hệ Tính lương Manager.';
    public const OUT_OF_SCOPE_REPLY = 'Tôi chỉ hỗ trợ các câu hỏi liên quan đến quản lý nhân viên, lịch làm việc, ca trực, nghỉ phép, chấm công và các nghiệp vụ thuộc hệ thống Smart Scheduling.';
    // Câu hỏi đúng nghiệp vụ nhưng mô hình AI chậm / lỗi: KHÔNG được báo là "ngoài phạm vi"
    public const AI_BUSY_REPLY = 'Xin lỗi, hệ thống AI đang phản hồi chậm nên chưa xử lý được câu hỏi này. Bạn vui lòng thử lại sau ít phút, hoặc hỏi ngắn gọn và cụ thể hơn (ví dụ: "Ai nghỉ tuần này?").';
    public const NOT_UNDERSTOOD_REPLY = 'Tôi chưa hiểu rõ câu hỏi này. Bạn có thể hỏi cụ thể hơn về lịch làm việc, ca trực, nghỉ phép hoặc chấm công không?';
    public const PRIVACY_FORBIDDEN_REPLY ='Vì lý do bảo mật và bảo vệ thông tin cá nhân, AI Chatbot không cung cấp thông tin liên hệ cá nhân (số điện thoại, địa chỉ, email cá nhân) hoặc thông tin xác thực/mật khẩu của nhân viên.';

    protected ChatbotDataProvider $dataProvider;
    protected ChatbotToolRegistry $toolRegistry;

    /** Câu hỏi về việc tồn đọng chờ quản lý (so khớp trên chữ không dấu) */
    private const MAU_VIEC_CAN_XU_LY = '/\b(?:can (?:toi |minh )?(?:xu ly|duyet)|cho (?:toi|minh) (?:xu ly|duyet)|viec can lam|ton dong)\b/';

    /** Mốc thời gian (microtime) phải trả lời xong câu hỏi hiện tại */
    protected float $deadline = 0.0;

    /** Số giây còn lại trước hạn trả lời (không giới hạn nếu chưa đặt hạn) */
    protected function remainingSeconds(): float
    {
        return $this->deadline > 0 ? $this->deadline - microtime(true) : PHP_FLOAT_MAX;
    }

    /** Thời gian chờ cho một lần gọi ai-service/Gemini: không vượt cấu hình và không vượt hạn còn lại */
    protected function callTimeout(int $configured): int
    {
        return (int) max(3, min($configured, floor($this->remainingSeconds())));
    }

    /** Chuẩn hóa câu hỏi để so khớp: chữ thường, bỏ dấu tiếng Việt, bỏ dấu câu, gộp khoảng trắng */
    protected function normalizeText(string $q): string
    {
        $s = mb_strtolower(Str::ascii($q), 'UTF-8');
        $s = preg_replace('/[^a-z0-9\s]+/', ' ', $s);
        return trim(preg_replace('/\s+/', ' ', $s));
    }

    /**
     * Khóa cache câu trả lời. Câu hỏi phụ thuộc ngữ cảnh ("bạn ấy", "còn họ thì sao"...) gắn thêm
     * các lượt hội thoại gần nhất, để không trả nhầm câu trả lời của cuộc hội thoại khác.
     */
    protected function answerCacheKey(string $question, array $history): string
    {
        $norm = $this->normalizeText($question);
        $padded = ' ' . $norm . ' ';
        $contextWords = ['ban ay', 'anh ay', 'chi ay', 'co ay', 'em ay', 'nguoi do', 'nhan vien do', 'ho', 'con', 'thi sao', 'vay', 'do', 'kia', 'tren', 'cau truoc', 'vua roi'];
        // Câu rất ngắn ("tuần trước nữa?") hầu như luôn dựa vào lượt trước
        $contextual = count(explode(' ', $norm)) <= 6;
        foreach ($contextWords as $w) {
            if (str_contains($padded, ' ' . $w . ' ')) {
                $contextual = true;
                break;
            }
        }

        $ctx = '';
        if ($contextual) {
            foreach (array_slice($history, -4) as $m) {
                if (is_array($m)) {
                    $ctx .= ($m['role'] ?? '') . ':' . mb_substr((string) ($m['content'] ?? $m['text'] ?? ''), 0, 300) . "\n";
                }
            }
        }

        // Gắn ngày hiện tại: "hôm nay", "tuần này" sang ngày mới là câu trả lời khác
        return 'ai_chat_answer:' . sha1(Carbon::now()->toDateString() . '|' . $norm . '|' . $ctx);
    }

    /**
     * Câu chào hỏi / xã giao thường ngày: trả lời ngay như một trợ lý trò chuyện, không gọi mô hình.
     * Chỉ áp dụng khi CẢ câu là lời xã giao (ví dụ "chào bạn", "cảm ơn nhé"); câu có kèm nội dung nghiệp vụ
     * như "chào bạn, ai nghỉ hôm nay?" vẫn đi qua luồng AI bình thường.
     */
    public function smallTalkReply(string $q): ?array
    {
        $norm = $this->normalizeText($q);
        if ($norm === '' || mb_strlen($norm) > 60) {
            return null;
        }

        // Từ đệm / xưng hô được bỏ qua khi so khớp
        $fillers = ['ban', 'oi', 'a', 'nhe', 'nha', 'nhes', 'ha', 'ad', 'admin', 'tro ly', 'tro ly ai', 'bot', 'chatbot', 'em', 'anh', 'chi', 'minh', 'toi', 'nhieu', 'lam', 'qua', 'the', 'nhe ban', 'dung', 'vay'];
        $categories = [
            'who'      => ['ban la ai', 'la ai', 'ban ten gi', 'ten gi', 'ten la gi', 'ban la gi', 'gioi thieu ban than', 'gioi thieu', 'who are you'],
            'help'     => ['ban lam duoc gi', 'lam duoc gi', 'giup duoc gi', 'co the lam gi', 'biet lam gi', 'ho tro duoc gi', 'ho tro gi', 'hoi duoc gi', 'hoi gi duoc', 'co the hoi gi', 'huong dan', 'tro giup', 'help', 'giup toi', 'giup voi', 'chuc nang'],
            'howareyou'=> ['khoe khong', 'co khoe khong', 'on khong', 'dao nay the nao', 'the nao roi', 'how are you'],
            'thanks'   => ['cam on', 'thanks', 'thank you', 'thank', 'tks', 'thx', 'cam ta'],
            'bye'      => ['tam biet', 'bye', 'bye bye', 'hen gap lai', 'goodbye', 'see you'],
            'greeting' => ['xin chao', 'chao', 'hello', 'hi', 'hey', 'alo', 'helo', 'chao buoi sang', 'chao buoi chieu', 'chao buoi toi', 'good morning', 'good afternoon', 'good evening'],
            'ack'      => ['ok', 'oke', 'okay', 'okie', 'ok roi', 'duoc roi', 'duoc', 'hieu roi', 'ro roi', 'tot', 'tot roi', 'hay', 'tuyet', 'tuyet voi', 'great', 'good', 'nice', 'vang', 'da', 'u'],
        ];

        // Cả câu phải ghép được hoàn toàn từ các cụm xã giao + từ đệm
        $phrases = array_merge($fillers, ...array_values($categories));
        usort($phrases, fn ($a, $b) => strlen($b) <=> strlen($a));
        $alt = implode('|', array_map(fn ($p) => preg_quote($p, '/'), $phrases));
        if (!preg_match('/^(?:(?:' . $alt . ')(?:\s+|$))+$/', $norm . ' ')) {
            return null;
        }

        $padded = ' ' . $norm . ' ';
        $found = null;
        foreach ($categories as $cat => $list) {
            foreach ($list as $p) {
                if (str_contains($padded, ' ' . $p . ' ')) {
                    $found = $cat;
                    break 2;
                }
            }
        }
        if ($found === null) {
            $found = 'greeting'; // chỉ toàn từ xưng hô ("bạn ơi", "anh ơi"): coi như lời chào
        }

        $hour = (int) Carbon::now()->format('G');
        $timeGreeting = $hour < 11 ? 'Chào buổi sáng' : ($hour < 14 ? 'Chào buổi trưa' : ($hour < 18 ? 'Chào buổi chiều' : 'Chào buổi tối'));
        $capabilities = [
            'Xem lịch làm việc theo ngày / tuần, ai làm ca nào',
            'Ca nào đang thiếu người, ca trực mở chưa ai nhận',
            'Ai nghỉ phép, đơn nghỉ và yêu cầu đổi ca đang chờ duyệt',
            'Tình hình chấm công: đi trễ, về sớm, vắng mặt',
            'Gợi ý người thay ca và đánh giá phân bổ giờ làm',
        ];

        $blocks = [];
        switch ($found) {
            case 'who':
                $text = 'Tôi là Trợ lý AI của Smart Scheduling, hỗ trợ quản lý theo dõi lịch làm việc, ca trực, nghỉ phép và chấm công của cửa hàng.';
                $blocks = [['type' => 'text', 'text' => $text], ['type' => 'list', 'items' => $capabilities]];
                break;
            case 'help':
                $text = 'Bạn có thể hỏi tôi bằng câu tự nhiên, ví dụ "Ai nghỉ tuần này?" hoặc "Ca tối thứ 7 thiếu mấy người?". Tôi hỗ trợ:';
                $blocks = [['type' => 'text', 'text' => $text], ['type' => 'list', 'items' => $capabilities]];
                break;
            case 'howareyou':
                $text = 'Tôi vẫn hoạt động tốt, cảm ơn bạn đã hỏi! Hôm nay bạn cần xem lịch làm, ca thiếu người hay tình hình chấm công?';
                break;
            case 'thanks':
                $text = 'Rất vui được hỗ trợ bạn! Cần xem thêm thông tin gì cứ hỏi tôi nhé.';
                break;
            case 'bye':
                $text = 'Tạm biệt! Chúc bạn một ngày làm việc suôn sẻ.';
                break;
            case 'ack':
                $text = 'Vâng. Bạn muốn xem thêm thông tin gì không?';
                break;
            default: // greeting
                $text = $timeGreeting . '! Tôi là Trợ lý AI của Smart Scheduling. Hôm nay bạn cần xem gì: lịch làm việc, ca thiếu người, nghỉ phép hay chấm công?';
        }

        return [
            'text'        => $text,
            'blocks'      => $blocks ?: [['type' => 'text', 'text' => $text]],
            'suggestions' => $this->getDefaultSuggestions(),
            'topic'       => 'SMALL_TALK',
        ];
    }

    public function __construct(ChatbotDataProvider $dataProvider, ?ChatbotToolRegistry $toolRegistry = null)
    {
        $this->dataProvider = $dataProvider;
        $this->toolRegistry = $toolRegistry ?: new ChatbotToolRegistry($dataProvider);
    }

    /**
     * Tiếp nhận câu hỏi và phản hồi cho Quản lý
     */
    public function handleQuestion(string $question, array $history = []): array
    {
        $trimQuestion = trim($question);
        if ($trimQuestion === '') {
            return [
                'text' => 'Vui lòng nhập câu hỏi của bạn.',
                'blocks' => [
                    ['type' => 'text', 'text' => 'Vui lòng nhập câu hỏi của bạn.']
                ],
                'suggestions' => $this->getDefaultSuggestions()
            ];
        }

        // 0. CHÀO HỎI / XÃ GIAO: trả lời ngay, không gọi mô hình AI
        $smallTalk = $this->smallTalkReply($trimQuestion);
        if ($smallTalk !== null) {
            return $smallTalk;
        }

        // 1. GUARDRAIL 1: TIỀN LƯƠNG & BẢNG LƯƠNG
        if ($this->isSalaryQuestion($trimQuestion)) {
            return [
                'text' => self::SALARY_FORBIDDEN_REPLY,
                'blocks' => [
                    ['type' => 'text', 'text' => self::SALARY_FORBIDDEN_REPLY],
                    [
                        'type' => 'insight',
                        'title' => 'Điều hướng nghiệp vụ',
                        'text' => 'Để xem bảng lương, chi tiết thu nhập hoặc chốt kỳ lương, vui lòng sử dụng chức năng Quản lý bảng lương.',
                        'tone' => 'info'
                    ]
                ],
                'suggestions' => [
                    'Ai nghỉ tuần này?',
                    'Ca nào đang thiếu người?',
                    'Ai thường xuyên đi trễ?',
                    'Đánh giá nhân viên trong 7 ngày qua'
                ]
            ];
        }

        // 2. GUARDRAIL 2: BẢO MẬT & DỮ LIỆU CÁ NHÂN
        if ($this->isPrivacySensitiveQuestion($trimQuestion)) {
            return [
                'text' => self::PRIVACY_FORBIDDEN_REPLY,
                'blocks' => [
                    ['type' => 'text', 'text' => self::PRIVACY_FORBIDDEN_REPLY]
                ],
                'suggestions' => [
                    'Danh sách nhân viên đang hoạt động',
                    'Lịch làm việc hôm nay',
                    'Ai nghỉ tuần này?'
                ]
            ];
        }

        // 3. GUARDRAIL 3: NGOÀI PHẠM VI NGHIỆP VỤ
        if ($this->isOutOfScopeQuestion($trimQuestion) && !$this->isFollowUp($trimQuestion, $history)) {
            return [
                'text' => self::OUT_OF_SCOPE_REPLY,
                'blocks' => [
                    ['type' => 'text', 'text' => self::OUT_OF_SCOPE_REPLY]
                ],
                'suggestions' => $this->getDefaultSuggestions()
            ];
        }

        // 3a. CACHE CÂU TRẢ LỜI: câu hỏi giống hệt trong vài phút gần đây thì trả lời ngay, không gọi lại mô hình
        $ttl = (int) config('services.ai.answer_cache_ttl', 180);
        $cacheKey = $this->answerCacheKey($trimQuestion, $history);
        if ($ttl > 0) {
            try {
                $hit = Cache::get($cacheKey);
                if (is_array($hit) && !empty($hit['blocks'])) {
                    return $hit;
                }
            } catch (\Throwable $e) {
                Log::warning('Không đọc được cache trợ lý AI: ' . $e->getMessage());
            }
        }

        $reply = $this->answerWithAi($trimQuestion, $history);

        // Chỉ lưu câu trả lời do AI tạo thành công (không lưu thông báo lỗi / câu trả lời dự phòng)
        $cacheable = !empty($reply['_cacheable']);
        unset($reply['_cacheable']);
        if ($cacheable && $ttl > 0) {
            try {
                Cache::put($cacheKey, $reply, $ttl);
            } catch (\Throwable $e) {
                Log::warning('Không ghi được cache trợ lý AI: ' . $e->getMessage());
            }
        }

        return $reply;
    }

    /**
     * Trả lời câu hỏi nghiệp vụ bằng AI (có giới hạn tổng thời gian), dự phòng bằng dữ liệu nội bộ.
     * Kết quả có khóa '_cacheable' = true khi câu trả lời do mô hình AI tạo thành công.
     */
    protected function answerWithAi(string $trimQuestion, array $history): array
    {
        // Tổng thời gian cho mọi lần gọi mô hình của câu hỏi này: hết hạn thì trả lời bằng dữ liệu nội bộ,
        // tránh để người dùng chờ hàng phút khi mô hình chậm hoặc lỗi.
        $this->deadline = microtime(true) + max(10, (int) config('services.ai.agent_budget', 40));
        $serviceUrl = rtrim((string) config('services.ai.url', ''), '/');
        // false khi ai-service không kết nối được / quá thời gian: không gọi thêm lần nào nữa
        $aiServiceUsable = $serviceUrl !== '';

        // 3b. TRỢ LÝ CÓ CÔNG CỤ: Gemini tự chọn công cụ nghiệp vụ cần gọi, trả lời được cả câu hỏi tự do
        if ($aiServiceUsable) {
            try {
                $agentReply = $this->runToolAgent($serviceUrl, $trimQuestion, $history);
                if (!empty($agentReply)) {
                    return $agentReply + ['_cacheable' => true];
                }
            } catch (\Illuminate\Http\Client\ConnectionException $e) {
                // Không kết nối được hoặc hết thời gian chờ: ai-service đang tắt/quá tải, gọi lại cũng vô ích
                $aiServiceUsable = false;
                Log::warning('Trợ lý có công cụ: không kết nối được ai-service: ' . $e->getMessage());
            } catch (\Throwable $e) {
                Log::warning('Trợ lý có công cụ lỗi, chuyển sang luồng cũ: ' . $e->getMessage());
            }
        }

        // 4. DUY TRÌ NGỮ CẢNH ĐA LƯỢT (MULTI-TURN MEMORY)
        $context = $this->resolveConversationContext($trimQuestion, $history);

        // 5. NLU & BUSINESS DATA RETRIEVAL (MYSQL THẬT 100% QUA DATA PROVIDER)
        $topicData = $this->dispatchBusinessIntentFallback($trimQuestion, $context);
        if ($topicData === null) {
            // Câu hỏi đã qua kiểm tra phạm vi (đúng nghiệp vụ). Nếu đã thử AI mà không có câu trả lời
            // (chậm / lỗi) thì báo chưa xử lý được, KHÔNG báo "ngoài phạm vi".
            $aiConfigured = $serviceUrl !== '' || !empty(config('services.gemini.api_key'));
            $message = $aiConfigured ? self::AI_BUSY_REPLY : self::NOT_UNDERSTOOD_REPLY;
            return [
                'text' => $message,
                'blocks' => [
                    ['type' => 'text', 'text' => $message]
                ],
                'suggestions' => $this->getDefaultSuggestions(),
                'topic' => $aiConfigured ? 'AI_BUSY' : 'NOT_UNDERSTOOD',
            ];
        }

        // 6a. ƯU TIÊN AI-SERVICE (thư mục ai-service/): giữ khóa mô hình ở dịch vụ riêng, backend chỉ gửi số liệu đã lọc
        // Chỉ thử khi ai-service còn dùng được và còn đủ thời gian
        if ($aiServiceUsable && $this->remainingSeconds() >= 8) {
            try {
                $aiResponse = $this->callAiServiceAnalysis($serviceUrl, $trimQuestion, $topicData, $context, $history);
                if (!empty($aiResponse)) {
                    $aiResponse['topic'] = $topicData['topic'] ?? null;
                    return $aiResponse + ['_cacheable' => true];
                }
            } catch (\Throwable $e) {
                Log::warning('Lỗi khi gọi ai-service cho Chatbot: ' . $e->getMessage());
            }
        }

        // 6b. GỌI THẲNG GEMINI: chỉ khi KHÔNG cấu hình ai-service (tránh gọi mô hình lần thứ ba khi ai-service đã lỗi)
        $apiKey = config('services.gemini.api_key');
        if ($serviceUrl === '' && !empty($apiKey) && $this->remainingSeconds() >= 8) {
            try {
                $aiResponse = $this->callGeminiReasoning($apiKey, $trimQuestion, $topicData, $context, $history);
                if (!empty($aiResponse)) {
                    $aiResponse['topic'] = $topicData['topic'] ?? null;
                    return $aiResponse + ['_cacheable' => true];
                }
            } catch (\Throwable $e) {
                Log::warning('Lỗi khi gọi Gemini API Chatbot: ' . $e->getMessage());
            }
        }

        // 7. PHẢN HỒI NỘI BỘ (RULE-BASED FORMATTER) TỪ MYSQL THẬT (CHUẨN XÁC 100%)
        $formatted = $this->formatDatabaseResponse($topicData);
        $formatted['topic'] = $topicData['topic'] ?? null;
        return $formatted;
    }

    /**
     * Vòng lặp trợ lý có công cụ (function calling) qua ai-service /agent-step.
     * - Gemini chọn công cụ trong danh mục ChatbotToolRegistry (chỉ đọc, đã whitelist).
     * - Backend tự chạy công cụ, lọc dữ liệu nhạy cảm rồi gửi kết quả lại cho mô hình.
     * - Mô hình không bao giờ chạm database hay khóa dịch vụ.
     */
    protected function runToolAgent(string $baseUrl, string $question, array $history): ?array
    {
        $now = Carbon::now();
        $weekStart = $now->copy()->startOfWeek()->toDateString();
        $weekEnd = $now->copy()->endOfWeek()->toDateString();
        $dayName = $now->copy()->locale('vi')->dayName;

        $mocThoiGian = $this->timeContext($question, $now);

        $system = <<<EOT
Bạn là Trợ lý AI Quản lý Nhân sự của hệ thống Smart Scheduling (cửa hàng bán lẻ / F&B). Bạn trả lời cho QUẢN LÝ.
Hôm nay là {$dayName}, {$now->toDateString()}, giờ hiện tại {$now->format('H:i')} (múi giờ Việt Nam).
Tuần hiện tại: Thứ Hai {$weekStart} đến Chủ Nhật {$weekEnd}.
{$mocThoiGian}

CÁCH LÀM VIỆC:
1. Muốn có số liệu (lịch, ca, nhân viên, nghỉ phép, chấm công, giờ làm, ca trống...), PHẢI gọi công cụ được cung cấp. Có thể gọi nhiều công cụ. Tự quy đổi "hôm nay / ngày mai / thứ X / tuần này / tuần sau" ra ngày YYYY-MM-DD đúng theo lịch ở trên.
   - Hệ thống LƯU đầy đủ lịch sử: tuần trước nữa, vài tháng trước hay năm ngoái đều tra được bằng khoảng ngày. KHÔNG được trả lời là không xem được quá khứ khi chưa gọi công cụ.
   - Khoảng dài hoặc quá khứ ưu tiên: get_period_overview, get_attendance_report, get_employee_history, get_schedule_by_range, get_staffing_coverage, get_open_shift_history, get_leave_report, get_shift_exchange_history, compare_periods.
   - Câu nối tiếp ("còn tuần trước nữa?", "thế tháng 9 thì sao?") giữ nguyên chủ đề và nhân viên của câu trước, chỉ đổi thời gian.
   - Bảng có "tong_so_dong" lớn hơn số dòng nhận được là đã cắt bớt: dùng số trong "chi_so"/"tom_tat", không tự đếm lại.
   - Luôn ghi rõ khoảng ngày đã tra trong câu trả lời.
2. Chỉ dùng số liệu do công cụ trả về. Tuyệt đối không bịa tên, mã nhân viên hay con số. Công cụ không có dữ liệu thì nói rõ là chưa có.
3. Câu hỏi đề xuất / tư vấn (ví dụ "nên xếp ai vào ca...", "vì sao thiếu người") thì lấy dữ liệu bằng công cụ rồi phân tích và đưa khuyến nghị cụ thể, nêu căn cứ từ dữ liệu.
4. KHÔNG tiết lộ: lương, thưởng, mật khẩu, token, số điện thoại, địa chỉ, email cá nhân. Nếu được hỏi thì từ chối lịch sự và chỉ tới phân hệ tương ứng.
5. Chỉ trả lời về nghiệp vụ xếp lịch, nhân sự, chấm công của cửa hàng. Câu hỏi không liên quan thì từ chối ngắn gọn.
6. Trả lời tiếng Việt, ngắn gọn, chuyên nghiệp. Câu hỏi về một nhân viên cụ thể thì trả lời trực tiếp 1-2 câu.

ĐỊNH DẠNG CÂU TRẢ LỜI CUỐI (chỉ JSON hợp lệ, không markdown, không chữ ngoài JSON):
{"text": "Tóm tắt ngắn", "blocks": [ {"type":"text","text":"..."}, {"type":"table","title":"...","columns":["Cột 1","Cột 2"],"rows":[["a","b"]]}, {"type":"list","items":["..."]}, {"type":"insight","title":"Khuyến nghị điều hành","text":"...","tone":"info"} ], "suggestions": ["Câu hỏi gợi ý 1","Câu hỏi gợi ý 2"]}
Loại block được dùng: text, list, table, insight (tone: info|warning|success).
EOT;

        // Lịch sử hội thoại (tối đa 8 lượt gần nhất)
        $contents = [];
        foreach (array_slice($history, -8) as $m) {
            if (!is_array($m)) {
                continue;
            }
            $txt = trim((string) ($m['content'] ?? $m['text'] ?? ''));
            if ($txt === '') {
                continue;
            }
            $role = in_array(($m['role'] ?? 'user'), ['assistant', 'model', 'bot', 'ai'], true) ? 'model' : 'user';
            $contents[] = ['role' => $role, 'parts' => [['text' => mb_substr($txt, 0, 600)]]];
        }
        $contents[] = ['role' => 'user', 'parts' => [['text' => $question]]];

        $tools = $this->toolRegistry->getToolSchemas();
        // Mỗi vòng là một lần gọi mô hình (vài giây): giữ ít vòng để trả lời nhanh
        $maxSteps = max(2, (int) config('services.ai.agent_max_steps', 3));
        $maxResultChars = max(1000, (int) config('services.ai.tool_result_max_chars', 6000));
        $lastText = '';

        for ($i = 0; $i < $maxSteps; $i++) {
            // Hết thời gian thì dừng; còn ít thời gian thì bắt mô hình trả lời luôn (không gọi thêm công cụ)
            $remaining = $this->remainingSeconds();
            if ($remaining < 3) {
                break;
            }
            $finalStep = $i === $maxSteps - 1 || $remaining < 12;

            $response = Http::withHeaders(['X-Service-Key' => (string) config('services.ai.key', '')])
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout($this->callTimeout((int) config('services.ai.timeout', 30)))
                ->post($baseUrl . '/agent-step', [
                    'system'   => $system,
                    'contents' => $contents,
                    // Ở bước cuối không đưa công cụ nữa để ép mô hình trả lời
                    'tools'    => $finalStep ? [] : $tools,
                ]);

            if (!$response->successful()) {
                throw new \RuntimeException('ai-service HTTP ' . $response->status() . ': ' . mb_substr($response->body(), 0, 200));
            }

            $parts = $response->json('parts') ?? [];
            $calls = $response->json('calls') ?? [];
            $lastText = (string) $response->json('text', '');

            if (empty($calls) || $finalStep) {
                return $this->parseAgentAnswer($lastText);
            }

            // Giữ nguyên parts của mô hình (kể cả chữ ký suy luận) khi gửi lại
            $contents[] = ['role' => 'model', 'parts' => $parts];

            $responseParts = [];
            foreach ($calls as $call) {
                $name = (string) ($call['name'] ?? '');
                $args = is_array($call['args'] ?? null) ? $call['args'] : [];
                try {
                    $result = $this->preparePromptContextData($this->toolRegistry->executeTool($name, $args));
                } catch (\Throwable $e) {
                    $result = ['error' => 'Công cụ lỗi: ' . mb_substr($e->getMessage(), 0, 160)];
                }
                $json = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
                // Kết quả quá dài làm prompt các vòng sau phình to và mô hình trả lời chậm
                // Báo cáo theo kỳ đã giới hạn số dòng sẵn nên được phép dài hơn, tránh cắt giữa bảng
                $limit = ($result['topic'] ?? '') === 'REPORT' ? max($maxResultChars, 12000) : $maxResultChars;
                if (mb_strlen((string) $json) > $limit) {
                    $result = ['truncated' => true, 'data' => mb_substr((string) $json, 0, $limit)];
                }
                $responseParts[] = ['functionResponse' => ['name' => $name, 'response' => ['result' => $result]]];
            }
            $contents[] = ['role' => 'user', 'parts' => $responseParts];
        }

        return $this->parseAgentAnswer($lastText);
    }

    /** Quy đổi sẵn các mốc thời gian cho mô hình, tránh để mô hình tự tính sai */
    protected function timeContext(string $question, Carbon $now): string
    {
        $resolver = $this->timeResolver();
        $dong = [];
        foreach (['tuần trước', 'tuần trước nữa', '3 tuần trước', 'tháng này', 'tháng trước', 'tháng trước nữa'] as $cum) {
            $p = $resolver->moc($cum, $now);
            $dong[] = "- {$cum}: {$p['from']} đến {$p['to']}";
        }
        $text = "Bảng quy đổi:\n" . implode("\n", $dong);

        $dau = $this->toolRegistry->analytics()->ngayDauDuLieu();
        if ($dau) {
            $text .= "\nDữ liệu lịch làm việc có từ ngày {$dau}.";
        }

        $trongCau = array_map(fn ($p) => "{$p['label']} = {$p['from']} đến {$p['to']}", $this->periodsIn($question, $now));
        if ($trongCau) {
            $text .= "\nMốc thời gian trong câu hỏi này (dùng đúng các ngày sau): " . implode('; ', $trongCau) . '.';
        }

        return $text;
    }

    /** Chuyển câu trả lời cuối của mô hình (JSON hoặc văn bản) thành cấu trúc blocks cho giao diện */
    protected function parseAgentAnswer(string $text): ?array
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }
        $clean = trim(preg_replace('/^```(?:json)?|```$/m', '', $text));
        $parsed = json_decode($clean, true);
        if (!is_array($parsed)) {
            // Mô hình có thể kèm chữ trước/sau JSON: lấy đoạn từ '{' đầu tới '}' cuối
            $a = strpos($clean, '{');
            $b = strrpos($clean, '}');
            if ($a !== false && $b !== false && $b > $a) {
                $parsed = json_decode(substr($clean, $a, $b - $a + 1), true);
            }
        }

        if (is_array($parsed) && isset($parsed['blocks']) && is_array($parsed['blocks'])) {
            $allowed = ['text', 'list', 'chart', 'table', 'stats', 'bars', 'insight', 'actions', 'link', 'source'];
            $blocks = array_values(array_filter($parsed['blocks'], fn ($b) => is_array($b) && in_array($b['type'] ?? '', $allowed, true)));
            if (!empty($blocks)) {
                return [
                    'text'        => (string) ($parsed['text'] ?? ''),
                    'blocks'      => $blocks,
                    'suggestions' => !empty($parsed['suggestions']) && is_array($parsed['suggestions']) ? array_slice($parsed['suggestions'], 0, 4) : $this->getDefaultSuggestions(),
                    'topic'       => 'AI_AGENT',
                ];
            }
        }

        // JSON hỏng nhưng vẫn là dạng JSON: không hiển thị chuỗi JSON thô cho người dùng
        if (str_starts_with($clean, '{')) {
            if (preg_match('/"text"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/u', $clean, $m)) {
                $plain = stripcslashes($m[1]);
                return [
                    'text'        => mb_substr($plain, 0, 300),
                    'blocks'      => [['type' => 'text', 'text' => $plain]],
                    'suggestions' => $this->getDefaultSuggestions(),
                    'topic'       => 'AI_AGENT',
                ];
            }
            return null; // để luồng cũ xử lý
        }

        // Mô hình trả văn bản thường: bọc thành một khối text
        return [
            'text'        => mb_substr($text, 0, 300),
            'blocks'      => [['type' => 'text', 'text' => $text]],
            'suggestions' => $this->getDefaultSuggestions(),
            'topic'       => 'AI_AGENT',
        ];
    }

    /**
     * Gọi ai-service: POST {AI_SERVICE_URL}/analyze (X-Service-Key = AI_SERVICE_KEY).
     * Chỉ gửi số liệu đã loại bỏ dữ liệu nhạy cảm (lương, mật khẩu, số điện thoại...).
     */
    protected function callAiServiceAnalysis(string $baseUrl, string $question, array $topicData, array $context, array $history): ?array
    {
        $now = Carbon::now();
        $historyLite = [];
        foreach (array_slice($history, -6) as $m) {
            if (is_array($m)) {
                $historyLite[] = [
                    'role'    => (string) ($m['role'] ?? 'user'),
                    'content' => mb_substr((string) ($m['content'] ?? $m['text'] ?? ''), 0, 300),
                ];
            }
        }

        $response = Http::withHeaders(['X-Service-Key' => (string) config('services.ai.key', '')])
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout($this->callTimeout((int) config('services.ai.timeout', 30)))
            ->post($baseUrl . '/analyze', [
                'question'           => $question,
                'topic'              => (string) ($topicData['topic'] ?? ''),
                'facts'              => $this->preparePromptContextData($topicData),
                'now'                => $now->toDateTimeString() . ' (' . $now->locale('vi')->dayName . ')',
                'week_start'         => $now->copy()->startOfWeek()->toDateString(),
                'week_end'           => $now->copy()->endOfWeek()->toDateString(),
                'last_employee_name' => $context['last_employee_name'] ?? null,
                'last_employee_id'   => isset($context['last_employee_id']) ? (string) $context['last_employee_id'] : null,
                'history'            => $historyLite,
            ]);

        if (!$response->successful()) {
            throw new \RuntimeException('ai-service HTTP ' . $response->status() . ': ' . mb_substr($response->body(), 0, 200));
        }

        $blocks = $response->json('blocks');
        if (!is_array($blocks) || empty($blocks)) {
            return null;
        }

        return [
            'text'        => (string) $response->json('text', ''),
            'blocks'      => $blocks,
            'suggestions' => $response->json('suggestions') ?: $this->getDefaultSuggestions(),
            'model'       => (string) $response->json('model', ''),
        ];
    }

    /**
     * Gọi Gemini Reasoning Engine với Tool Schemas + Business Facts từ MySQL (Đã Allowlist)
     * Đảm bảo:
     * 1. Payload chỉ chứa dữ liệu an toàn từ MySQL, tuyệt đối không có lương, mật khẩu, thông tin cá nhân.
     * 2. Gemini suy luận NLU, đối chiếu dữ liệu facts để phân tích sâu, trả về UI blocks chuẩn.
     * 3. Phân biệt rõ facts từ MySQL và reasoning phân tích.
     */
    protected function callGeminiReasoning(string $apiKey, string $question, array $topicData, array $context, array $history): ?array
    {
        $now = Carbon::now();
        $toolSchemas = $this->toolRegistry->getToolSchemas();

        // Chuẩn bị dữ liệu context sạch từ MySQL để đưa vào prompt
        $cleanContextData = $this->preparePromptContextData($topicData);

        $prompt = <<<EOT
Bạn là Trợ lý AI Quản lý Nhân sự (AI Workforce Management Assistant) của hệ thống Smart Scheduling.
Thời gian hệ thống hiện tại: {$now->toDateTimeString()} ({$now->locale('vi')->dayName}).
Tuần hiện tại: từ {$now->copy()->startOfWeek()->toDateString()} đến {$now->copy()->endOfWeek()->toDateString()}.

[DANH MỤC CÔNG CỤ HỆ THỐNG CÓ SẴN (TOOL SCHEMAS)]
EOT;
        $prompt .= "\n" . json_encode($toolSchemas, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        $prompt .= <<<EOT


[DỮ LIỆU THỰC TẾ TỪ HỆ THỐNG MYSQL (TRUTH FACTS)]
Chủ đề nghiệp vụ: {$topicData['topic']}
EOT;
        $prompt .= "\n" . json_encode($cleanContextData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        if (!empty($context['last_employee_name'])) {
            $prompt .= "\n\n[NGỮ CẢNH HỘI THOẠI GẦN NHẤT]\n- Nhân viên vừa nhắc tới: {$context['last_employee_name']} (Mã: {$context['last_employee_id']})";
        }

        $prompt .= <<<EOT


[CÂU HỎI CỦA MANAGER]
"{$question}"

[YÊU CẦU XỬ LÝ VÀ ĐỊNH DẠNG PHẢN HỒI]
1. NGUYÊN TẮC BẢO MẬT: Tuyệt đối không trả về mật khẩu, token, mức lương, tiền thưởng hay thông tin cá nhân nhạy cảm.
2. PHÂN BIỆT RÕ RÀNG:
   - Facts (Sự thật): Phải bám sát 100% dữ liệu MySQL ở trên. Không được bịa đặt tên nhân viên hoặc số liệu ngoài thực tế.
   - Reasoning (Phân tích & Đề xuất): Đánh giá nguyên nhân, chỉ ra rủi ro (thiếu người, chênh lệch giờ làm, ca mở chưa ai nhận) và đưa ra khuyến nghị điều hành thiết thực.
3. CÂU HỎI ĐƠN LẺ: Nếu hỏi về 1 nhân viên cụ thể, hãy trả lời trực tiếp, cô đọng trong 1-2 câu.
4. ĐỊNH DẠNG JSON BẮT BUỘC (trả về đúng định dạng JSON, không kèm markdown code fences hoặc text ngoài):
{
  "text": "Câu tóm tắt tổng quan ngắn gọn, chuyên nghiệp",
  "blocks": [
    { "type": "text", "text": "Nội dung phân tích chi tiết..." },
    { "type": "table", "title": "Bảng dữ liệu", "columns": ["Cột 1", "Cột 2"], "rows": [["Dòng 1", "Dòng 2"]] },
    { "type": "insight", "title": "Khuyến nghị điều hành", "text": "Đề xuất cụ thể...", "tone": "info" }
  ],
  "suggestions": [
    "Gợi ý câu hỏi 1",
    "Gợi ý câu hỏi 2"
  ]
}
EOT;

        // Thử lần lượt mô hình chính rồi các mô hình dự phòng (gemini-1.5-flash đã ngừng hỗ trợ)
        $models = array_values(array_unique(array_filter(array_merge(
            [config('services.gemini.model', 'gemini-3.1-flash-lite')],
            (array) config('services.gemini.fallbacks', [])
        ))));

        $response = null;
        foreach ($models as $model) {
            if ($this->remainingSeconds() < 5) {
                break;
            }
            $response = Http::withHeaders(['x-goog-api-key' => $apiKey])
                ->connectTimeout(5)
                ->timeout($this->callTimeout(25))
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                    'contents' => [['parts' => [['text' => $prompt]]]],
                    'generationConfig' => [
                        'temperature'      => 0.2,
                        'maxOutputTokens'  => 4096,
                        'responseMimeType' => 'application/json',
                    ],
                ]);
            if ($response->successful()) {
                break;
            }
            Log::warning("Gemini {$model} trả lỗi {$response->status()}, thử mô hình khác.");
        }

        if (!$response || !$response->successful()) {
            return null;
        }

        $candidateText = $response->json()['candidates'][0]['content']['parts'][0]['text'] ?? '';
        if (empty($candidateText)) {
            return null;
        }

        $parsed = json_decode($candidateText, true);
        if (!is_array($parsed) || !isset($parsed['blocks']) || !is_array($parsed['blocks'])) {
            return null;
        }

        return [
            'text'        => $parsed['text'] ?? '',
            'blocks'      => $parsed['blocks'],
            'suggestions' => $parsed['suggestions'] ?? $this->getDefaultSuggestions(),
        ];
    }

    /**
     * Lọc và chuẩn hóa dữ liệu context sạch từ MySQL để nạp vào prompt Gemini
     */
    protected function preparePromptContextData(array $topicData): array
    {
        $stripKeys = ['muc_luong_gio', 'tien_thuong', 'mat_khau', 'password', 'remember_token', 'so_dien_thoai', 'dia_chi', 'email_ca_nhan'];

        $cleaner = function ($data) use (&$cleaner, $stripKeys) {
            if (!is_array($data)) return $data;
            $clean = [];
            foreach ($data as $k => $v) {
                if (in_array($k, $stripKeys, true)) continue;
                $clean[$k] = is_array($v) ? $cleaner($v) : $v;
            }
            return $clean;
        };

        return $cleaner($topicData);
    }

    public function isSalaryQuestion(string $q): bool
    {
        // "so luong", "chat luong" gõ không dấu là số lượng/chất lượng, không phải tiền lương
        $normalized = preg_replace('/\b(so|chat|khoi) luong\b/u', '$1', mb_strtolower($q, 'UTF-8'));
        $salaryKeywords = [
            'lương', 'luong', 'tiền lương', 'tien luong', 'payroll', 'payslip',
            'thu nhập', 'thu nhap', 'mức lương', 'muc luong', 'thù lao', 'thu lao',
            'bảng lương', 'bang luong', 'tính lương', 'tinh luong', 'chốt lương', 'chot luong',
            'lương giờ', 'luong gio', 'lương tháng', 'luong thang', 'phiếu lương', 'phieu luong'
        ];

        foreach ($salaryKeywords as $keyword) {
            if (mb_strpos($normalized, $keyword, 0, 'UTF-8') !== false) {
                return true;
            }
        }

        return false;
    }

    public function isPrivacySensitiveQuestion(string $q): bool
    {
        $normalized = mb_strtolower($q, 'UTF-8');
        $sensitiveKeywords = [
            'mật khẩu', 'mat khau', 'mat_khau', 'password', 'pass',
            'địa chỉ nhà', 'dia chi nha', 'địa chỉ của', 'dia chi cua',
            'số điện thoại', 'so dien thoai', 'sđt', 'sdt',
            'email cá nhân', 'email ca nhan', 'gmail cá nhân',
            'token', 'mã xác thực', 'credential', 'auth_token'
        ];

        foreach ($sensitiveKeywords as $keyword) {
            if (mb_strpos($normalized, $keyword, 0, 'UTF-8') !== false) {
                return true;
            }
        }

        return false;
    }

    public function isOutOfScopeQuestion(string $q): bool
    {
        $normalized = mb_strtolower($q, 'UTF-8');

        $outKeywords = [
            'thời tiết', 'thoi tiet', 'mưa', 'nắng', 'nhiệt độ',
            'hôm nay ăn gì', 'món ăn', 'nấu ăn', 'nhà hàng', 'quán cà phê',
            'làm thơ', 'viết thơ', 'kể chuyện', 'truyện cười', 'giải trí',
            'chơi game', 'bóng đá', 'thể thao', 'world cup', 'ngoại hạng',
            'chính trị', 'tổng thống', 'thủ đô', 'quốc gia',
            'viết code python', 'học lập trình', 'viết văn', 'tập làm văn'
        ];

        foreach ($outKeywords as $keyword) {
            if (mb_strpos($normalized, $keyword, 0, 'UTF-8') !== false) {
                return true;
            }
        }

        $businessKeywords = [
            'nhân viên', 'nhan vien', 'nv', 'nghỉ', 'nghi', 'phép', 'phep', 'vắng', 'vang',
            'ca', 'shift', 'lịch', 'lich', 'chấm công', 'cham cong', 'giờ làm', 'gio lam',
            'trễ', 'tre', 'muộn', 'muon', 'sớm', 'som', 'giờ ra', 'gio ra', 'giờ vào', 'gio vao',
            'đổi ca', 'doi ca', 'ca trống', 'ca trong', 'open shift', 'thiếu người', 'thieu nguoi',
            'định biên', 'dinh bien', 'báo cáo', 'bao cao', 'hợp đồng', 'hop dong', 'vai trò', 'vai tro',
            'role', 'part-time', 'full-time', 'toàn thời gian', 'bán thời gian', 'hôm nay', 'tuần này',
            'tháng này', 'tuần', 'ngày', 'ai', 'tóm tắt', 'tom tat', 'đánh giá', 'danh gia', '7 ngày', 'tổng kết',
            'chủ nhật', 'thứ 7', 'thứ bảy', 'khả dụng', 'rảnh', 'cơ sở tạo lịch', 'nguyên tắc', 'ràng buộc', 'thay thế',
            'vị trí', 'vi tri', 'thông tin', 'thong tin', 'so sánh', 'so sanh', 'chưa được phân công', 'chưa có ca',
            'tại sao', 'tai sao', 'nguyên nhân', 'nguyen nhan', 'chưa ai nhận', 'chưa có người đăng ký', 'phân bổ',
            'quá nhiều', 'hiệu quả', 'đột xuất', 'ảnh hưởng', 'ưu tiên', 'nguy cơ', 'pha chế', 'phục vụ'
        ];

        $hasBusiness = false;
        foreach ($businessKeywords as $bk) {
            if (mb_strpos($normalized, $bk, 0, 'UTF-8') !== false) {
                $hasBusiness = true;
                break;
            }
        }

        if ($hasBusiness) {
            return false;
        }

        // Câu chỉ nêu mốc thời gian hoặc chủ đề không dấu ("con thang 9?", "viec can xu ly")
        $norm = $this->timeResolver()->chuanHoa($q);

        return $this->timeResolver()->moc($q) === null
            && $this->detectTopic($norm) === null
            && !preg_match(self::MAU_VIEC_CAN_XU_LY, $norm)
            && !preg_match('/\b(?:giai trinh|ca mau)\b/', $norm);
    }

    public function resolveConversationContext(string $question, array $history): array
    {
        $context = [
            'last_employee_name' => null,
            'last_employee_id'   => null,
            'last_topic'         => null,
            'last_date'          => null,
            'last_question'      => null,
        ];

        if (empty($history)) {
            return $context;
        }

        // Câu hỏi gần nhất của quản lý có nêu rõ chủ đề, để hiểu câu nối tiếp "còn tuần trước nữa thì sao?"
        for ($i = count($history) - 1; $i >= 0; $i--) {
            $msg = $history[$i];
            if (!is_array($msg) || ($msg['role'] ?? $msg['sender'] ?? 'user') !== 'user') {
                continue;
            }
            $text = (string) ($msg['content'] ?? $msg['text'] ?? '');
            if (trim($text) !== trim($question) && $this->detectTopic($this->timeResolver()->boThoiGian($text)) !== null) {
                $context['last_question'] = $text;
                break;
            }
        }

        $staffList = $this->dataProvider->getStaffList('ACTIVE', 30);

        for ($i = count($history) - 1; $i >= 0; $i--) {
            $msg = $history[$i];
            $text = is_array($msg) ? ($msg['text'] ?? ($msg['content'] ?? '')) : (string)$msg;
            if (trim($text) === '') continue;

            $normalizedText = mb_strtolower($text, 'UTF-8');

            if (!$context['last_employee_name']) {
                foreach ($staffList as $staff) {
                    $staffNameLower = mb_strtolower($staff['ho_ten'], 'UTF-8');
                    $maNvLower = mb_strtolower($staff['ma_nv'], 'UTF-8');

                    if (mb_strpos($normalizedText, $staffNameLower) !== false ||
                        mb_strpos($normalizedText, $maNvLower) !== false) {
                        $context['last_employee_name'] = $staff['ho_ten'];
                        $context['last_employee_id'] = $staff['nhan_vien_id'];
                        break;
                    }
                }
            }
        }

        return $context;
    }

    protected function timeResolver(): ChatbotTimeResolver
    {
        return new ChatbotTimeResolver();
    }

    /** Các mốc thời gian được nhắc trong câu hỏi */
    protected function periodsIn(string $q, Carbon $now): array
    {
        return $this->timeResolver()->phanTich($q, $now, $this->toolRegistry->analytics()->ngayDauDuLieu());
    }

    /** Khoảng ngày được hỏi (mặc định tuần hiện tại). Một ngày lẻ được mở rộng thành tuần chứa ngày đó. */
    public function resolveRequestedWeek(string $q, Carbon $now): array
    {
        $p = $this->periodsIn($q, $now)[0] ?? null;
        $norm = $this->timeResolver()->chuanHoa($q);
        $khoang = fn (string $from, string $to) => $this->dataProvider->formatDate($from) . ' đến ' . $this->dataProvider->formatDate($to);
        $ketQua = fn (string $from, string $to, string $label, bool $explicit, bool $seven = false) => [
            'startDate' => $from, 'endDate' => $to, 'label' => $label, 'isExplicitWeek' => $explicit, 'isSevenDays' => $seven,
        ];

        $sevenFrom = $now->copy()->subDays(6)->toDateString();
        if (str_contains($norm, '7 ngay') && ($p === null || ($p['from'] === $sevenFrom && $p['to'] === $now->toDateString()))) {
            return $ketQua($sevenFrom, $now->toDateString(), "7 ngày qua ({$khoang($sevenFrom, $now->toDateString())})", true, true);
        }

        if ($p !== null && $p['type'] !== 'day') {
            return $ketQua($p['from'], $p['to'], $p['label'], true);
        }

        $d = $p ? Carbon::parse($p['from']) : $now->copy();
        $from = $d->copy()->startOfWeek()->toDateString();
        $to = $d->copy()->endOfWeek()->toDateString();
        if ($from === $now->copy()->startOfWeek()->toDateString()) {
            return $ketQua($from, $to, "tuần này ({$khoang($from, $to)})", $p !== null);
        }

        return $ketQua($from, $to, "tuần chứa ngày {$this->dataProvider->formatDate($d->toDateString())} ({$khoang($from, $to)})", true);
    }

    public function resolveTargetDate(string $q, Carbon $now): array
    {
        foreach ($this->periodsIn($q, $now) as $p) {
            if ($p['type'] === 'day') {
                return ['date' => $p['from'], 'label' => $p['label']];
            }
        }

        $today = $now->toDateString();
        return ['date' => $today, 'label' => 'hôm nay (' . $this->dataProvider->formatDate($today) . ')'];
    }

    /** Chủ đề nghiệp vụ của câu hỏi (so khớp trên chữ không dấu) */
    protected function detectTopic(string $norm): ?string
    {
        $topics = [
            'coverage'   => 'thieu nguoi|thieu nhan su|thieu nhan vien|du nguoi|dinh bien|nhu cau',
            'open_shift' => 'ca mo|ca trong|open shift',
            'exchange'   => 'doi ca',
            'attendance' => 'di tre|tre|di muon|muon|ve som|vang|cham cong|check ?in|check ?out|chuyen can|dung gio|gio lam|so gio|tong gio|bao nhieu gio|gio ra',
            'leave'      => 'nghi|phep',
            'schedule'   => 'lich|ai lam|ai di lam|ca nao|phan cong|xep ca|ca sang|ca chieu|ca toi|may ca|bao nhieu ca',
            'overview'   => 'tinh hinh|tong ket|tong quan|bao cao|danh gia|tom tat|thong ke|hoat dong|the nao|ra sao',
        ];
        foreach ($topics as $topic => $pattern) {
            if (preg_match('/\b(?:' . $pattern . ')\b/', $norm)) {
                return $topic;
            }
        }

        return null;
    }

    protected function isFollowUp(string $q, array $history): bool
    {
        $norm = $this->normalizeText($q);

        return !empty($history)
            && str_word_count($norm) <= 12
            && preg_match('/^(?:con|the|vay|neu)\b|\b(?:thi sao|thi the nao|truoc nua|truoc do)\b/', $norm) === 1;
    }

    /** Nhân viên được nêu trong câu: theo mã, họ tên đầy đủ hoặc tên gọi viết hoa (không trùng) */
    protected function staffMentioned(string $q): ?string
    {
        $norm = ' ' . $this->normalizeText($q) . ' ';
        if (preg_match('/ (nv ?\d+) /', $norm, $m)) {
            return $m[1];
        }
        $staff = $this->dataProvider->getStaffList('ACTIVE', 200);
        foreach ($staff as $s) {
            if (str_contains($norm, ' ' . $this->normalizeText($s['ho_ten']) . ' ')) {
                return $s['ma_nv'];
            }
        }
        $found = [];
        foreach ($staff as $s) {
            $parts = preg_split('/\s+/', trim($s['ho_ten']));
            $ten = end($parts);
            // Bỏ qua từ đầu câu để "Ai", "Ca"... không bị coi là tên người
            if (mb_strlen($ten) > 1 && preg_match('/(?<=\s)' . preg_quote($ten, '/') . '(?![\p{L}])/u', $q)) {
                $found[] = $s['ma_nv'];
            }
        }

        return count($found) === 1 ? $found[0] : null;
    }

    /**
     * Câu hỏi về quá khứ, khoảng dài, so sánh, việc tồn đọng... khi không có mô hình AI.
     * Trả về null để các luật cũ (ngày/tuần hiện tại) xử lý.
     */
    protected function dispatchHistoryIntent(string $q, array $context): ?array
    {
        $now = Carbon::now();
        $norm = $this->timeResolver()->chuanHoa($q);
        $periods = $this->periodsIn($q, $now);
        $weekStart = $now->copy()->startOfWeek()->toDateString();
        $range = fn (array $p) => ['from_date' => $p['from'], 'to_date' => $p['to']];

        if (preg_match(self::MAU_VIEC_CAN_XU_LY, $norm)) {
            return $this->toolRegistry->executeTool('get_pending_actions');
        }
        if (str_contains($norm, 'giai trinh')) {
            return $this->toolRegistry->executeTool('get_attendance_explanations', $periods ? $range($periods[0]) : []);
        }
        if (preg_match('/\b(?:ca mau|cac loai ca|khung gio (?:cac )?ca)\b/', $norm)) {
            return $this->toolRegistry->executeTool('get_shift_templates');
        }
        if (preg_match('/\bchua (?:gui|nop|dang ky)\b.*\b(?:kha dung|ranh|lich dang ky)\b/', $norm)) {
            $monday = $periods ? $periods[0]['from'] : $now->copy()->addWeek()->startOfWeek()->toDateString();
            return $this->toolRegistry->executeTool('get_availability_submission', ['week_monday' => $monday]);
        }

        if (preg_match('/\b(?:so sanh|so voi|tang hay giam)\b/', $norm) && $periods) {
            $a = $periods[0];
            $b = $periods[1] ?? null;
            if ($b === null) {
                // Chỉ nêu một kỳ: đối chiếu kỳ hiện tại cùng loại với kỳ đó
                $thang = $a['type'] === 'month';
                $b = $a;
                $a = [
                    'from' => ($thang ? $now->copy()->startOfMonth() : $now->copy()->startOfWeek())->toDateString(),
                    'to'   => ($thang ? $now->copy()->endOfMonth() : $now->copy()->endOfWeek())->toDateString(),
                ];
            }
            $lastWeek = $now->copy()->subWeek()->startOfWeek()->toDateString();
            $froms = [$a['from'], $b['from']];
            sort($froms);
            // Cặp "tuần này / tuần trước" giữ bảng so sánh lịch quen thuộc
            if ($froms !== [$lastWeek, $weekStart] || ($a['type'] ?? 'week') === 'month') {
                return $this->toolRegistry->executeTool('compare_periods', [
                    'from_date_1' => $a['from'], 'to_date_1' => $a['to'],
                    'from_date_2' => $b['from'], 'to_date_2' => $b['to'],
                ]);
            }
            return null;
        }

        $topic = $this->detectTopic($this->timeResolver()->boThoiGian($q, $now));
        $followUp = false;
        if (!empty($context['last_question']) && ($topic === null || $topic === 'overview') && $this->isFollowUp($q, [1])) {
            $previous = $this->detectTopic($this->timeResolver()->boThoiGian($context['last_question'], $now));
            if ($previous !== null) {
                $topic = $previous;
                $followUp = true;
                $periods = $periods ?: $this->periodsIn($context['last_question'], $now);
            }
        }

        $p = $periods[0] ?? null;
        $isHistory = $p !== null
            && !str_contains($norm, '7 ngay')
            && ($p['to'] < $weekStart || in_array($p['type'], ['month', 'year', 'all'], true) || ($p['type'] === 'range' && $p['from'] < $weekStart));
        if ($p === null || (!$isHistory && !$followUp)) {
            return null;
        }

        $staff = $this->staffMentioned($q);
        if ($staff === null && $followUp && !empty($context['last_question'])) {
            $staff = $this->staffMentioned($context['last_question']);
        }
        if ($staff === null && !empty($context['last_employee_id']) && preg_match('/\b(?:ban ay|anh ay|chi ay|co ay|nguoi do|nhan vien do)\b/', $norm)) {
            $staff = 'NV' . $context['last_employee_id'];
        }
        // Câu nối tiếp về một ngày gần đây của một người ("còn ngày mai?") đã có luật cũ trả lời trực tiếp
        if (!$isHistory && $staff !== null && $p['type'] === 'day') {
            return null;
        }
        if (!$isHistory && $topic === 'schedule' && $p['type'] === 'day') {
            return $this->toolRegistry->executeTool('get_schedule_by_date', ['date' => $p['from']]);
        }
        if ($staff !== null) {
            return $this->toolRegistry->executeTool('get_employee_history', ['query' => $staff] + $range($p));
        }

        // Báo cáo điều hành của đúng một tuần đã có mẫu hiển thị riêng
        $motTuan = $p['type'] === 'week' || ($p['type'] === 'range' && Carbon::parse($p['from'])->isMonday()
            && Carbon::parse($p['from'])->addDays(6)->toDateString() === $p['to']);
        if ($motTuan && preg_match('/\b(?:bao cao dieu hanh|bao cao tuan|workforce report)\b/', $norm)) {
            return null;
        }
        if (preg_match('/\b(?:chua duoc phan cong|chua co ca|chua xep ca)\b/', $norm)) {
            return null;
        }
        // Xếp hạng đi trễ đã có mẫu riêng
        if (preg_match('/\b(?:tre|muon)\b.*\bnhieu nhat\b|\bhay (?:di )?(?:tre|muon)\b|\bthuong xuyen (?:di )?(?:tre|muon)\b/', $norm)) {
            return $this->toolRegistry->executeTool('get_top_late_staff', $range($p) + ['limit' => 5]);
        }

        $tools = [
            'coverage'   => 'get_staffing_coverage',
            'open_shift' => 'get_open_shift_history',
            'exchange'   => 'get_shift_exchange_history',
            'attendance' => 'get_attendance_report',
            'leave'      => 'get_leave_report',
            'schedule'   => 'get_schedule_by_range',
            'overview'   => 'get_period_overview',
        ];
        if ($topic === 'schedule' && $p['type'] === 'day') {
            return null;
        }

        return $this->toolRegistry->executeTool($tools[$topic ?? 'overview'], $range($p));
    }

    /**
     * Fallback NLU & Dispatcher: Lập kế hoạch và thực thi công cụ khi không gọi Gemini API
     */
    public function dispatchBusinessIntentFallback(string $q, array $context): ?array
    {
        $history = $this->dispatchHistoryIntent($q, $context);
        if ($history !== null) {
            return $history;
        }

        $normalized = mb_strtolower($q, 'UTF-8');
        $now = Carbon::now();
        $today = $now->toDateString();

        $weekRes = $this->resolveRequestedWeek($q, $now);
        $startOfWeek = $weekRes['startDate'];
        $endOfWeek = $weekRes['endDate'];
        $weekLabel = $weekRes['label'];

        $dateRes = $this->resolveTargetDate($q, $now);
        $targetDate = $dateRes['date'];
        $dateLabel = $dateRes['label'];

        // Khoảng dùng cho danh sách (nghỉ, đi trễ, ca thiếu...): hỏi đúng một ngày thì chỉ lấy ngày đó
        $period = $this->periodsIn($q, $now)[0] ?? null;
        [$from, $to] = ($period && $period['type'] === 'day') ? [$period['from'], $period['to']] : [$startOfWeek, $endOfWeek];

        // Xác định nhân viên
        $targetStaff = null;
        $allStaff = $this->dataProvider->getStaffList('ACTIVE', 50);

        foreach ($allStaff as $st) {
            $stNameLower = mb_strtolower($st['ho_ten'], 'UTF-8');
            $stMaLower = mb_strtolower($st['ma_nv'], 'UTF-8');

            if (mb_strpos($normalized, $stNameLower) !== false || mb_strpos($normalized, $stMaLower) !== false) {
                $targetStaff = $st;
                break;
            }
        }

        if ($targetStaff === null && !empty($context['last_employee_id'])) {
            $pronouns = ['bạn ấy', 'ban ay', 'nhân viên đó', 'nhan vien do', 'người đó', 'nguoi do', 'anh ấy', 'anh ay', 'cô ấy', 'co ay', 'họ', 'ho'];
            $hasPronoun = false;
            foreach ($pronouns as $pn) {
                if (mb_strpos($normalized, $pn) !== false) {
                    $hasPronoun = true;
                    break;
                }
            }

            $isFollowUp = (
                mb_strpos($normalized, 'còn ngày mai') !== false ||
                mb_strpos($normalized, 'thế ngày mai') !== false ||
                mb_strpos($normalized, 'còn thứ') !== false ||
                mb_strpos($normalized, 'thế thứ') !== false ||
                mb_strpos($normalized, 'làm ca nào') !== false ||
                mb_strpos($normalized, 'mấy ca') !== false ||
                mb_strpos($normalized, 'có đi trễ') !== false
            );

            if ($hasPronoun || $isFollowUp) {
                $targetStaff = $this->dataProvider->findStaffByNameOrCode("NV{$context['last_employee_id']}");
            }
        }

        // 0. BÁO CÁO 7 NGÀY
        if ($weekRes['isSevenDays'] || mb_strpos($normalized, '7 ngày') !== false || mb_strpos($normalized, '7 ngay') !== false) {
            return $this->toolRegistry->executeTool('get_seven_days_summary', [
                'start_date' => $startOfWeek,
                'end_date'   => $endOfWeek,
            ]);
        }

        // BÁO CÁO TUẦN ĐIỀU HÀNH
        $isWorkforceReport = (
            mb_strpos($normalized, 'báo cáo điều hành') !== false ||
            mb_strpos($normalized, 'bao cao dieu hanh') !== false ||
            mb_strpos($normalized, 'weekly workforce') !== false ||
            mb_strpos($normalized, 'workforce report') !== false ||
            mb_strpos($normalized, 'báo cáo tuần') !== false ||
            mb_strpos($normalized, 'bao cao tuan') !== false ||
            mb_strpos($normalized, 'tổng kết tuần') !== false ||
            mb_strpos($normalized, 'tong ket tuan') !== false ||
            mb_strpos($normalized, 'tóm tắt tuần') !== false ||
            mb_strpos($normalized, 'tom tat tuan') !== false ||
            mb_strpos($normalized, 'tóm tắt tình hình') !== false ||
            mb_strpos($normalized, 'tom tat tinh hinh') !== false
        );

        if ($isWorkforceReport) {
            return $this->toolRegistry->executeTool('get_weekly_workforce_report', [
                'start_date'   => $startOfWeek,
                'end_date'     => $endOfWeek,
                'period_label' => $weekLabel,
            ]);
        }

        // 1. SO SÁNH LỊCH 2 TUẦN
        if (mb_strpos($normalized, 'so sánh') !== false || mb_strpos($normalized, 'so sanh') !== false) {
            $prevWeekMonday = $now->copy()->subWeek()->startOfWeek()->toDateString();
            $currWeekMonday = $now->copy()->startOfWeek()->toDateString();
            return $this->toolRegistry->executeTool('compare_weekly_schedules', [
                'week1_monday' => $currWeekMonday,
                'week2_monday' => $prevWeekMonday,
            ]);
        }

        // 2. CHẨN ĐOÁN THIẾU NHÂN SỰ
        $isWhyShortage = (
            (mb_strpos($normalized, 'tại sao') !== false || mb_strpos($normalized, 'tai sao') !== false || mb_strpos($normalized, 'nguyên nhân') !== false) &&
            (mb_strpos($normalized, 'thiếu') !== false || mb_strpos($normalized, 'thieu') !== false)
        );

        if ($isWhyShortage) {
            return $this->toolRegistry->executeTool('diagnose_workforce_shortage', ['date' => $targetDate]);
        }

        // 3. NHÂN VIÊN CHƯA ĐƯỢC XẾP CA
        if (mb_strpos($normalized, 'chưa được phân công') !== false || mb_strpos($normalized, 'chua duoc phan cong') !== false ||
            mb_strpos($normalized, 'chưa có ca') !== false || mb_strpos($normalized, 'chua co ca') !== false ||
            mb_strpos($normalized, 'chưa xếp ca') !== false || mb_strpos($normalized, 'chua xep ca') !== false) {
            return $this->toolRegistry->executeTool('get_unassigned_staff', ['week_monday' => $startOfWeek]);
        }

        // 4. CÂU HỎI VỀ 1 NHÂN VIÊN CỤ THỂ
        if ($targetStaff !== null) {
            if (mb_strpos($normalized, 'bao nhiêu giờ') !== false || mb_strpos($normalized, 'tổng giờ') !== false || mb_strpos($normalized, 'giờ làm') !== false) {
                $profile = $this->dataProvider->getStaffWorkProfile($targetStaff['nhan_vien_id'], $startOfWeek, $endOfWeek);
                return [
                    'topic' => 'SINGLE_EMPLOYEE_HOURS',
                    'title' => "Tổng giờ làm việc của nhân viên {$targetStaff['ho_ten']} ({$weekLabel})",
                    'data'  => $profile,
                ];
            }

            if (mb_strpos($normalized, 'đi trễ') !== false || mb_strpos($normalized, 'trễ') !== false) {
                $profile = $this->dataProvider->getStaffWorkProfile($targetStaff['nhan_vien_id'], $startOfWeek, $endOfWeek);
                return [
                    'topic' => 'SINGLE_EMPLOYEE_ATTENDANCE',
                    'title' => "Tình hình chấm công của nhân viên {$targetStaff['ho_ten']}",
                    'data'  => $profile,
                ];
            }

            $isSpecificDayCheck = ($period && $period['type'] === 'day') || (
                mb_strpos($normalized, 'hôm nay') !== false ||
                mb_strpos($normalized, 'ngày mai') !== false ||
                mb_strpos($normalized, 'mai') !== false ||
                mb_strpos($normalized, 'thứ') !== false
            );

            if ($isSpecificDayCheck) {
                $shifts = $this->dataProvider->getStaffSchedule($targetStaff['nhan_vien_id'], $targetDate, $targetDate);
                return [
                    'topic' => 'SINGLE_EMPLOYEE',
                    'title' => "Lịch làm việc của {$targetStaff['ho_ten']} {$dateLabel}",
                    'staff' => $targetStaff,
                    'date'  => $dateLabel,
                    'data'  => $shifts,
                ];
            }

            $profile = $this->dataProvider->getStaffWorkProfile($targetStaff['nhan_vien_id'], $startOfWeek, $endOfWeek);
            return [
                'topic' => 'SINGLE_EMPLOYEE',
                'title' => "Thông tin công việc và lịch trực của {$targetStaff['ho_ten']}",
                'data'  => $profile,
            ];
        }

        // 5. CA MỞ CHƯA CÓ NGƯỜI ĐĂNG KÝ
        if (mb_strpos($normalized, 'chưa có người đăng ký') !== false || mb_strpos($normalized, 'chua co nguoi dang ky') !== false ||
            mb_strpos($normalized, 'chưa ai nhận') !== false || mb_strpos($normalized, 'chua ai nhan') !== false) {
            return $this->toolRegistry->executeTool('get_open_shifts', [
                'from_date'      => $from,
                'to_date'        => $to,
                'only_unclaimed' => true,
            ]);
        }

        // 6. CA TRỐNG / THIẾU NGƯỜI
        $isShortageShifts = (
            mb_strpos($normalized, 'thiếu người') !== false ||
            mb_strpos($normalized, 'thieu nguoi') !== false ||
            mb_strpos($normalized, 'ca trống') !== false ||
            mb_strpos($normalized, 'ca trong') !== false ||
            mb_strpos($normalized, 'open shift') !== false ||
            mb_strpos($normalized, 'chưa đủ người') !== false ||
            mb_strpos($normalized, 'chua du nguoi') !== false ||
            mb_strpos($normalized, 'thiếu nhân sự') !== false
        );

        if ($isShortageShifts) {
            return $this->toolRegistry->executeTool('get_open_shifts', [
                'from_date'      => $from,
                'to_date'        => $to,
                'only_unclaimed' => false,
            ]);
        }

        // 7. ĐĂNG KÝ CA KHẢ DỤNG
        $isAvailability = (
            mb_strpos($normalized, 'đăng ký ca') !== false ||
            mb_strpos($normalized, 'dang ky ca') !== false ||
            mb_strpos($normalized, 'đăng ký làm') !== false ||
            mb_strpos($normalized, 'dang ky lam') !== false ||
            mb_strpos($normalized, 'khả dụng') !== false ||
            mb_strpos($normalized, 'kha dung') !== false ||
            mb_strpos($normalized, 'chủ nhật') !== false ||
            mb_strpos($normalized, 'chu nhat') !== false ||
            mb_strpos($normalized, 'thứ 7') !== false ||
            mb_strpos($normalized, 'thứ bảy') !== false ||
            mb_strpos($normalized, 'thu bay') !== false ||
            mb_strpos($normalized, 'ai rảnh') !== false ||
            mb_strpos($normalized, 'ai ranh') !== false
        );

        if ($isAvailability && (mb_strpos($normalized, 'đăng ký') !== false || mb_strpos($normalized, 'khả dụng') !== false || mb_strpos($normalized, 'rảnh') !== false || mb_strpos($normalized, 'chủ nhật') !== false)) {
            $isSunday = (mb_strpos($normalized, 'chủ nhật') !== false || mb_strpos($normalized, 'chu nhat') !== false);
            $isSaturday = (mb_strpos($normalized, 'thứ 7') !== false || mb_strpos($normalized, 'thứ bảy') !== false || mb_strpos($normalized, 'thu bay') !== false);
            $dayDow = $isSunday ? 1 : ($isSaturday ? 7 : 1);

            return $this->toolRegistry->executeTool('get_staff_availability', ['day_of_week' => $dayDow]);
        }

        // 8. CƠ SỞ TẠO LỊCH
        $isScheduleExplanation = (
            mb_strpos($normalized, 'cơ sở tạo lịch') !== false ||
            mb_strpos($normalized, 'co so tao lich') !== false ||
            mb_strpos($normalized, 'nguyên tắc xếp lịch') !== false ||
            mb_strpos($normalized, 'nguyen tac xep lich') !== false ||
            mb_strpos($normalized, 'tiêu chí xếp lịch') !== false ||
            mb_strpos($normalized, 'tại sao xếp lịch') !== false ||
            mb_strpos($normalized, 'tai sao xep lich') !== false ||
            mb_strpos($normalized, 'thuật toán xếp lịch') !== false ||
            mb_strpos($normalized, 'ràng buộc xếp lịch') !== false ||
            mb_strpos($normalized, 'căn cứ tạo lịch') !== false
        );

        if ($isScheduleExplanation) {
            return $this->toolRegistry->executeTool('get_schedule_constraints');
        }

        // 9. ĐỀ XUẤT NGƯỜI THAY THẾ
        $isReplacementGuidance = (
            mb_strpos($normalized, 'đề xuất người thay') !== false ||
            mb_strpos($normalized, 'de xuat nguoi thay') !== false ||
            mb_strpos($normalized, 'gợi ý thay ca') !== false ||
            mb_strpos($normalized, 'goi y thay ca') !== false ||
            mb_strpos($normalized, 'tìm người thay') !== false ||
            mb_strpos($normalized, 'tim nguoi thay') !== false ||
            mb_strpos($normalized, 'ai có thể thay ca') !== false ||
            mb_strpos($normalized, 'ai thay thế') !== false ||
            mb_strpos($normalized, 'gợi ý nhân viên thay') !== false
        );

        if ($isReplacementGuidance) {
            return $this->toolRegistry->executeTool('get_replacement_guidance');
        }

        // 10. ĐƠN NGHỈ ĐANG CHỜ DUYỆT
        $isPendingLeaves = (
            (mb_strpos($normalized, 'chờ duyệt') !== false || mb_strpos($normalized, 'cho duyet') !== false || mb_strpos($normalized, 'đang chờ') !== false || mb_strpos($normalized, 'bao nhiêu đơn') !== false || mb_strpos($normalized, 'bao nhiêu yêu cầu') !== false) &&
            (mb_strpos($normalized, 'nghỉ') !== false || mb_strpos($normalized, 'nghi') !== false || mb_strpos($normalized, 'phép') !== false || mb_strpos($normalized, 'phep') !== false)
        );

        if ($isPendingLeaves) {
            return $this->toolRegistry->executeTool('get_pending_leaves');
        }

        // 11. AI NGHỈ HÔM NAY / NGHỈ PHÉP
        if (mb_strpos($normalized, 'nghỉ') !== false || mb_strpos($normalized, 'nghi') !== false ||
            mb_strpos($normalized, 'phép') !== false || mb_strpos($normalized, 'phep') !== false ||
            mb_strpos($normalized, 'vắng') !== false || mb_strpos($normalized, 'vang') !== false) {

            $isToday = (mb_strpos($normalized, 'hôm nay') !== false || mb_strpos($normalized, 'hom nay') !== false);
            if ($isToday) {
                return $this->toolRegistry->executeTool('get_active_leaves_today', ['date' => $today]);
            }

            if ($period && $period['type'] === 'day') {
                return $this->toolRegistry->executeTool('get_active_leaves_today', ['date' => $period['from']]);
            }

            return $this->toolRegistry->executeTool('get_leaves_by_range', [
                'from_date' => $from,
                'to_date'   => $to,
            ]);
        }

        // 12. TỔNG SỐ LƯỢT CHẤM CÔNG
        $isTotalAttendance = (
            mb_strpos($normalized, 'bao nhiêu lượt chấm công') !== false ||
            mb_strpos($normalized, 'tổng lượt chấm công') !== false ||
            mb_strpos($normalized, 'số lượt chấm công') !== false ||
            mb_strpos($normalized, 'tổng số chấm công') !== false ||
            mb_strpos($normalized, 'thống kê chấm công') !== false ||
            mb_strpos($normalized, 'bao nhiêu lượt check-in') !== false
        );

        if ($isTotalAttendance) {
            return $this->toolRegistry->executeTool('get_today_attendance_summary', ['date' => $targetDate]);
        }

        // 13. TOP NHÂN VIÊN ĐI TRỄ NHẤT THÁNG
        if ((mb_strpos($normalized, 'tháng') !== false || mb_strpos($normalized, 'thang') !== false) &&
            (mb_strpos($normalized, 'trễ nhiều nhất') !== false || mb_strpos($normalized, 'tre nhieu nhat') !== false)) {

            return $this->toolRegistry->executeTool('get_top_late_staff', [
                'from_date' => $now->copy()->startOfMonth()->toDateString(),
                'to_date'   => $now->copy()->endOfMonth()->toDateString(),
                'limit'     => 5,
            ]);
        }

        // 14. ĐI TRỄ / THIẾU GIỜ RA
        if (mb_strpos($normalized, 'trễ') !== false || mb_strpos($normalized, 'tre') !== false ||
            mb_strpos($normalized, 'muộn') !== false || mb_strpos($normalized, 'muon') !== false ||
            mb_strpos($normalized, 'thiếu giờ ra') !== false || mb_strpos($normalized, 'chưa ra') !== false ||
            mb_strpos($normalized, 'giờ ra') !== false) {

            return $this->toolRegistry->executeTool('get_late_attendance_list', [
                'from_date' => $from,
                'to_date'   => $to,
            ]);
        }

        // 15. TỔNG HỢP GIỜ LÀM VIỆC
        if (mb_strpos($normalized, 'giờ làm') !== false || mb_strpos($normalized, 'gio lam') !== false ||
            mb_strpos($normalized, 'tổng giờ') !== false || mb_strpos($normalized, 'tong gio') !== false ||
            mb_strpos($normalized, 'thời gian làm việc') !== false || mb_strpos($normalized, 'bao nhiêu giờ') !== false) {

            return $this->toolRegistry->executeTool('get_work_hours_summary', [
                'from_date' => $from,
                'to_date'   => $to,
            ]);
        }

        // 16. LỊCH LÀM VIỆC THEO NGÀY
        $isScheduleQuery = (
            mb_strpos($normalized, 'lịch') !== false ||
            mb_strpos($normalized, 'ai làm') !== false ||
            mb_strpos($normalized, 'ai đi làm') !== false ||
            mb_strpos($normalized, 'ca làm việc') !== false ||
            mb_strpos($normalized, 'ca làm') !== false ||
            mb_strpos($normalized, 'ca nào') !== false ||
            mb_strpos($normalized, 'ca trực') !== false ||
            mb_strpos($normalized, 'ca gì') !== false ||
            mb_strpos($normalized, 'ca tối') !== false ||
            mb_strpos($normalized, 'ca sáng') !== false ||
            mb_strpos($normalized, 'ca chiều') !== false ||
            (mb_strpos($normalized, 'hôm nay') !== false && mb_strpos($normalized, 'ca') !== false) ||
            (mb_strpos($normalized, 'ngày mai') !== false && mb_strpos($normalized, 'ca') !== false)
        );

        if ($isScheduleQuery) {
            $shiftNameFilter = null;
            if (mb_strpos($normalized, 'ca tối') !== false || mb_strpos($normalized, 'tối') !== false) {
                $shiftNameFilter = 'Tối';
            } elseif (mb_strpos($normalized, 'ca sáng') !== false || mb_strpos($normalized, 'sáng') !== false) {
                $shiftNameFilter = 'Sáng';
            } elseif (mb_strpos($normalized, 'ca chiều') !== false || mb_strpos($normalized, 'chiều') !== false) {
                $shiftNameFilter = 'Chiều';
            }

            return $this->toolRegistry->executeTool('get_schedule_by_date', [
                'date'       => $targetDate,
                'shift_name' => $shiftNameFilter,
            ]);
        }

        // 17. DANH SÁCH NHÂN VIÊN
        if (mb_strpos($normalized, 'danh sách nhân viên') !== false || mb_strpos($normalized, 'danh sach nhan vien') !== false ||
            mb_strpos($normalized, 'tất cả nhân viên') !== false || mb_strpos($normalized, 'có bao nhiêu nhân viên') !== false) {

            return $this->toolRegistry->executeTool('get_staff_list', ['status' => 'ACTIVE', 'limit' => 30]);
        }

        return null;
    }

    /**
     * Định dạng kết quả từ dữ liệu MySQL sang cấu trúc blocks trực quan
     */
    public function formatDatabaseResponse(array $topicData): array
    {
        $topic = $topicData['topic'] ?? '';
        $title = $topicData['title'] ?? 'Thông tin tra cứu';
        $data = $topicData['data'] ?? [];

        switch ($topic) {
            case 'REPORT':
                return $this->formatReport($title, $data);

            case 'WEEKLY_SUMMARY':
                return [
                    'text' => "Báo cáo tổng kết 7 ngày qua: Đã phân công {$data['shifts_assigned']} ca trực, ghi nhận tỷ lệ đúng giờ đạt {$data['punctuality_rate']}%.",
                    'blocks' => [
                        [
                            'type' => 'text',
                            'text' => "### {$title}\nThống kê và đánh giá tình hình thực hiện công việc của nhân viên trong 7 ngày qua."
                        ],
                        [
                            'type' => 'stats',
                            'title' => 'Chỉ số 7 ngày qua',
                            'items' => [
                                ['label' => 'Tổng nhân sự (Staff)', 'value' => (string)$data['total_staff'], 'change' => '100% Staff', 'changeType' => 'positive'],
                                ['label' => 'Tổng ca phân công', 'value' => (string)$data['shifts_assigned'], 'change' => 'Đã phân công', 'changeType' => 'positive'],
                                ['label' => 'Ca thiếu người', 'value' => (string)$data['shortage_shifts'], 'change' => $data['shortage_shifts'] > 0 ? 'Cần bổ sung' : 'Đủ', 'changeType' => $data['shortage_shifts'] > 0 ? 'negative' : 'positive'],
                                ['label' => 'Tỷ lệ đúng giờ', 'value' => "{$data['punctuality_rate']}%", 'change' => 'Chấm công', 'changeType' => 'positive'],
                            ]
                        ],
                        [
                            'type' => 'chart',
                            'chartType' => 'bar_completion',
                            'title' => 'Số ca hoàn thành của nhân viên',
                            'data' => $data['chart_completion']
                        ],
                        [
                            'type' => 'chart',
                            'chartType' => 'bar_late',
                            'title' => 'Số lần đi trễ trong 7 ngày',
                            'data' => $data['chart_late']
                        ],
                        [
                            'type' => 'chart',
                            'chartType' => 'bar_hours',
                            'title' => 'Tổng giờ làm việc thực tế',
                            'data' => $data['chart_hours']
                        ],
                        [
                            'type' => 'table',
                            'title' => 'Bảng tổng hợp nhân sự',
                            'columns' => ['Mã NV', 'Họ tên', 'Vị trí', 'Số ca làm', 'Tổng giờ thực tế'],
                            'rows' => array_map(fn($r) => [
                                $r['ma_nv'],
                                $r['ho_ten'],
                                $r['vi_tri'],
                                (string)$r['so_ca'],
                                number_format($r['tong_gio'], 1)
                            ], $data['top_staff'])
                        ],
                        [
                            'type' => 'insight',
                            'title' => 'Đánh giá điều hành',
                            'text' => 'Tình hình nhân sự trong 7 ngày qua nhìn chung ổn định. Cần duy trì kiểm soát giờ giấc chấm công.',
                            'tone' => 'info'
                        ]
                    ],
                    'suggestions' => ['Ai thường xuyên đi trễ?', 'Ca nào đang thiếu người?']
                ];

            case 'WEEKLY_WORKFORCE_REPORT':
                return [
                    'text' => "Báo cáo điều hành nhân sự tuần {$data['period']}: Tổng số {$data['total_staff']} nhân viên STAFF, đã phân công {$data['shifts_assigned']} ca trực, ghi nhận {$data['shortage_shifts']} ca thiếu người và đạt tỷ lệ đúng giờ {$data['punctuality_rate']}%.",
                    'blocks' => [
                        [
                            'type' => 'text',
                            'text' => "### {$title}\nThống kê hoạt động điều hành nhân sự toàn bộ nhân viên vai trò STAFF trong hệ thống."
                        ],
                        [
                            'type' => 'stats',
                            'title' => 'Chỉ số nhân sự chủ chốt',
                            'items' => [
                                ['label' => 'Tổng nhân sự (Staff)', 'value' => (string)$data['total_staff'], 'change' => '100% Staff', 'changeType' => 'positive'],
                                ['label' => 'Tổng ca phân công', 'value' => (string)$data['shifts_assigned'], 'change' => 'Đã duyệt', 'changeType' => 'positive'],
                                ['label' => 'Số ca thiếu người', 'value' => (string)$data['shortage_shifts'], 'change' => $data['shortage_shifts'] > 0 ? 'Cần bổ sung' : 'Đủ quân số', 'changeType' => $data['shortage_shifts'] > 0 ? 'negative' : 'positive'],
                                ['label' => 'Tỷ lệ đúng giờ', 'value' => "{$data['punctuality_rate']}%", 'change' => 'Chấm công', 'changeType' => $data['punctuality_rate'] >= 90 ? 'positive' : 'negative'],
                            ]
                        ],
                        [
                            'type' => 'chart',
                            'chartType' => 'bar_shifts_by_day',
                            'title' => 'Phân bố ca làm việc theo từng ngày trong tuần',
                            'data' => $data['chart_shifts']
                        ],
                        [
                            'type' => 'table',
                            'title' => 'Top 5 nhân sự cống hiến nhiều giờ làm nhất',
                            'columns' => ['Mã NV', 'Họ tên', 'Vị trí', 'Số ca làm', 'Tổng giờ thực tế'],
                            'rows' => array_map(fn($r) => [
                                $r['ma_nv'],
                                $r['ho_ten'],
                                $r['vi_tri'],
                                (string)$r['so_ca'],
                                number_format($r['tong_gio'], 1)
                            ], $data['top_staff'])
                        ],
                        [
                            'type' => 'insight',
                            'title' => 'Khuyến nghị điều hành',
                            'text' => $data['shortage_shifts'] > 0
                                ? "Phát hiện {$data['shortage_shifts']} ca trực còn thiếu người. Quản lý nên mở ca trực mở (Open Shifts) hoặc phân bổ nhân viên có số giờ thấp để cân đối tải làm việc."
                                : "Định biên nhân sự trong tuần được đảm bảo tốt. Tỷ lệ đúng giờ đạt mức khả quan ({$data['punctuality_rate']}%).",
                            'tone' => $data['shortage_shifts'] > 0 ? 'warning' : 'success'
                        ]
                    ],
                    'suggestions' => [
                        'Ca nào đang thiếu người?',
                        'Ai thường xuyên đi trễ?',
                        'Ai nghỉ tuần này?',
                        'So sánh lịch tuần này và tuần trước'
                    ]
                ];

            case 'SCHEDULE_COMPARISON':
                $w1 = $data['week1'];
                $w2 = $data['week2'];
                $diff = $data['chenh_lech'];
                return [
                    'text' => "So sánh lịch: Tuần hiện tại ({$w1['range']}) có {$w1['tong_ca']} ca trực ({$diff['tong_ca']} ca so với tuần trước).",
                    'blocks' => [
                        [
                            'type' => 'text',
                            'text' => "### {$title}\nĐối chiếu chỉ số phân công nhân sự giữa 2 tuần."
                        ],
                        [
                            'type' => 'table',
                            'title' => 'Bảng đối chiếu 2 kỳ lịch',
                            'columns' => ['Chỉ số so sánh', "Tuần này ({$w1['range']})", "Tuần trước ({$w2['range']})", 'Chênh lệch'],
                            'rows' => [
                                ['Tổng số ca phân công', (string)$w1['tong_ca'], (string)$w2['tong_ca'], ($diff['tong_ca'] >= 0 ? '+' : '') . $diff['tong_ca']],
                                ['Số nhân viên tham gia', (string)$w1['so_nhan_su'], (string)$w2['so_nhan_su'], ($diff['so_nhan_su'] >= 0 ? '+' : '') . $diff['so_nhan_su']],
                                ['Số ca trống / mở', (string)$w1['so_ca_trong'], (string)$w2['so_ca_trong'], ($diff['so_ca_trong'] >= 0 ? '+' : '') . $diff['so_ca_trong']],
                            ]
                        ]
                    ],
                    'suggestions' => ['Ca nào đang thiếu người?', 'Tuần này ai chưa được phân công?']
                ];

            case 'SHORTAGE_DIAGNOSTIC':
                $causes = implode(' ', $data['nguyen_nhan_chinh']);
                return [
                    'text' => "Chẩn đoán ngày {$data['ngay']}: Thiếu tổng cộng {$data['tong_thieu']} nhân sự. Nguyên nhân: {$causes}",
                    'blocks' => [
                        [
                            'type' => 'text',
                            'text' => "### {$title}\nTổng số vị trí còn thiếu: **{$data['tong_thieu']}** nhân sự."
                        ],
                        [
                            'type' => 'table',
                            'title' => 'Chi tiết ca trực thiếu người',
                            'columns' => ['Ca trực', 'Thời gian', 'Vị trí', 'Nhu cầu', 'Đã có', 'Thiếu'],
                            'rows' => array_map(fn($r) => [
                                $r['ten_ca'],
                                $r['thoi_gian'],
                                $r['vi_tri'],
                                (string)$r['nhu_cau'],
                                (string)$r['da_co'],
                                "Thiếu {$r['con_thieu']} người",
                            ], $data['ca_thieu'])
                        ],
                        [
                            'type' => 'insight',
                            'title' => 'Nguyên nhân chính',
                            'text' => $causes ?: 'Không phát hiện thiếu hụt nghiêm trọng trong ngày.',
                            'tone' => $data['tong_thieu'] > 0 ? 'warning' : 'success'
                        ],
                        [
                            'type' => 'actions',
                            'title' => 'Thao tác điều hành nhanh',
                            'items' => [
                                ['label' => 'Mở ca trực mở (Open Shifts)', 'url' => '/manager/open-shifts'],
                                ['label' => 'Xem đơn xin nghỉ phép', 'url' => '/manager/leave'],
                            ]
                        ]
                    ],
                    'suggestions' => ['Ai có thể thay ca?', 'Ca mở nào chưa có người đăng ký?']
                ];

            case 'UNASSIGNED_STAFF':
                $count = count($data);
                if ($count === 0) {
                    return [
                        'text' => 'Tất cả nhân viên vai trò STAFF đang hoạt động đều đã được phân công ít nhất một ca làm việc trong tuần này.',
                        'blocks' => [
                            ['type' => 'text', 'text' => 'Tất cả nhân viên vai trò STAFF đang hoạt động đều đã được phân công ít nhất một ca làm việc trong tuần này.']
                        ],
                        'suggestions' => ['Ca nào đang thiếu người?', 'Tổng hợp giờ làm tuần này']
                    ];
                }

                return [
                    'text' => "Có {$count} nhân viên vai trò STAFF chưa được phân công bất kỳ ca làm việc nào trong tuần này.",
                    'blocks' => [
                        [
                            'type' => 'text',
                            'text' => "### {$title}\nDanh sách nhân viên chưa có lịch trực trong tuần:"
                        ],
                        [
                            'type' => 'table',
                            'title' => 'Nhân viên chưa xếp ca',
                            'columns' => ['Mã NV', 'Họ và tên', 'Vị trí', 'Hợp đồng', 'Tình trạng'],
                            'rows' => array_map(fn($r) => [
                                $r['ma_nv'],
                                $r['ho_ten'],
                                $r['vi_tri'],
                                $r['loai_hop_dong'],
                                $r['tinh_trang'],
                            ], $data)
                        ],
                        [
                            'type' => 'insight',
                            'title' => 'Gợi ý điều phối',
                            'text' => 'Quản lý có thể ưu tiên phân công những nhân viên này vào các ca đang mở hoặc thiếu người để đảm bảo công bằng giờ làm việc.',
                            'tone' => 'info'
                        ]
                    ],
                    'suggestions' => ['Ca nào đang thiếu người?', 'Ai đăng ký làm Chủ nhật?']
                ];

            case 'OPEN_SHIFTS_UNCLAIMED':
                $count = count($data);
                if ($count === 0) {
                    return [
                        'text' => 'Hiện tại tất cả các ca mở đều đã có nhân viên đăng ký nhận ca.',
                        'blocks' => [
                            ['type' => 'text', 'text' => 'Hiện tại tất cả các ca mở đều đã có nhân viên đăng ký nhận ca.']
                        ],
                        'suggestions' => ['Ca nào đang thiếu người?', 'Lịch làm việc hôm nay']
                    ];
                }

                return [
                    'text' => "Hiện có {$count} ca trực mở chưa có bất kỳ nhân viên nào đăng ký nhận ca.",
                    'blocks' => [
                        [
                            'type' => 'text',
                            'text' => "### {$title}\nDanh sách ca mở hoàn toàn chưa có người nhận:"
                        ],
                        [
                            'type' => 'table',
                            'title' => 'Ca mở chưa nhận',
                            'columns' => ['Ngày làm', 'Ca trực', 'Thời gian', 'Vị trí', 'Số lượng cần', 'Đã nhận', 'Còn thiếu', 'Hạn đăng ký'],
                            'rows' => array_map(fn($r) => [
                                $r['ngay_lam'],
                                $r['ten_ca'],
                                $r['thoi_gian'],
                                $r['vi_tri'],
                                (string)$r['can'],
                                (string)$r['da_nhan'],
                                "Thiếu {$r['con_thieu']} người",
                                $r['han_dang_ky'],
                            ], $data)
                        ]
                    ],
                    'suggestions' => ['Tuần này ai chưa được phân công?', 'Ai rảnh ngày mai?']
                ];

            case 'SHORTAGE_SHIFTS':
                $count = count($data);
                if ($count === 0) {
                    return [
                        'text' => 'Hiện tại không có ca trực nào bị thiếu người hoặc đang mở trong hệ thống.',
                        'blocks' => [
                            ['type' => 'text', 'text' => 'Hiện tại không có ca trực nào bị thiếu người hoặc đang mở trong hệ thống.']
                        ],
                        'suggestions' => ['Lịch làm việc hôm nay', 'Ai nghỉ tuần này?']
                    ];
                }

                return [
                    'text' => "Hệ thống ghi nhận {$count} ca trực đang thiếu người hoặc đang mở tiếp nhận đăng ký.",
                    'blocks' => [
                        [
                            'type' => 'text',
                            'text' => "### {$title}\nDanh sách chi tiết các ca trực cần bổ sung nhân sự:"
                        ],
                        [
                            'type' => 'table',
                            'title' => 'Ca trực thiếu người',
                            'columns' => ['Ngày làm', 'Ca trực', 'Thời gian', 'Vị trí', 'Cần', 'Đã có', 'Còn thiếu', 'Trạng thái'],
                            'rows' => array_map(fn($r) => [
                                $r['ngay_lam'],
                                $r['ten_ca'],
                                $r['thoi_gian'],
                                $r['vi_tri'],
                                (string)$r['can'],
                                (string)$r['da_nhan'],
                                "Thiếu {$r['con_thieu']} người",
                                $r['trang_thai'],
                            ], $data)
                        ]
                    ],
                    'suggestions' => ['Ai đăng ký làm Chủ nhật?', 'Tuần này ai chưa được phân công?']
                ];

            case 'SINGLE_EMPLOYEE_HOURS':
                $st = $data['staff'];
                $text = "Nhân viên {$st['ho_ten']} ({$st['ma_nv']}) trong {$data['thoi_gian']} đã hoàn thành {$data['so_ca_cham_cong']} ca chấm công với tổng cộng " . number_format($data['tong_gio_thuc_te'], 1) . " giờ làm thực tế.";
                return [
                    'text' => $text,
                    'blocks' => [
                        ['type' => 'text', 'text' => $text]
                    ],
                    'suggestions' => [
                        "Xem lịch làm việc của {$st['ho_ten']}",
                        "Bạn ấy có đi trễ không?"
                    ]
                ];

            case 'SINGLE_EMPLOYEE':
                if (isset($topicData['staff']) && isset($topicData['date'])) {
                    $staff = $topicData['staff'];
                    $shifts = $data;
                    if (empty($shifts)) {
                        $text = "Nhân viên {$staff['ho_ten']} ({$staff['ma_nv']}) không có lịch làm việc trong {$topicData['date']}.";
                    } else {
                        $shiftNames = implode(', ', array_map(fn($s) => "{$s['ten_ca']} ({$s['thoi_gian']})", $shifts));
                        $text = "Trong {$topicData['date']}, nhân viên {$staff['ho_ten']} ({$staff['ma_nv']}) được phân công làm: {$shiftNames}.";
                    }

                    return [
                        'text' => $text,
                        'blocks' => [
                            ['type' => 'text', 'text' => $text]
                        ],
                        'suggestions' => [
                            "Tuần này {$staff['ho_ten']} làm bao nhiêu giờ?",
                            "Ngày mai ai làm ca sáng?"
                        ]
                    ];
                }

                $st = $data['staff'];
                $text = "Nhân viên {$st['ho_ten']} ({$st['ma_nv']}) - Vị trí: {$st['vi_tri']}, Hợp đồng: {$st['loai_hop_dong']}. Trong tuần này có {$data['tong_ca_lich']} ca lịch trực và đã tích lũy " . number_format($data['tong_gio_thuc_te'], 1) . " giờ làm thực tế.";
                return [
                    'text' => $text,
                    'blocks' => [
                        ['type' => 'text', 'text' => $text]
                    ],
                    'suggestions' => [
                        "Xem chi tiết lịch của {$st['ho_ten']}",
                        "Ai nghỉ tuần này?"
                    ]
                ];

            case 'AVAILABILITY':
                $count = count($data);
                if ($count === 0) {
                    return [
                        'text' => 'Không tìm thấy lượt đăng ký ca khả dụng nào phù hợp với yêu cầu.',
                        'blocks' => [
                            ['type' => 'text', 'text' => 'Không tìm thấy lượt đăng ký ca khả dụng nào phù hợp với yêu cầu.']
                        ],
                        'suggestions' => ['Lịch làm việc hôm nay', 'Ca nào đang thiếu người?']
                    ];
                }

                return [
                    'text' => "Có {$count} nhân viên đã đăng ký trạng thái khả dụng cho khung thời gian này.",
                    'blocks' => [
                        [
                            'type' => 'text',
                            'text' => "### {$title}\nDanh sách nhân viên đăng ký ca khả dụng:"
                        ],
                        [
                            'type' => 'table',
                            'title' => 'Nhân viên khả dụng',
                            'columns' => ['Mã NV', 'Họ tên', 'Vị trí', 'Thứ trong tuần', 'Khung giờ đăng ký', 'Trạng thái'],
                            'rows' => array_map(fn($r) => [
                                $r['ma_nv'],
                                $r['ho_ten'],
                                $r['vi_tri'],
                                $r['thu'],
                                $r['ca'],
                                $r['trang_thai'],
                            ], $data)
                        ]
                    ],
                    'suggestions' => ['Ca nào đang thiếu người?', 'Cơ sở tạo lịch là gì?']
                ];

            case 'SCHEDULE_EXPLANATION':
                return [
                    'text' => 'Thuật toán xếp lịch tự động của Smart Scheduling tuân thủ nghiêm ngặt 9 quy tắc ràng buộc nhân sự (Hard & Soft Constraints) để bảo đảm công bằng và sức khỏe người lao động.',
                    'blocks' => [
                        [
                            'type' => 'text',
                            'text' => "### {$title}\nCác nguyên tắc và quy chuẩn kỹ thuật được kích hoạt trong hệ thống:"
                        ],
                        [
                            'type' => 'table',
                            'title' => 'Các quy tắc ràng buộc xếp lịch',
                            'columns' => ['Mã quy tắc', 'Tên ràng buộc', 'Loại ràng buộc', 'Trạng thái áp dụng'],
                            'rows' => array_map(fn($r) => [
                                $r['ma'],
                                $r['ten'],
                                $r['loai'],
                                $r['trang_thai'],
                            ], $data)
                        ],
                        [
                            'type' => 'insight',
                            'title' => 'Cơ chế tối ưu',
                            'text' => 'Hệ thống ưu tiên tuyệt đối các ràng buộc Bắt buộc (Hard Constraints) như nghỉ giữa 2 ca tối thiểu 12 tiếng, không xếp ca khi có đơn nghỉ được duyệt, và tối đa số giờ làm/ngày.',
                            'tone' => 'info'
                        ]
                    ],
                    'suggestions' => ['Ai đăng ký làm Chủ nhật?', 'Ca nào đang thiếu người?']
                ];

            case 'REPLACEMENT_GUIDANCE':
                $guide = $data;
                return [
                    'text' => $guide['message'],
                    'blocks' => [
                        [
                            'type' => 'text',
                            'text' => "### {$title}\n{$guide['message']}"
                        ],
                        [
                            'type' => 'insight',
                            'title' => '4 Tiêu chí cốt lõi của AI Gợi ý thay ca',
                            'text' => "- " . implode("\n- ", $guide['criteria']),
                            'tone' => 'info'
                        ],
                        [
                            'type' => 'actions',
                            'title' => 'Truy cập tính năng',
                            'items' => [
                                ['label' => 'Mở phân hệ Quản lý đơn nghỉ', 'url' => $guide['action_url']]
                            ]
                        ]
                    ],
                    'suggestions' => ['Ai nghỉ tuần này?', 'Những đơn nghỉ nào đang chờ duyệt?']
                ];

            case 'PENDING_LEAVES':
                $count = count($data);
                if ($count === 0) {
                    return [
                        'text' => 'Hiện tại không có đơn xin nghỉ phép nào đang chờ phê duyệt.',
                        'blocks' => [
                            ['type' => 'text', 'text' => 'Hiện tại không có đơn xin nghỉ phép nào đang chờ phê duyệt.']
                        ],
                        'suggestions' => ['Ai nghỉ tuần này?', 'Lịch làm việc hôm nay']
                    ];
                }

                return [
                    'text' => "Hiện có {$count} đơn xin nghỉ phép của nhân viên đang ở trạng thái Chờ duyệt.",
                    'blocks' => [
                        [
                            'type' => 'text',
                            'text' => "### {$title}\nDanh sách các đơn nghỉ phép cần Quản lý xử lý:"
                        ],
                        [
                            'type' => 'stats',
                            'title' => 'Trạng thái phê duyệt',
                            'items' => [
                                ['label' => 'Đơn chờ duyệt', 'value' => (string)$count, 'change' => 'Cần xử lý', 'changeType' => 'negative']
                            ]
                        ],
                        [
                            'type' => 'table',
                            'title' => 'Chi tiết đơn xin nghỉ',
                            'columns' => ['Mã đơn', 'Họ và tên', 'Vị trí', 'Thời gian xin nghỉ', 'Lý do xin nghỉ', 'Trạng thái'],
                            'rows' => array_map(fn($r) => [
                                $r['ma_don'],
                                $r['ho_ten'],
                                $r['vi_tri'],
                                $r['thoi_gian'],
                                $r['ly_do'],
                                $r['trang_thai'],
                            ], $data)
                        ],
                        [
                            'type' => 'actions',
                            'title' => 'Thao tác phê duyệt',
                            'items' => [
                                ['label' => 'Đến trang Phê duyệt đơn nghỉ', 'url' => '/manager/leave']
                            ]
                        ]
                    ],
                    'suggestions' => ['Ai có thể thay ca?', 'Ca nào đang thiếu người?']
                ];

            case 'LEAVE':
                $count = count($data);
                if ($count === 0) {
                    return [
                        'text' => 'Không có nhân viên nào xin nghỉ trong khoảng thời gian này.',
                        'blocks' => [
                            ['type' => 'text', 'text' => 'Không có nhân viên nào xin nghỉ trong khoảng thời gian này.']
                        ],
                        'suggestions' => ['Lịch làm việc hôm nay', 'Ca nào đang thiếu người?']
                    ];
                }

                return [
                    'text' => "Tìm thấy {$count} đơn xin nghỉ trong hệ thống:",
                    'blocks' => [
                        [
                            'type' => 'text',
                            'text' => "### {$title}\nTìm thấy {$count} đơn xin nghỉ trong hệ thống:"
                        ],
                        [
                            'type' => 'table',
                            'title' => 'Danh sách nghỉ phép',
                            'columns' => ['Họ và tên', 'Vị trí', 'Khoảng thời gian', 'Lý do xin nghỉ', 'Trạng thái'],
                            'rows' => array_map(fn($r) => [
                                $r['ho_ten'],
                                $r['vi_tri'],
                                $r['thoi_gian'],
                                $r['ly_do'],
                                $r['trang_thai'],
                            ], $data)
                        ]
                    ],
                    'suggestions' => ['Ai có thể thay ca?', 'Những đơn nghỉ nào đang chờ duyệt?']
                ];

            case 'TOTAL_ATTENDANCE':
                $stats = $topicData['stats'];
                return [
                    'text' => "Tổng số lượt chấm công ghi nhận: {$stats['total']} lượt (Đúng giờ: {$stats['onTime']}, Đi trễ: {$stats['late']}, Thiếu giờ ra: {$stats['missingOut']}).",
                    'blocks' => [
                        [
                            'type' => 'text',
                            'text' => "### {$title}\nTổng hợp số liệu chấm công nhân sự:"
                        ],
                        [
                            'type' => 'stats',
                            'title' => 'Thống kê chấm công',
                            'items' => [
                                ['label' => 'Tổng lượt chấm công', 'value' => (string)$stats['total'], 'change' => 'Tổng cộng', 'changeType' => 'positive'],
                                ['label' => 'Đúng giờ', 'value' => (string)$stats['onTime'], 'change' => 'Chuẩn quy định', 'changeType' => 'positive'],
                                ['label' => 'Đi trễ', 'value' => (string)$stats['late'], 'change' => $stats['late'] > 0 ? 'Cần nhắc nhở' : 'Tốt', 'changeType' => $stats['late'] > 0 ? 'negative' : 'positive'],
                                ['label' => 'Thiếu giờ ra', 'value' => (string)$stats['missingOut'], 'change' => 'Chưa check-out', 'changeType' => $stats['missingOut'] > 0 ? 'negative' : 'positive'],
                            ]
                        ]
                    ],
                    'suggestions' => ['Ai thường xuyên đi trễ?', 'Tổng hợp giờ làm việc tuần này']
                ];

            case 'TOP_LATE_STAFF':
                $count = count($data);
                if ($count === 0) {
                    return [
                        'text' => 'Không có nhân viên nào đi trễ trong khoảng thời gian này.',
                        'blocks' => [
                            ['type' => 'text', 'text' => 'Không có nhân viên nào đi trễ trong khoảng thời gian này.']
                        ],
                        'suggestions' => ['Lịch làm việc hôm nay', 'Tổng hợp giờ làm việc tuần này']
                    ];
                }

                return [
                    'text' => "Danh sách xếp hạng nhân viên đi trễ nhiều nhất:",
                    'blocks' => [
                        [
                            'type' => 'text',
                            'text' => "### {$title}\nDanh sách nhân viên có số lần đi trễ cao nhất:"
                        ],
                        [
                            'type' => 'table',
                            'title' => 'Top nhân viên đi trễ',
                            'columns' => ['Mã NV', 'Họ tên', 'Vị trí', 'Số lần trễ'],
                            'rows' => array_map(fn($r) => [
                                $r['ma_nv'],
                                $r['ho_ten'],
                                $r['vi_tri'],
                                (string)$r['so_lan_tre'] . ' lần'
                            ], $data)
                        ],
                        [
                            'type' => 'insight',
                            'title' => 'Lưu ý quản lý',
                            'text' => 'Quản lý nên trao đổi trực tiếp với các nhân viên có tần suất trễ cao để tìm hiểu nguyên nhân và hỗ trợ đổi ca hợp lý hơn.',
                            'tone' => 'warning'
                        ]
                    ],
                    'suggestions' => ['Tổng hợp giờ làm việc tuần này', 'Ai nghỉ tuần này?']
                ];

            case 'LATE_ATTENDANCE':
                $count = count($data);
                if ($count === 0) {
                    return [
                        'text' => 'Không có nhân viên nào đi trễ hoặc thiếu giờ ra trong danh sách chấm công.',
                        'blocks' => [
                            ['type' => 'text', 'text' => 'Không có nhân viên nào đi trễ hoặc thiếu giờ ra trong danh sách chấm công.']
                        ],
                        'suggestions' => ['Lịch làm việc hôm nay', 'Tổng hợp giờ làm việc tuần này']
                    ];
                }

                return [
                    'text' => "Ghi nhận {$count} lượt chấm công đi trễ hoặc thiếu giờ ra.",
                    'blocks' => [
                        [
                            'type' => 'text',
                            'text' => "### {$title}\nDanh sách các ca làm việc vi phạm giờ giấc:"
                        ],
                        [
                            'type' => 'table',
                            'title' => 'Danh sách đi trễ',
                            'columns' => ['Nhân viên', 'Ngày làm', 'Ca làm việc', 'Giờ quy định', 'Giờ vào thực tế', 'Giờ ra thực tế', 'Số phút trễ'],
                            'rows' => array_map(fn($r) => [
                                $r['ho_ten'],
                                $r['ngay_lam'] ?? 'Hôm nay',
                                $r['ten_ca'],
                                $r['gio_quy_dinh'] ?? 'Theo ca',
                                $r['gio_vao'],
                                $r['gio_ra'],
                                $r['so_phut_tre'] ?? 'Đi trễ',
                            ], $data)
                        ]
                    ],
                    'suggestions' => ['Ai thường xuyên đi trễ?', 'Tổng số lượt chấm công tuần này']
                ];

            case 'WORK_HOURS':
                $count = count($data);
                if ($count === 0) {
                    return [
                        'text' => 'Không có dữ liệu giờ làm việc chấm công thực tế nào trong khoảng thời gian này.',
                        'blocks' => [
                            ['type' => 'text', 'text' => 'Không có dữ liệu giờ làm việc chấm công thực tế nào trong khoảng thời gian này.']
                        ],
                        'suggestions' => ['Lịch làm việc hôm nay', 'Ai nghỉ tuần này?']
                    ];
                }

                return [
                    'text' => "Tổng hợp giờ làm việc thực tế của {$count} nhân sự STAFF.",
                    'blocks' => [
                        [
                            'type' => 'text',
                            'text' => "### {$title}\nBảng tổng hợp số ca và số giờ làm thực tế (tính từ thời gian check-in/check-out):"
                        ],
                        [
                            'type' => 'table',
                            'title' => 'Tổng hợp giờ làm việc',
                            'columns' => ['Nhân viên', 'Vị trí', 'Số ca chấm công', 'Tổng giờ thực tế'],
                            'rows' => array_map(fn($r) => [
                                $r['ho_ten'],
                                $r['vi_tri'],
                                (string)$r['so_ca'],
                                number_format($r['tong_gio'], 1),
                            ], $data)
                        ],
                        [
                            'type' => 'insight',
                            'title' => 'Lưu ý bảo mật',
                            'text' => 'Dữ liệu chỉ thể hiện số giờ làm việc thực tế, không chứa thông tin mức lương hoặc số tiền thu nhập theo quy định bảo mật.',
                            'tone' => 'info'
                        ]
                    ],
                    'suggestions' => ['Ai thường xuyên đi trễ?', 'Tuần này ai chưa được phân công?']
                ];

            case 'TODAY_SCHEDULE':
                $count = count($data);
                if ($count === 0) {
                    return [
                        'text' => 'Không có lịch phân công ca nào trong ngày này.',
                        'blocks' => [
                            ['type' => 'text', 'text' => 'Không có lịch phân công ca nào trong ngày này.']
                        ],
                        'suggestions' => ['Ca nào đang thiếu người?', 'Ai nghỉ tuần này?']
                    ];
                }

                return [
                    'text' => "Có {$count} lượt phân công nhân sự trong ngày.",
                    'blocks' => [
                        [
                            'type' => 'text',
                            'text' => "### {$title}\nDanh sách phân công nhân viên theo từng ca trực:"
                        ],
                        [
                            'type' => 'table',
                            'title' => 'Phân công ca trực',
                            'columns' => ['Ca làm việc', 'Thời gian', 'Nhân viên trực', 'Vị trí', 'Trạng thái'],
                            'rows' => array_map(fn($r) => [
                                $r['ten_ca'],
                                $r['thoi_gian'],
                                $r['ho_ten'],
                                $r['vi_tri'],
                                $r['trang_thai'],
                            ], $data)
                        ]
                    ],
                    'suggestions' => ['Ai nghỉ hôm nay?', 'Ca nào đang thiếu người?']
                ];

            case 'EMPLOYEES':
                $count = count($data);
                return [
                    'text' => "Hệ thống hiện có {$count} nhân sự vai trò STAFF đang hoạt động.",
                    'blocks' => [
                        [
                            'type' => 'text',
                            'text' => "### {$title}\nDanh sách nhân viên (Staff only):"
                        ],
                        [
                            'type' => 'table',
                            'title' => 'Danh sách nhân sự',
                            'columns' => ['Mã NV', 'Họ tên', 'Vị trí', 'Loại hợp đồng', 'Trạng thái'],
                            'rows' => array_map(fn($r) => [
                                $r['ma_nv'],
                                $r['ho_ten'],
                                $r['vi_tri'],
                                $r['loai_hop_dong'],
                                $r['trang_thai'],
                            ], $data)
                        ]
                    ],
                    'suggestions' => ['Lịch làm việc hôm nay', 'Tổng hợp giờ làm tuần này']
                ];

            default:
                return [
                    'text' => self::OUT_OF_SCOPE_REPLY,
                    'blocks' => [
                        ['type' => 'text', 'text' => self::OUT_OF_SCOPE_REPLY]
                    ],
                    'suggestions' => $this->getDefaultSuggestions()
                ];
        }
    }

    /** Hiển thị báo cáo theo kỳ của ChatbotAnalyticsProvider */
    protected function formatReport(string $title, array $report): array
    {
        $blocks = [['type' => 'text', 'text' => "### {$title}\n{$report['tom_tat']}"]];
        if (!empty($report['chi_so'])) {
            $items = [];
            foreach ($report['chi_so'] as $label => $value) {
                $items[] = ['label' => $label, 'value' => (string) $value];
            }
            $blocks[] = ['type' => 'stats', 'items' => $items];
        }
        foreach ($report['bang'] as $bang) {
            $hien = count($bang['dong']);
            $blocks[] = [
                'type'    => 'table',
                'title'   => $bang['tieu_de'] . ($bang['tong_so_dong'] > $hien ? " (hiển thị {$hien}/{$bang['tong_so_dong']} dòng)" : ''),
                'columns' => $bang['cot'],
                'rows'    => $bang['dong'],
            ];
        }

        return [
            'text'        => $report['tom_tat'],
            'blocks'      => $blocks,
            'suggestions' => ['Còn tuần trước nữa thì sao?', 'Tổng quan tháng trước', 'Việc gì đang chờ tôi xử lý?', 'Ai đi trễ nhiều nhất tháng trước?'],
        ];
    }

    public function getDefaultSuggestions(): array
    {
        return [
            'Tóm tắt tình hình tuần này',
            'Đánh giá nhân viên trong 7 ngày qua',
            'Ai nghỉ tuần này?',
            'Ai thường xuyên đi trễ?',
            'Ca nào đang thiếu người?',
            'Tại sao hôm nay thiếu nhân viên?',
            'Tuần này ai chưa được phân công?',
            'Tổng hợp giờ làm thực tế trong tuần',
            'Ai đăng ký làm Chủ nhật?',
            'Cơ sở tạo lịch là gì?'
        ];
    }
}
