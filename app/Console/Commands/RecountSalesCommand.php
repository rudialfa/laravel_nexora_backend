<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RecountSalesCommand extends Command
{
    protected $signature = 'nexora:recount-sales {--force : Wajib di production}';

    protected $description = 'Menghitung ulang jumlah terjual (sold_count) tiap produk dari pesanan yang sudah selesai.';

    public function handle(): int
    {
        if ($this->laravel->environment('production') && ! $this->option('force')) {
            $this->error('Di production, perintah ini harus dijalankan dengan opsi --force.');

            return self::FAILURE;
        }

        $diperbarui = DB::transaction(function () {
            $hitung = DB::table('order_items')
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->where('orders.status', 'completed')
                ->groupBy('order_items.product_id')
                ->selectRaw('order_items.product_id as product_id, sum(order_items.quantity) as total')
                ->pluck('total', 'product_id');

            // Produk tanpa pesanan selesai kembali ke nol.
            $n = DB::table('products')->where('sold_count', '>', 0)->whereNotIn('id', $hitung->keys()->all())->update(['sold_count' => 0]);

            foreach ($hitung as $produkId => $total) {
                $n += DB::table('products')->where('id', $produkId)->where('sold_count', '!=', (int) $total)->update(['sold_count' => (int) $total]);
            }

            return $n;
        });

        $this->info("Selesai: {$diperbarui} produk diperbarui.");

        return self::SUCCESS;
    }
}
