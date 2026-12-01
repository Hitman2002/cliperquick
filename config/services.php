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

    'sportsdata' => [
        'base_url' => env('SPORTSDATA_BASE_URL', 'https://sportsdata-cd.com/api/v1'),
        'key' => env('SPORTSDATA_API_KEY'),
        'account' => env('SPORTSDATA_ACCOUNT'),
    ],

    'streamcut' => [
        'callback_secret' => env('CALLBACK_SECRET') ?: env('STREAMCUT_CALLBACK_SECRET'),
        'engine_base_url' => env('STREAMCUT_ENGINE_BASE_URL') ?: env('ENGINE_BASE_URL') ?: 'http://136.243.38.221:8092',
        'engine_token' => env('STREAMCUT_ENGINE_TOKEN') ?: env('ENGINE_TOKEN'),
        'callback_base_url' => env('STREAMCUT_CALLBACK_BASE_URL', 'https://hyperspeculatively-haemodynamic-obdulia.ngrok-free.dev'),
        'preview_base_url' => env('STREAMCUT_PREVIEW_BASE_URL', 'http://127.0.0.1:8000/live-preview'),
    ],

    'scoreboard_ocr' => [
        'python' => env('SCOREBOARD_OCR_PYTHON', '/opt/cliperquick-ocr/venv/bin/python'),
        'models' => env('SCOREBOARD_OCR_MODELS', '/opt/cliperquick-ocr/models'),
    ],

    'mimir' => [
        'api_key' => env('MIMIR_API_KEY'),
        'segment_hosts' => array_filter(array_map('trim', explode(',', env('MIMIR_SEGMENT_HOSTS', 'highlights-arena-nippy.b-cdn.net')))),
        'mp4_hosts' => array_values(array_filter(array_map(fn (string $host): string => strtolower(trim($host)), explode(',', env('MIMIR_MP4_HOSTS', 'highlights-arena-nippy.b-cdn.net,img-mimir-general-media-location-002.s3.eu-west-1.amazonaws.com,mb10-mimir-prods-generated-media.s3.eu-west-1.amazonaws.com'))))),
        'processed_url' => env('MIMIR_PROCESSED_URL'),
        'approval_logging_enabled' => env('MIMIR_APPROVAL_LOG_ENABLED', false),
        'verify_ssl' => env('MIMIR_VERIFY_SSL', true),
    ],

    'final_highlights' => [
        'enabled' => env('FINAL_HIGHLIGHTS_ENABLED', false),
        'host' => env('FINAL_HIGHLIGHTS_HOST', 'u721180.your-storagebox.de'),
        'user' => env('FINAL_HIGHLIGHTS_USER', 'u721180'),
        'port' => env('FINAL_HIGHLIGHTS_PORT', 23),
        'key' => env('FINAL_HIGHLIGHTS_KEY', '/var/lib/cliper-storagebox/id_ed25519'),
        'known_hosts' => env('FINAL_HIGHLIGHTS_KNOWN_HOSTS', '/var/lib/cliper-storagebox/known_hosts'),
        'mount_path' => env('FINAL_HIGHLIGHTS_MOUNT_PATH', '/mnt/cliper-storagebox'),
    ],

];
