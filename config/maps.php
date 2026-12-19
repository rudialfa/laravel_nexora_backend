<?php

return [
    // Kunci server (Geocoding API). Rahasia, jangan dikirim ke peramban atau aplikasi.
    'server_key' => env('GOOGLE_MAPS_SERVER_KEY'),

    // Kunci peramban (Maps JavaScript API), dibatasi per alamat situs di Google Cloud.
    'browser_key' => env('GOOGLE_MAPS_BROWSER_KEY'),

    'timeout' => 8,
];
