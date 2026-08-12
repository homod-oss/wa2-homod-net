<?php

return [
    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-5-mini'),
        'transcription_model' => env('OPENAI_TRANSCRIPTION_MODEL', 'gpt-4o-mini-transcribe'),
        'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
        'connect_timeout' => (int) env('OPENAI_CONNECT_TIMEOUT', 20),
        'request_timeout' => (int) env('OPENAI_REQUEST_TIMEOUT', 90),
        'whatsapp_auto_reply' => env('WHATSAPP_AI_AUTO_REPLY', true),
    ],
    'whatsapp' => ['graph_version' => env('WHATSAPP_GRAPH_VERSION', 'v24.0'), 'app_id' => env('WHATSAPP_APP_ID'), 'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'), 'access_token' => env('WHATSAPP_ACCESS_TOKEN'), 'app_secret' => env('WHATSAPP_APP_SECRET'), 'verify_token' => env('WHATSAPP_VERIFY_TOKEN')],
    'wasender' => ['base_url' => env('WASENDERAPI_BASE_URL', 'https://www.wasenderapi.com'), 'api_key' => env('WASENDERAPI_API_KEY'), 'webhook_secret' => env('WASENDERAPI_WEBHOOK_SECRET')],
    'media_node' => [
        'enabled' => env('MEDIA_SERVICE_ENABLED', true),
        'internal_url' => env('MEDIA_SERVICE_INTERNAL_URL', 'http://127.0.0.1:3107'),
        'public_url' => env('MEDIA_SERVICE_PUBLIC_URL'),
        'token' => env('MEDIA_SERVICE_TOKEN'),
        'signing_key' => env('MEDIA_SIGNING_KEY'),
        'url_ttl' => (int) env('MEDIA_URL_TTL', 3600),
    ],
    'payment' => ['provider' => env('PAYMENT_PROVIDER', 'custom'), 'api_url' => env('PAYMENT_API_URL'), 'public_key' => env('PAYMENT_PUBLIC_KEY'), 'secret_key' => env('PAYMENT_SECRET_KEY'), 'webhook_secret' => env('PAYMENT_WEBHOOK_SECRET')],
    'myfatoorah' => ['mode' => env('MYFATOORAH_MODE', 'test'), 'api_token' => env('MYFATOORAH_API_TOKEN'), 'webhook_secret' => env('MYFATOORAH_WEBHOOK_SECRET')],
];
