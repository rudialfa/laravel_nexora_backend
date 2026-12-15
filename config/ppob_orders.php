<?php

return [
    // Saklar layanan digital. Selama false, semua endpoint PPOB menjawab 503.
    'enabled' => (bool) env('PPOB_ENABLED', false),

    // Biaya layanan per pesanan (rupiah) untuk menutup biaya payment gateway.
    'service_fee' => (int) env('PPOB_SERVICE_FEE', 2000),

    'payment_expiry_minutes' => (int) env('PPOB_PAYMENT_EXPIRY_MINUTES', 30),

    // Batas pesanan yang belum dibayar per pengguna.
    'max_pending' => 5,
];