<?php

namespace App\Console\Commands;

use App\Models\PpobOrder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PpobAlertRefunds extends Command
{
    protected $signature = 'ppob:alert-refunds';

    protected $description = 'Mencatat peringatan di log bila ada refund pesanan digital yang menunggu terlalu lama.';

    public function handle(): int
    {
        $menit = (int) config('ppob_ops.refund_alert_min', 60);

        $q = PpobOrder::query()
            ->where('refund_status', PpobOrder::REFUND_PENDING)
            ->whereRaw('COALESCE(completed_at, paid_at, created_at) <= ?', [now()->subMinutes($menit)]);

        $jumlah = (clone $q)->count();
        $nilai  = (int) (clone $q)->sum('refund_amount');

        if ($jumlah > 0) {
            Log::error('Refund pesanan digital menunggu lebih dari ' . $menit . ' menit', ['jumlah' => $jumlah, 'nilai' => $nilai]);
        }

        $this->info($jumlah . ' refund tertahan, total Rp' . number_format($nilai, 0, ',', '.'));

        return self::SUCCESS;
    }
}