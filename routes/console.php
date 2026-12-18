<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Jadwal Nexora. Jam harian mengikuti zona laporan (Asia/Jakarta), bukan zona aplikasi (UTC).
// Server cukup menjalankan satu cron: * * * * * php artisan schedule:run
$zona = (string) config('reports.timezone', 'Asia/Jakarta');

Schedule::command('nexora:expire-payments')->everyMinute()->withoutOverlapping(5)->onOneServer();

Schedule::command('nexora:complete-orders')->everyFifteenMinutes()->withoutOverlapping(10)->onOneServer();

Schedule::command('nexora:prune')->dailyAt('02:00')->timezone($zona)->onOneServer();

Schedule::command('sanctum:prune-expired', ['--hours' => (int) config('housekeeping.sanctum_hours', 24)])
    ->dailyAt('02:30')->timezone($zona)->onOneServer();

Schedule::command('queue:prune-failed', ['--hours' => (int) config('housekeeping.failed_jobs_hours', 168)])
    ->dailyAt('02:40')->timezone($zona)->onOneServer();

Schedule::command('nexora:daily-summary')->dailyAt('07:00')->timezone($zona)->onOneServer();
// Layanan digital (PPOB). Tidak berbuat apa-apa selama PPOB_ENABLED=false.
Schedule::command('ppob:check-pending')->everyMinute()->withoutOverlapping(5)->onOneServer();
Schedule::command('ppob:expire-orders')->everyMinute()->withoutOverlapping(5)->onOneServer();
Schedule::command('ppob:sync-payments')->everyMinute()->withoutOverlapping();

// Pengaman refund dan saldo IAK. Refund otomatis tidak berbuat apa-apa selama PPOB_AUTO_REFUND=false.
Schedule::command('ppob:auto-refund')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();
Schedule::command('ppob:alert-refunds')->hourly()->onOneServer();
Schedule::command('ppob:check-balance')->everyThirtyMinutes()->onOneServer();