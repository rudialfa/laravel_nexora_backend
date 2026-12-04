<?php

namespace App\Console\Commands;

use App\Services\MaintenanceService;
use Illuminate\Console\Command;

class CompleteOrdersCommand extends Command
{
    protected $signature = 'nexora:complete-orders {--dry-run : Hanya menghitung, tidak mengubah apa pun}';

    protected $description = 'Menyelesaikan otomatis pesanan delivered yang lewat batas konfirmasi pembeli.';

    public function handle(MaintenanceService $service): int
    {
        $dry = (bool) $this->option('dry-run');
        $n   = $service->completeDelivered($dry);

        $this->info(($dry ? 'Calon diselesaikan: ' : 'Pesanan diselesaikan: ') . $n);

        return self::SUCCESS;
    }
}