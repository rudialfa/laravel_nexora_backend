<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Throwable;

/**
 * Akun awal untuk pengembangan: super admin, admin, dan (lewat nexora:demo-data)
 * penjual berikut tokonya. Aman dijalankan berulang. Tidak berjalan di production.
 *
 * Jalankan: php artisan db:seed --class=AdminSellerSeeder
 */
class AdminSellerSeeder extends Seeder
{
    public const PASSWORD = 'Rahasia123';

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('AdminSellerSeeder tidak boleh dijalankan di production.');

            return;
        }

        foreach (['customer', 'seller', 'admin', 'super_admin'] as $peran) {
            Role::findOrCreate($peran, 'web');
        }

        $this->akun('Super Admin', 'super-admin@nexora.test', 'super_admin');
        $this->akun('Admin Nexora', 'admin@nexora.test', 'admin');

        // Penjual dan tokonya dibuat oleh perintah demo yang sudah ada.
        try {
            Artisan::call('nexora:demo-data');
        } catch (Throwable $e) {
            $this->command?->warn('nexora:demo-data gagal: ' . $e->getMessage());
        }

        $this->command?->info('Akun siap. Password semua akun: ' . self::PASSWORD);
    }

    private function akun(string $nama, string $email, string $peran): void
    {
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $data = [
                'name'              => $nama,
                'email'             => $email,
                'password'          => self::PASSWORD, // di-hash oleh cast "hashed" pada model User
                'email_verified_at' => now(),
            ];

            if (Schema::hasColumn('users', 'uuid')) {
                $data['uuid'] = (string) Str::uuid7();
            }

            if (Schema::hasColumn('users', 'status')) {
                $data['status'] = 'active';
            }

            $user = new User();
            $user->forceFill($data)->save();
        }

        if (! $user->hasRole($peran)) {
            $user->assignRole($peran);
        }
    }
}