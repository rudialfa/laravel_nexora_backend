<?php

namespace App\Console\Commands;

use App\Models\PpobOrder;
use App\Services\MidtransService;
use App\Services\PpobService;
use Illuminate\Console\Command;
use Throwable;

class SyncPpobPayments extends Command
{
    protected $signature = 'ppob:sync-payments';

    protected $description = 'Memastikan status bayar pesanan layanan digital langsung ke Midtrans (pengaman bila notifikasi tidak sampai).';

    public function handle(MidtransService $midtrans, PpobService $ppob): int
    {
        $pesanan = PpobOrder::query()
            ->whereIn('payment_status', ['pending', 'expired'])
            ->where('payment_expires_at', '>', now()->subHours(3))
            ->where('created_at', '<', now()->subSeconds(20))
            ->orderBy('id')
            ->limit(50)
            ->get();

        $diperiksa = 0;
        $diproses  = 0;

        foreach ($pesanan as $o) {
            $diperiksa++;

            try {
                $b = $midtrans->status((string) $o->midtrans_order_id);
            } catch (Throwable) {
                continue;
            }

            if (($b['order_id'] ?? null) !== $o->midtrans_order_id
                || ! is_string($b['transaction_status'] ?? null)
                || ! is_string($b['gross_amount'] ?? null)
                || $b['transaction_status'] === 'pending') {
                continue;
            }

            $hasil = $ppob->handleNotification($b);
            $diproses++;

            $this->line($o->number . ': ' . $b['transaction_status'] . ' => ' . ($hasil['message'] ?? '-'));
        }

        $this->info("Diperiksa: {$diperiksa}, ditindaklanjuti: {$diproses}");

        return self::SUCCESS;
    }
}