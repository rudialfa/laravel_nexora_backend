<?php

return [
    // Refund otomatis ke Midtrans untuk pesanan digital yang gagal. Mati sampai dinyalakan lewat .env.
    'auto_refund'      => (bool) env('PPOB_AUTO_REFUND', false),
    // Batas percobaan refund otomatis per pesanan. Setelah itu pesanan tetap di antrean untuk ditangani admin.
    'refund_max_tries' => (int) env('PPOB_REFUND_MAX_TRIES', 5),
    // Peringatan di log bila refund menunggu lebih lama dari ini (menit).
    'refund_alert_min' => (int) env('PPOB_REFUND_ALERT_MINUTES', 60),
    // Peringatan di log bila saldo deposit IAK di bawah angka ini (rupiah).
    'low_balance'      => (int) env('IAK_LOW_BALANCE', 100000),
];