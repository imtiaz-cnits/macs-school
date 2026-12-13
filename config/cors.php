<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Locked down strictly to the isolated public website API namespace.
    | When Next.js communicates exclusively server-to-server, leaving
    | WEBSITE_PUBLIC_ORIGIN empty blocks all browser cross-origin calls.
    |
    */

    'paths' => ['api/v1/website/*'],

    'allowed_methods' => ['GET', 'POST', 'OPTIONS'],

    'allowed_origins' => array_values(array_filter([env('WEBSITE_PUBLIC_ORIGIN')])),

    'allowed_origins_patterns' => [],

    'allowed_headers' => [
        'Accept',
        'Authorization',
        'Content-Type',
        'X-MACS-Timestamp',
        'X-MACS-Nonce',
        'X-MACS-Signature',
    ],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,

];
