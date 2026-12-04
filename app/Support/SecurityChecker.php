<?php

namespace App\Support;

use App\Models\User;

/** Daftar pemeriksaan kesiapan production. "wajib" yang gagal berarti belum boleh rilis. */
class SecurityChecker
{
    /** @return array<int, array{id: string, label: string, lulus: bool, wajib: bool}> */
    public function jalankan(): array
    {
        $koneksi = (string) config('database.default');
        $asal    = (array) config('cors.allowed_origins', ['*']);

        $baris = [
            ['env_production', 'APP_ENV adalah production', app()->environment('production'), true],
            ['debug', 'APP_DEBUG nonaktif', ! config('app.debug'), true],
            ['app_key', 'APP_KEY terisi', filled(config('app.key')), true],
            ['url_https', 'APP_URL memakai https', str_starts_with((string) config('app.url'), 'https://'), true],
            ['antrean', 'Antrean bukan sync', config('queue.default') !== 'sync', true],
            ['db_password', 'Password database terisi', filled(config("database.connections.{$koneksi}.password")), true],
            ['midtrans_key', 'Kunci server Midtrans terisi', filled(config('midtrans.server_key')), true],
            ['midtrans_production', 'Midtrans memakai mode production', (bool) config('midtrans.is_production', false), true],
            ['mail', 'Email tidak memakai driver log atau array', ! in_array(config('mail.default'), ['log', 'array'], true), true],
            ['storage_link', 'Tautan storage tersedia (php artisan storage:link)', is_link(public_path('storage')) || is_dir(public_path('storage')), true],
            ['akun_demo', 'Tidak ada akun demo @nexora.test', ! User::withTrashed()->where('email', 'like', '%@nexora.test')->exists(), true],
            ['cors', 'CORS tidak terbuka untuk semua asal', ! in_array('*', $asal, true), false],
            ['session_secure', 'Cookie sesi hanya lewat https', config('session.secure') === true, false],
            ['super_admin', 'Ada akun super admin', User::query()->whereHas('roles', fn ($q) => $q->where('name', 'super_admin'))->exists(), false],
        ];

        return array_map(fn (array $b) => ['id' => $b[0], 'label' => $b[1], 'lulus' => (bool) $b[2], 'wajib' => $b[3]], $baris);
    }
}