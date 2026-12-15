<?php

return [
    'username' => env('IAK_USERNAME'),
    'is_production' => (bool) env('IAK_PRODUCTION', false),
    'api_key' => [
        'dev' => env('IAK_API_KEY_DEV'),
        'prod' => env('IAK_API_KEY_PROD'),
    ],
    'prepaid_url' => [
        'dev' => env('IAK_PREPAID_URL_DEV', 'https://prepaid.iak.dev'),
        'prod' => env('IAK_PREPAID_URL_PROD', 'https://prepaid.iak.id'),
    ],
    'postpaid_url' => [
        'dev' => env('IAK_POSTPAID_URL_DEV', 'https://testpostpaid.mobilepulsa.net'),
        'prod' => env('IAK_POSTPAID_URL_PROD', 'https://mobilepulsa.net'),
    ],
];