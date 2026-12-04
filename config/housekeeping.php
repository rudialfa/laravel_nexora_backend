<?php

return [
    // Notifikasi yang sudah dibaca dihapus setelah sekian hari. Yang belum dibaca tidak disentuh.
    'notification_read_days' => (int) env('HOUSEKEEPING_NOTIFICATION_DAYS', 90),

    // Log webhook yang sukses dihapus setelah sekian hari. Yang gagal atau tidak valid disimpan.
    'webhook_log_days' => (int) env('HOUSEKEEPING_WEBHOOK_DAYS', 180),

    // Antrean gagal dan token Sanctum kedaluwarsa.
    'failed_jobs_hours' => 168,
    'sanctum_hours'     => 24,
];