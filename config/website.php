<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Server-to-Server Public Website API Credentials
    |--------------------------------------------------------------------------
    |
    | Used exclusively by `/api/v1/website/*` (Next.js Server-to-Server BFF).
    | Completely decoupled from ERP web sessions and Sanctum user tokens.
    |
    */
    'api_token' => env('WEBSITE_API_TOKEN', ''),

    'hmac_secret' => env('WEBSITE_API_HMAC_SECRET', ''),

    'timestamp_tolerance_seconds' => (int) env('WEBSITE_API_TIMESTAMP_TOLERANCE', 300),

    /*
    |--------------------------------------------------------------------------
    | Signed On-Demand Revalidation Webhook (Laravel -> Next.js)
    |--------------------------------------------------------------------------
    */
    'revalidate_url' => env('WEBSITE_REVALIDATE_URL', ''),

    'revalidate_secret' => env('WEBSITE_REVALIDATE_SECRET', ''),

    'revalidate_timeout' => (int) env('WEBSITE_REVALIDATE_TIMEOUT', 3),

    /*
    |--------------------------------------------------------------------------
    | Isolated Website Media Storage
    |--------------------------------------------------------------------------
    */
    'storage_disk' => 'public',

    'storage_prefix' => 'website',

    /*
    |--------------------------------------------------------------------------
    | Isolated Student Portal Session & Brute-Force Protection
    |--------------------------------------------------------------------------
    */
    'student_portal' => [
        'session_ttl_seconds'     => (int) env('WEBSITE_STUDENT_SESSION_TTL', 86400),
        'max_concurrent_sessions' => (int) env('WEBSITE_STUDENT_MAX_SESSIONS', 5),
        'lockout_max_attempts'    => (int) env('WEBSITE_STUDENT_LOCKOUT_ATTEMPTS', 5),
        'lockout_seconds'         => (int) env('WEBSITE_STUDENT_LOCKOUT_SECONDS', 900),
        // 'portal_published' (default, fail-closed via web_published_results) | 'published_only' (exams.status = 'published') | 'marks_present' (legacy)
        'results_visibility'      => env('WEBSITE_STUDENT_RESULTS_VISIBILITY', 'portal_published'),
    ],
];
