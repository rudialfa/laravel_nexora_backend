<?php

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    // Di production isi dengan asal aplikasi web yang sah, pisahkan dengan koma.
    // Aplikasi seluler tidak memakai CORS. Bawaan "*" hanya untuk pengembangan.
    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', '*'))))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => ['Retry-After', 'X-RateLimit-Limit', 'X-RateLimit-Remaining'],

    'max_age' => 600,

    // Autentikasi memakai token Bearer, bukan cookie.
    'supports_credentials' => false,
];