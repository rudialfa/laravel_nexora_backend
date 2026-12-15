<?php
// php storage\uji_ppob.php <id-atau-email-pengguna> <nomor-tujuan> [kode-produk]
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\PpobProduct;
use App\Models\User;
use App\Services\PpobService;

$who = (string) ($argv[1] ?? '');
$user = ctype_digit($who) ? User::query()->findOrFail((int) $who) : User::query()->where('email', $who)->firstOrFail();
$q = PpobProduct::query()->sellable();
$produk = isset($argv[3]) ? $q->where('product_code', $argv[3])->firstOrFail() : $q->where('type', 'pulsa')->orderBy('price')->firstOrFail();

$svc = app(PpobService::class);
$o = $svc->createOrder($user, ['product' => $produk->uuid, 'customer_id' => $argv[2] ?? '', 'method' => 'bank_transfer', 'bank' => 'bca']);
echo json_encode($svc->present($o), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;