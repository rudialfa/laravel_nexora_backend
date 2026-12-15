<?php

namespace App\Jobs;

use App\Services\PpobService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;

/** Meneruskan pesanan PPOB yang sudah dibayar ke IAK. Aman dijalankan ulang: pesanan hanya diklaim sekali. */
class ProcessPpobOrder implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    public function __construct(public int $orderId) {}

    public function handle(PpobService $ppob): void
    {
        $ppob->processPaid($this->orderId);
    }
}