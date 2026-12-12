<?php

namespace App\Http\Controllers\QuanLy;

use App\Http\Controllers\Controller;
use App\Services\AiChatbotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ChatbotController extends Controller
{
    protected AiChatbotService $chatbotService;

    public function __construct(AiChatbotService $chatbotService)
    {
        $this->chatbotService = $chatbotService;
    }

    /**
     * Tiếp nhận câu hỏi và phản hồi cho Quản lý (Manager)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function chat(Request $request): JsonResponse
    {
        $request->validate([
            'question' => 'required|string',
            'history'  => 'nullable|array',
        ]);

        // Gọi AI có thể mất vài giây: nâng giới hạn thời gian thực thi của PHP cho riêng yêu cầu này
        @set_time_limit(120);

        $question = (string)$request->input('question');
        $history = (array)$request->input('history', []);

        try {
            $reply = $this->chatbotService->handleQuestion($question, $history);

            return response()->json([
                'success' => true,
                'topic' => $reply['topic'] ?? null,
                'text' => $reply['text'] ?? '',
                'blocks' => $reply['blocks'] ?? [],
                'suggestions' => $reply['suggestions'] ?? [],
            ]);
        } catch (\Throwable $e) {
            Log::error('ChatbotController Error: ' . $e->getMessage(), [
                'exception' => $e,
                'question' => $question,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Hệ thống AI Chatbot đang gặp sự cố khi xử lý dữ liệu. Vui lòng thử lại sau.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }
}

