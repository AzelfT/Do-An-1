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

    // AI Service (Python FastAPI) chạy pipeline RAG, chỉ nhận yêu cầu nội bộ.
    'ai' => [
        'url' => env('AI_SERVICE_URL', 'http://127.0.0.1:8001'),
        'key' => env('AI_INTERNAL_KEY'),
        'timeout' => env('AI_SERVICE_TIMEOUT', 300),
        // Ai lưu và tìm đoạn tài liệu: service (AI Service nối thẳng CSDL) hoặc website (CSDL chỉ mở cho website, ví dụ InfinityFree)
        'chunk_store' => env('CHUNK_STORE', 'service'),
        // Nơi giữ file gốc: disk (storage/app/private) hoặc database (máy chủ không giữ được file, ví dụ Vercel)
        'document_storage' => env('DOCUMENT_STORAGE', 'disk'),
        // Dung lượng tối đa mỗi file; Vercel chỉ nhận yêu cầu dưới 4,5 MB
        'max_upload_mb' => (int) env('MAX_UPLOAD_MB', 50),
    ],

];
