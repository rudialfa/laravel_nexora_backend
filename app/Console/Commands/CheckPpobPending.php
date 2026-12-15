<?php

namespace App\Console\Commands;

use App\Services\PpobService;
use Illuminate\Console\Command;

class CheckPpobPending extends Command
{
    protected $signature = 'ppob:check-pending';

    protected $description = 'Memeriksa status transaksi PPOB yang masih diproses ke IAK.';

    public function handle(PpobService $ppob): int
    {
        $h = $ppob->checkPending();

        $this->info("Diperiksa: {$h['diperiksa']}, selesai: {$h['selesai']}");

        return self::SUCCESS;
    }
}