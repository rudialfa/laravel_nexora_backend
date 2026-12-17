<?php

return [
    // Saklar layanan digital. Selama false, semua endpoint PPOB menjawab 503.
    'enabled' => (bool) env('PPOB_ENABLED', false),

    // Biaya layanan per pesanan (rupiah) untuk menutup biaya payment gateway.
    'service_fee' => (int) env('PPOB_SERVICE_FEE', 0),

    'payment_expiry_minutes' => (int) env('PPOB_PAYMENT_EXPIRY_MINUTES', 30),

    // Batas pesanan yang belum dibayar per pengguna.
    'max_pending' => 5,

    // Cara bayar: 'snap' = halaman Snap Midtrans; 'core' = QRIS dan virtual account tampil di aplikasi (Core API).
    'payment_mode' => (string) env('PPOB_PAYMENT_MODE', 'snap'),

    // Kanal yang ditawarkan pada mode core.
    'core_qris'  => true,
    'core_banks' => array_values(array_filter(array_map('trim', explode(',', (string) env('PPOB_CORE_BANKS', 'bni,bri,permata,mandiri'))))),
];