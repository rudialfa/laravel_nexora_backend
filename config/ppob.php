<?php

return [
    // Jenis produk IAK (field product_type, huruf kecil) yang disinkronkan dan dijual.
    // Kosong = semua jenis. Jenis yang sebenarnya terlihat dari: php artisan ppob:sync --dry-run
    'enabled_types' => ['pulsa', 'data', 'pln', 'etoll', 'game', 'voucher', 'pgn', 'emeterai'],
];