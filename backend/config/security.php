<?php

declare(strict_types=1);

return [
    'password' => [
        'min_length' => (int) env('AUTH_PASSWORD_MIN_LENGTH', 10),
        'require_mixed_case' => true,
        'require_numbers' => true,
        'require_symbols' => true,
        'check_uncompromised' => (bool) env('AUTH_PASSWORD_CHECK_PWNED', false),
    ],

    'session' => [
        'idle_timeout_minutes' => (int) env('AUTH_SESSION_IDLE_MINUTES', (int) env('SESSION_LIFETIME', 120)),
    ],

    'auth' => [
        'login_rate_limit_per_minute' => (int) env('AUTH_LOGIN_RATE_LIMIT', 5),
        'two_factor_rate_limit_per_minute' => (int) env('AUTH_TWO_FACTOR_RATE_LIMIT', 5),
        'two_factor_challenge_ttl_seconds' => (int) env('AUTH_TWO_FACTOR_CHALLENGE_TTL', 300),
    ],
];
