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

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash'),
        // موديلات بديلة تُجرّب تلقائياً لو الأساسي عليه ضغط أو غير متاح (مفصولة بفاصلة)
        'fallback_models' => array_filter(array_map('trim', explode(',', (string) env('GEMINI_FALLBACK_MODELS', 'gemini-3.5-flash-lite,gemini-flash-latest')))),
        // عدد مرات إعادة المحاولة لكل موديل عند الضغط
        'retries' => (int) env('GEMINI_RETRIES', 3),
        // مستوى "التفكير": minimal (الأسرع، مناسب للاستخراج) | low | medium | high | default
        'thinking_level' => env('GEMINI_THINKING_LEVEL', 'minimal'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com'),
        // عدد الصفحات في كل طلب (لتجنب قطع الرد في الملفات الكبيرة)
        'pages_per_chunk' => (int) env('GEMINI_PAGES_PER_CHUNK', 15),
        'timeout' => (int) env('GEMINI_TIMEOUT', 300),
    ],

];
