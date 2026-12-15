<?php
// php storage\cari_produk.php <jenis> <potongan-nama-merek>
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$rows = App\Models\PpobProduct::query()->sellable()
    ->where('type', $argv[1] ?? 'pulsa')
    ->where('brand', 'like', '%' . ($argv[2] ?? '') . '%')
    ->orderBy('price')->limit(8)->get();
foreach ($rows as $p) {
    echo $p->product_code . ' | ' . $p->brand . ' | ' . $p->name . ' | modal=' . $p->base_price . ' | jual=' . $p->price . PHP_EOL;
}
echo 'ditampilkan: ' . $rows->count() . PHP_EOL;