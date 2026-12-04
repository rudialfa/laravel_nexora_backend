<?php

return [
    /** Zona waktu laporan platform dan batas hari pada filter tanggal admin. */
    'timezone' => env('REPORTS_TIMEZONE', 'Asia/Jakarta'),

    /** Batas baris yang boleh dibaca ke memori untuk satu laporan. */
    'max_rows' => (int) env('REPORTS_MAX_ROWS', 20000),

    /** Rentang terpanjang laporan platform, dalam hari. */
    'max_days' => 366,
];
