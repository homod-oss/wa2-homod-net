<?php

return [
    'name' => env('APP_NAME', 'شركة سواعد'),
    'version' => env('APP_VERSION', '1.6.7'),
    'quote_discount_approval_halalas' => env('QUOTE_DISCOUNT_APPROVAL_HALALAS', 50000),
    'public_company_code' => env('PUBLIC_COMPANY_CODE', 'almoatamer'),
    'company_name' => env('COMPANY_NAME', 'شركة سواعد'),
    'env' => env('APP_ENV', 'production'),
    'debug' => (bool) env('APP_DEBUG', false),
    'url' => env('APP_URL', 'http://localhost'),
    'timezone' => env('APP_TIMEZONE', 'Asia/Riyadh'),
    'locale' => env('APP_LOCALE', 'ar'),
    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'ar'),
    'faker_locale' => env('APP_FAKER_LOCALE', 'ar_SA'),
    'cipher' => 'AES-256-CBC',
    'key' => env('APP_KEY'),
    'previous_keys' => array_filter(explode(',', (string) env('APP_PREVIOUS_KEYS', ''))),
    'maintenance' => ['driver' => env('APP_MAINTENANCE_DRIVER', 'file'), 'store' => env('APP_MAINTENANCE_STORE', 'database')],
];
