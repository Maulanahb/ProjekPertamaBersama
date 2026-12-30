<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI') ?: rtrim(env('APP_URL', 'http://127.0.0.1:8000'), '/').'/auth/google/callback',
    ],

    'ai' => [
        'provider' => strtolower(trim((string) env('AI_PROVIDER', 'gemini'))),
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY', ''),
        'model' => env('GEMINI_MODEL', 'gemini-flash-lite-latest'),
    ],

    'orcarouter' => [
        'api_key' => env('ORCAROUTER_API_KEY', ''),
        'base_url' => env('ORCAROUTER_BASE_URL', 'https://api.orcarouter.ai/v1'),
        'model' => env('ORCAROUTER_MODEL', 'deepseek/deepseek-v4.1-flash-1214-free'),
    ],

    'ptmas' => [
        'demo_presets_enabled' => filter_var(env('PTMAS_ENABLE_DEMO_PRESETS', false), FILTER_VALIDATE_BOOL),
        'dummy_owner_password' => env('PTMAS_DUMMY_OWNER_PASSWORD'),
        'dummy_admin_password' => env('PTMAS_DUMMY_ADMIN_PASSWORD'),
        'dummy_customer_password' => env('PTMAS_DUMMY_CUSTOMER_PASSWORD'),
        'csv_engine' => strtolower(trim((string) env('PO_CSV_ENGINE', 'php'))),
        'rust_csv_parser_bin' => env('PO_CSV_RUST_BINARY') ?: base_path('tools/rust-po-engine/target/release/rust-po-engine'.(PHP_OS_FAMILY === 'Windows' ? '.exe' : '')),
        'rust_csv_max_bytes' => 5 * 1024 * 1024,
    ],

];
