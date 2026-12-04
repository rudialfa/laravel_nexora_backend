<?php

namespace App\Console\Commands;

use App\Services\MaintenanceService;
use Illuminate\Console\Command;

class PruneDataCommand extends Command
{
    protected $signature = 'nexora:prune';

    protected $description = 'Membersihkan notifikasi terbaca yang lama dan log webhook sukses yang lama.';

    public function handle(MaintenanceService $service): int
    {
        $this->info('Notifikasi dihapus: ' . $service->pruneNotifications());
        $this->info('Log webhook dihapus: ' . $service->pruneWebhookLogs());

        return self::SUCCESS;
    }
}