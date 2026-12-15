<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

foreach (App\Models\PpobOrder::query()->orderByDesc('id')->limit(5)->get() as $o) {
    echo $o->number . ' | ' . $o->status . ' | bayar=' . $o->payment_status . ' | total=' . $o->gross_amount
        . ' | sn=' . ($o->sn ? 'ada' : '-') . ' | refund=' . $o->refund_status . '/' . $o->refund_amount
        . ' | alasan=' . ($o->failure_reason ?: '-') . PHP_EOL;
}