<?php

use App\Modules\Finance\Gateways\HmacTestGateway;

return [

    /*
    | Shared hosting (Hostinger web hosting) has no long-running worker. With
    | this on, the scheduler drains the database queue every minute.
    */
    'exports' => [
        // Exports up to this many rows are made during the request; larger ones go to the queue.
        'sync_limit' => (int) env('EXPORT_SYNC_LIMIT', 3000),
        'keep_days' => (int) env('EXPORT_KEEP_DAYS', 7),
    ],

    'queue_via_scheduler' => (bool) env('QUEUE_VIA_SCHEDULER', false),

    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),

    'jwt' => [
        'secret' => env('JWT_SECRET'),
        'issuer' => env('JWT_ISSUER', env('APP_URL', 'http://localhost')),
        'access_ttl' => (int) env('JWT_ACCESS_TTL', 900),
        'refresh_ttl_days' => (int) env('JWT_REFRESH_TTL_DAYS', 30),
        'refresh_cookie' => 'refresh_token',
    ],

    'auth' => [
        'max_failed_logins' => 5,
        'lockout_minutes' => 15,
        'password_min_length' => 10,
        'link_ttl_minutes' => 30,
        'check_breached' => (bool) env('PASSWORD_CHECK_BREACHED', true),
    ],

    'otp' => [
        'driver' => env('OTP_DRIVER', 'log'),
        'length' => 6,
        'ttl_minutes' => 5,
        'max_attempts' => 5,
        'max_per_window' => 3,
        'window_minutes' => 15,
    ],

    'default_country_code' => '971',

    'payments' => [
        // Provider adapters by URL name (/webhooks/payments/{name}). The
        // HMAC test gateway is for development and tests only.
        'gateways' => array_filter([
            'test' => env('APP_ENV') !== 'production' ? HmacTestGateway::class : null,
        ]),
        'webhook_secret' => env('PAYMENT_WEBHOOK_SECRET', ''),
        // Gateway used for parent checkout; it must be one of the gateways above.
        'default' => env('PAYMENT_GATEWAY', 'n-genius'),
    ],

    'pagination' => [
        'default' => 25,
        'max' => 100,
    ],
];
