<?php

namespace App\Console\Commands;

use App\Services\MaintenanceService;
use Illuminate\Console\Command;

class DailySummaryCommand extends Command
{
    protected $signature = 'nexora:daily-summary';

    protected $description = 'Mengirim ringkasan harian (kemarin) ke semua admin aktif sebagai notifikasi sistem.';

    public function handle(MaintenanceService $service): int
    {
        $this->info('Ringkasan dikirim ke ' . $service->adminSummary() . ' admin.');

        return self::SUCCESS;
    }
}