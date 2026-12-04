<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\SiapkanTransaksiAdmin;
use Tests\TestCase;

class ScheduledJobsTest extends TestCase
{
    use RefreshDatabase, SiapkanTransaksiAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_jadwal_terdaftar(): void
    {
        Artisan::call('schedule:list');
        $keluaran = Artisan::output();

        foreach (['nexora:expire-payments', 'nexora:complete-orders', 'nexora:prune', 'sanctum:prune-expired', 'queue:prune-failed', 'nexora:daily-summary'] as $nama) {
            $this->assertStringContainsString($nama, $keluaran);
        }
    }

    public function test_perintah_kedaluwarsa_berjalan(): void
    {
        $this->artisan('nexora:expire-payments')->assertExitCode(0);
    }

    public function test_pesanan_delivered_lewat_batas_selesai_otomatis(): void
    {
        [$pembeli] = $this->pembeli();
        $order = $this->pesananDibayar($pembeli);
        $order->forceFill(['status' => Order::STATUS_DELIVERED, 'auto_complete_at' => now()->subHour()])->save();

        $this->artisan('nexora:complete-orders')->assertExitCode(0);

        $order->refresh();
        $this->assertSame(Order::STATUS_COMPLETED, $order->status);
        $this->assertSame(
            Order::ACTOR_SYSTEM,
            $order->statusHistories()->latest('id')->first()->actor_type
        );
    }

    public function test_pesanan_delivered_belum_lewat_batas_tidak_disentuh_dan_dry_run_tidak_mengubah(): void
    {
        [$pembeli] = $this->pembeli();
        $belum = $this->pesananDibayar($pembeli);
        $belum->forceFill(['status' => Order::STATUS_DELIVERED, 'auto_complete_at' => now()->addDay()])->save();

        $lewat = $this->pesananDibayar($pembeli);
        $lewat->forceFill(['status' => Order::STATUS_DELIVERED, 'auto_complete_at' => now()->subHour()])->save();

        $this->artisan('nexora:complete-orders', ['--dry-run' => true])->assertExitCode(0);

        $this->assertSame(Order::STATUS_DELIVERED, $belum->fresh()->status);
        $this->assertSame(Order::STATUS_DELIVERED, $lewat->fresh()->status);

        $this->artisan('nexora:complete-orders')->assertExitCode(0);

        $this->assertSame(Order::STATUS_DELIVERED, $belum->fresh()->status);
        $this->assertSame(Order::STATUS_COMPLETED, $lewat->fresh()->status);
    }

    public function test_prune_hanya_menghapus_notifikasi_terbaca_yang_lama(): void
    {
        $u = User::factory()->create();

        $baris = function (?string $baca, string $dibuat) use ($u) {
            DB::table('notifications')->insert([
                'id'              => (string) Str::uuid(),
                'type'            => 'App\\Notifications\\Uji',
                'notifiable_type' => User::class,
                'notifiable_id'   => $u->id,
                'data'            => '{}',
                'read_at'         => $baca,
                'created_at'      => $dibuat,
                'updated_at'      => $dibuat,
            ]);
        };

        $lama = now()->subDays(120)->toDateTimeString();
        $baru = now()->subDays(5)->toDateTimeString();

        $baris($lama, $lama); // terbaca dan lama: dihapus
        $baris(null, $lama);  // belum dibaca dan lama: tetap
        $baris($baru, $baru); // terbaca tapi baru: tetap

        $this->artisan('nexora:prune')->assertExitCode(0);

        $this->assertSame(2, DB::table('notifications')->count());
        $this->assertSame(1, DB::table('notifications')->whereNull('read_at')->count());
    }

    public function test_ringkasan_harian_dikirim_ke_admin_aktif(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['status' => 'active'])->save();
        $admin->assignRole('admin');

        $biasa = User::factory()->create();

        $this->artisan('nexora:daily-summary')->assertExitCode(0);

        $this->assertSame(1, $admin->notifications()->count());
        $this->assertSame(0, $biasa->notifications()->count());
    }
}