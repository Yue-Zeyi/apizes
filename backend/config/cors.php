<?php

/*
 * Keep browser access explicit. Server-to-server API consumers do not need
 * CORS, while the separately hosted console needs its configured origin.
 * Comma-separated origins can be supplied with APIZES_CORS_ALLOWED_ORIGINS.
 */
$origins = trim((string) env('APIZES_CORS_ALLOWED_ORIGINS', env('FRONTEND_URL', '')));

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
    'allowed_origins' => $origins === '' ? [] : array_values(array_filter(array_map('trim', explode(',', $origins)))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => [
        'Accept',
        'Authorization',
        'Content-Type',
        'Idempotency-Key',
        'X-Requested-With',
        'X-CSRF-TOKEN',
        'X-XSRF-TOKEN',
        'X-Request-Id',
    ],
    'exposed_headers' => ['X-Request-Id', 'Retry-After'],
    'max_age' => 600,
    'supports_credentials' => true,
];
