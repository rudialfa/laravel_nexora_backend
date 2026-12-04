<?php

namespace App\Console\Commands;

use App\Services\PaymentService;
use Illuminate\Console\Command;

class ExpirePaymentsCommand extends Command
{
    protected $signature = 'nexora:expire-payments';

    protected $description = 'Menutup checkout yang melewati batas waktu pembayaran (stok dan voucher dikembalikan).';

    public function handle(PaymentService $payments): int
    {
        $hasil = $payments->expireOverdue();

        $this->info('Checkout kedaluwarsa diproses: ' . (is_int($hasil) ? $hasil : '-'));

        return self::SUCCESS;
    }
}