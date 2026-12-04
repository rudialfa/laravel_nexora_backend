<?php

namespace App\Console\Commands;

use App\Support\SecurityChecker;
use Illuminate\Console\Command;

class SecurityCheckCommand extends Command
{
    protected $signature = 'nexora:security-check';

    protected $description = 'Memeriksa kesiapan keamanan sebelum rilis ke production. Gagal bila ada pemeriksaan wajib yang tidak lulus.';

    public function handle(SecurityChecker $pemeriksa): int
    {
        $hasil = $pemeriksa->jalankan();

        $this->table(
            ['Pemeriksaan', 'Hasil', 'Tingkat'],
            array_map(fn (array $b) => [$b['label'], $b['lulus'] ? 'LULUS' : 'GAGAL', $b['wajib'] ? 'wajib' : 'saran'], $hasil)
        );

        $gagalWajib = count(array_filter($hasil, fn (array $b) => ! $b['lulus'] && $b['wajib']));
        $gagalSaran = count(array_filter($hasil, fn (array $b) => ! $b['lulus'] && ! $b['wajib']));

        if ($gagalSaran > 0) {
            $this->warn("{$gagalSaran} saran belum dipenuhi.");
        }

        if ($gagalWajib > 0) {
            $this->error("{$gagalWajib} pemeriksaan wajib belum lulus. Belum siap rilis.");

            return self::FAILURE;
        }

        $this->info('Semua pemeriksaan wajib lulus.');

        return self::SUCCESS;
    }
}