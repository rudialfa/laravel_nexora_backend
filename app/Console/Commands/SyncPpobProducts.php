<?php

namespace App\Console\Commands;

use App\Services\Iak\ProductSyncService;
use Illuminate\Console\Command;
use Throwable;

class SyncPpobProducts extends Command
{
    protected $signature = 'ppob:sync {--dry-run : Hanya menampilkan ringkasan, tidak menyimpan}';

    protected $description = 'Sinkronkan produk PPOB (harga modal dan status) dari IAK.';

    public function handle(ProductSyncService $sync): int
    {
        try {
            $r = $sync->sync((bool) $this->option('dry-run'));
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Total dari IAK: {$r['total']}");
        $this->table(
            ['Jenis (product_type)', 'Jumlah'],
            collect($r['types'])->map(fn ($n, $t) => [$t === '' ? '(kosong)' : $t, $n])->values()->all()
        );

        if ($this->option('dry-run')) {
            $this->warn('Dry-run: tidak ada yang disimpan.');
            $this->line('Contoh item: ' . json_encode($r['sample'][0] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $this->info("Baru: {$r['created']}, diperbarui: {$r['updated']}, dilewati: {$r['skipped']}, dinonaktifkan: {$r['deactivated']}");

        return self::SUCCESS;
    }
}