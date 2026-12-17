<?php

return [
    // Biaya QRIS (persen dari harga jual, sudah termasuk PPN). Asumsi: 0,7% + PPN 11% = 0,777%.
    'fee_percent' => (float) env('PPOB_QRIS_FEE_PERCENT', 0.78),

    // Aturan bertingkat. Dipakai tingkat terakhir yang min_base-nya <= modal.
    // untung = max(flat, percent% dari modal); harga = ceil((modal + untung) / (1 - fee)) dibulatkan ke step.
    'tiers' => [
        ['min_base' => 0,      'flat' => 300, 'percent' => 0.0, 'step' => 100],
        ['min_base' => 10000,  'flat' => 350, 'percent' => 0.0, 'step' => 100],
        ['min_base' => 30000,  'flat' => 500, 'percent' => 0.0, 'step' => 100],
        ['min_base' => 100000, 'flat' => 600, 'percent' => 0.6, 'step' => 500],
        ['min_base' => 500000, 'flat' => 0,   'percent' => 0.5, 'step' => 1000],
    ],
];
