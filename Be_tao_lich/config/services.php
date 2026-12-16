<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Đọc env() ở đây (không gọi env() trong app/) để dùng được "php artisan config:cache"

    // Dịch vụ AI riêng (thư mục ai-service/). Để trống url thì backend gọi thẳng Gemini.
    'ai' => [
        'url' => env('AI_SERVICE_URL', ''),
        'key' => env('AI_SERVICE_KEY', ''),
        // Thời gian chờ cho MỘT lần gọi ai-service (giây)
        'timeout' => (int) env('AI_SERVICE_TIMEOUT', 30),
        // Tổng thời gian tối đa cho một câu hỏi của Trợ lý AI (giây), hết thì trả lời bằng dữ liệu nội bộ
        'agent_budget' => (int) env('AI_AGENT_BUDGET', 40),
        // Số vòng gọi mô hình tối đa cho một câu hỏi
        'agent_max_steps' => (int) env('AI_AGENT_MAX_STEPS', 3),
        // Giới hạn độ dài kết quả mỗi công cụ gửi cho mô hình (ký tự)
        'tool_result_max_chars' => (int) env('AI_TOOL_RESULT_MAX_CHARS', 6000),
        // Lưu câu trả lời AI bao lâu (giây) để câu hỏi giống hệt được trả lời ngay. 0 = tắt cache
        'answer_cache_ttl' => (int) env('AI_ANSWER_CACHE_TTL', 180),
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.1-flash-lite'),
        'fallbacks' => array_values(array_filter(array_map('trim', explode(',', (string) env('GEMINI_MODEL_FALLBACKS', 'gemini-3.5-flash'))))),
    ],

    'scheduling' => [
        'url' => env('PYTHON_SCHEDULING_URL', 'http://127.0.0.1:8010/api/v1/xep-lich'),
        'timeout' => (int) env('PYTHON_SCHEDULING_TIMEOUT', 30),
        'python_path' => env('PYTHON_PATH', 'python'),
    ],

    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),

    'cloudinary' => [
        'cloud_name' => env('CLOUDINARY_CLOUD_NAME', ''),
        'api_key'    => env('CLOUDINARY_API_KEY', ''),
        'api_secret' => env('CLOUDINARY_API_SECRET', ''),
        'folder'     => env('CLOUDINARY_ATTENDANCE_FOLDER', 'smart-scheduling/cham-cong'),
    ],

];
