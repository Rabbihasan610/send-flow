<?php

return [
    'mailer' => env('SENDFLOW_MAILER', env('MAIL_MAILER', 'ses')),
    'queue_connection' => env('SENDFLOW_QUEUE_CONNECTION', env('QUEUE_CONNECTION', 'redis')),
    'queues' => [
        'emails_high' => env('QUEUE_EMAILS_HIGH', 'emails-high'),
        'emails_bulk' => env('QUEUE_EMAILS_BULK', 'emails-bulk'),
        'emails_retry' => env('QUEUE_EMAILS_RETRY', 'emails-retry'),
        'events' => env('QUEUE_EVENTS', 'events'),
        'analytics' => env('QUEUE_ANALYTICS', 'analytics'),
    ],
    'ses' => [
        'configuration_set' => env('SES_CONFIGURATION_SET'),
        'webhook_secret' => env('SES_WEBHOOK_SECRET'),
    ],
    'domain_auth' => [
        'spf_include' => env('SENDFLOW_SPF_INCLUDE', 'amazonses.com'),
        'dmarc_policy' => env('SENDFLOW_DMARC_POLICY', 'none'),
        'dmarc_rua' => env('SENDFLOW_DMARC_RUA', ''),
    ],
    'default_limits' => [
        'hourly' => (int) env('DEFAULT_HOURLY_LIMIT', 1000),
        'monthly' => (int) env('DEFAULT_MONTHLY_LIMIT', 100000),
        'per_minute' => (int) env('DEFAULT_PER_MINUTE_LIMIT', 40),
    ],
];
