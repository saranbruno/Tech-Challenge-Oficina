<?php

return [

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

    'customer_jwt' => [
        'jwks_url' => env('CUSTOMER_JWT_JWKS_URL'),
        'issuer' => env('CUSTOMER_JWT_ISSUER'),
        'audience' => env('CUSTOMER_JWT_AUDIENCE'),
        'leeway_seconds' => env('CUSTOMER_JWT_LEEWAY_SECONDS', 30),
        'jwks_cache_ttl_seconds' => env('CUSTOMER_JWT_JWKS_CACHE_TTL_SECONDS', 3600),
        'jwks_refresh_interval_seconds' => env('CUSTOMER_JWT_JWKS_REFRESH_INTERVAL_SECONDS', 60),
        'jwks_timeout_seconds' => env('CUSTOMER_JWT_JWKS_TIMEOUT_SECONDS', 3),
    ],

    'service_order_webhook' => [
        'secret' => env('SERVICE_ORDER_WEBHOOK_SECRET'),
        'timestamp_tolerance_seconds' => env('SERVICE_ORDER_WEBHOOK_TIMESTAMP_TOLERANCE_SECONDS', 300),
    ],

];
