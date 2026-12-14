<?php

namespace App\Console\Commands;

use App\Models\PpobProduct;
use Illuminate\Console\Command;

/**
 * Atur harga jual (modal + margin) secara massal. Default hanya pratinjau.
 *
 * Contoh:
 *   php artisan ppob:set-margin --type=pulsa --flat=500
 *   php artisan ppob:set-margin --type=pulsa --flat=500 --apply
 *
 * Hanya produk yang belum punya harga jual (atau harga jualnya tidak di atas modal)
 * yang diisi. Pakai --force untuk menimpa semuanya.
 */
class SetPpobMargin extends Command
{
    protected $signature = 'ppob:set-margin
        {--type= : Jenis produk persis (mis. pulsa, data, pln)}
        {--brand= : Merek persis (mis. TELKOMSEL)}
        {--flat=0 : Margin dalam rupiah}
        {--percent=0 : Margin dalam persen dari harga modal}
        {--round=100 : Bulatkan ke atas ke kelipatan ini (0 = tanpa)}
        {--force : Timpa juga harga jual yang sudah diatur}
        {--apply : Simpan perubahan (tanpa ini hanya pratinjau)}';

    protected $description = 'Atur harga jual produk PPOB secara massal (modal + margin).';

    public function handle(): int
    {
        $flat = (int) $this->option('flat');
        $percent = (float) $this->option('percent');
        $round = (int) $this->option('round');
        $force = (bool) $this->option('force');
        $apply = (bool) $this->option('apply');

        if ($flat <= 0 && $percent <= 0) {
            $this->error('Isi --flat atau --percent (lebih dari 0).');

            return self::FAILURE;
        }

        $query = PpobProduct::query()
            ->where('base_price', '>', 0)
            ->when($this->option('type'), fn ($q, $v) => $q->where('type', $v))
            ->when($this->option('brand'), fn ($q, $v) => $q->where('brand', $v));

        if (! $force) {
            $query->where(fn ($w) => $w->whereNull('price')->orWhereColumn('price', '<=', 'base_price'));
        }

        $changed = 0;
        $sample = [];

        $query->orderBy('id')->chunkById(500, function ($chunk) use ($flat, $percent, $round, $apply, &$changed, &$sample) {
            foreach ($chunk as $product) {
                $base = (int) $product->base_price;
                $price = $base + $flat + (int) ceil($base * $percent / 100);

                if ($round > 0) {
                    $price = (int) (ceil($price / $round) * $round);
                }

                $price = max($price, $base + 1);

                if (count($sample) < 8) {
                    $sample[] = [$product->product_code, $base, $price];
                }

                if ($apply) {
                    $product->update(['price' => $price]);
                }

                $changed++;
            }
        });

        if ($changed === 0) {
            $this->warn('Tidak ada produk yang perlu diubah. Cek --type/--brand, atau pakai --force.');

            return self::SUCCESS;
        }

        $this->table(['Kode', 'Modal', 'Harga jual'], $sample);
        $this->info($apply
            ? "{$changed} produk diperbarui."
            : "{$changed} produk akan diubah. Ini hanya pratinjau; tambahkan --apply untuk menyimpan.");

        return self::SUCCESS;
    }
}