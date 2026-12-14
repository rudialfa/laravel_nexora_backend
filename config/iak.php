<?php

return [
    'username' => env('IAK_USERNAME'),
    'is_production' => (bool) env('IAK_PRODUCTION', false),
    'api_key' => [
        'dev' => env('IAK_API_KEY_DEV'),
        'prod' => env('IAK_API_KEY_PROD'),
    ],
    'prepaid_url' => [
        'dev' => 'https://prepaid.iak.dev',
        'prod' => 'https://prepaid.iak.id',
    ],
    'postpaid_url' => [
        'dev' => 'https://testpostpaid.mobilepulsa.net',
        'prod' => 'https://mobilepulsa.net',
    ],
];