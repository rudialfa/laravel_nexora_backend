<?php

return [
    // fcm (Firebase Cloud Messaging), log (hanya mencatat), atau null (tidak melakukan apa pun).
    'driver' => env('PUSH_DRIVER', 'log'),

    'fcm' => [
        // Jalur relatif dari folder proyek, atau jalur absolut. Berkas ini rahasia dan tidak boleh masuk Git.
        'credentials_path' => env('FCM_CREDENTIALS_PATH', 'storage/app/private/firebase-service-account.json'),
        'timeout'          => 5,
    ],

    // Jumlah perangkat maksimal per pengguna. Yang paling lama tidak dipakai dihapus.
    'max_devices' => 10,
];
