<?php

return [
    // Jenis produk IAK (field product_type, huruf kecil) yang disinkronkan dan dijual.
    // Kosong = semua jenis. Jenis yang sebenarnya terlihat dari: php artisan ppob:sync --dry-run
    'enabled_types' => ['pulsa', 'data', 'pln', 'etoll', 'game', 'voucher', 'pgn', 'emeterai'],

    // Layanan tagihan (pascabayar): PLN, PDAM, BPJS, internet, cicilan, dan sejenisnya.
    'pasca' => [
        'categories'             => ['pln', 'pdam', 'bpjs', 'internet', 'tv', 'hp', 'finance', 'gas', 'pbb', 'asuransi'],
        // Untung minimal per tagihan (rupiah) di atas modal IAK (selling_price), setelah biaya QRIS.
        'margin'                 => (int) env('PPOB_PASCA_MARGIN', 700),
        'gateway_fee_percent'    => (float) env('PPOB_PASCA_FEE_PERCENT', 0.78),
        'round'                  => 100,
        // Hasil cek tagihan hanya berlaku sebentar; sesudah itu pembeli harus cek ulang.
        'inquiry_ttl_minutes'    => 5,
        'payment_expiry_minutes' => 10,
    ],
];