<?php

return [
    'origin' => rtrim(env('FRONTEND_URL', 'http://localhost:5173'), '/'),
    'issuer' => env('JWT_ISSUER', 'secureauth'),
    'audience' => 'secureauth-web',
    'secret' => env('JWT_SECRET'),
    'ttl' => (int) env('JWT_TTL', 15),
    'secure_cookie' => env('AUTH_COOKIE_SECURE', true),
    'dns' => env('EMAIL_CHECK_DNS', true),
    'breach_check' => env('PASSWORD_BREACH_CHECK', true),
    'metrics' => env('METRICS_ENABLED', false),
    'metrics_token' => env('METRICS_TOKEN'),
    'disk' => env('AVATAR_DISK', 'local'),
];
