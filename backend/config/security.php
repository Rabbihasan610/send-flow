<?php

return [
    'force_https' => (bool) env('SECURITY_FORCE_HTTPS', false),
    'force_hsts' => (bool) env('SECURITY_FORCE_HSTS', true),
    'hsts_max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000),
    'frame_options' => env('SECURITY_FRAME_OPTIONS', 'SAMEORIGIN'),
    'content_type_options' => env('SECURITY_CONTENT_TYPE_OPTIONS', 'nosniff'),
    'referrer_policy' => env('SECURITY_REFERRER_POLICY', 'strict-origin-when-cross-origin'),
    'permissions_policy' => env('SECURITY_PERMISSIONS_POLICY', 'camera=(), microphone=(), geolocation=()'),
    'content_security_policy' => env('SECURITY_CONTENT_SECURITY_POLICY', ''),
    'api_rate_limit_per_minute' => (int) env('SECURITY_API_RATE_LIMIT_PER_MINUTE', 120),
    'trusted_proxies' => env('TRUSTED_PROXIES', '*'),
];

