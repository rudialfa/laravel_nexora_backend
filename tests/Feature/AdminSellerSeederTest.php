<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminSellerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminSellerSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_membuat_akun_dengan_peran_yang_benar(): void
    {
        $this->seed(AdminSellerSeeder::class);

        $harapan = [
            'super-admin@nexora.test' => 'super_admin',
            'admin@nexora.test'       => 'admin',
            'demo-seller@nexora.test' => 'seller',
        ];

        foreach ($harapan as $email => $peran) {
            $user = User::query()->where('email', $email)->first();

            $this->assertNotNull($user, "Akun $email belum dibuat.");
            $this->assertTrue($user->hasRole($peran), "$email seharusnya berperan $peran.");
        }
    }

    public function test_dijalankan_dua_kali_tidak_menggandakan_akun(): void
    {
        $this->seed(AdminSellerSeeder::class);
        $this->seed(AdminSellerSeeder::class);

        $this->assertSame(1, User::query()->where('email', 'admin@nexora.test')->count());
        $this->assertSame(1, User::query()->where('email', 'super-admin@nexora.test')->count());
        $this->assertSame(1, User::query()->where('email', 'demo-seller@nexora.test')->count());
    }

    public function test_akun_admin_hasil_seeder_bisa_login(): void
    {
        $this->seed(AdminSellerSeeder::class);

        $this->postJson('/api/v1/auth/login', [
            'email'    => 'admin@nexora.test',
            'password' => AdminSellerSeeder::PASSWORD,
        ])->assertOk()->assertJsonPath('success', true);
    }
}