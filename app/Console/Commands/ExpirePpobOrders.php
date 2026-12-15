<?php

namespace App\Console\Commands;

use App\Services\PpobService;
use Illuminate\Console\Command;

class ExpirePpobOrders extends Command
{
    protected $signature = 'ppob:expire-orders';

    protected $description = 'Menutup pesanan PPOB yang melewati batas waktu pembayaran.';

    public function handle(PpobService $ppob): int
    {
        $this->info('Pesanan kedaluwarsa diproses: ' . $ppob->expireOverdue());

        return self::SUCCESS;
    }
}