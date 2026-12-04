<?php

namespace Tests\Feature;

use App\Models\Setting;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SiapkanTransaksiAdmin;
use Tests\TestCase;

class AdminSettingTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanTransaksiAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SettingSeeder::class);
    }

    private function ubah(string $token, string $nama, mixed $nilai)
    {
        return $this->panggil('PUT', "/api/v1/admin/settings/{$nama}", ['value' => $nilai], $token);
    }

    public function test_daftar_pengaturan_dikelompokkan_per_bagian(): void
    {
        [, $token] = $this->adminBaru();

        $r = $this->panggil('GET', '/api/v1/admin/settings', [], $token)->assertOk();

        $bagian = $r->json('data.sections');
        $this->assertEqualsCanonicalizing(['marketplace', 'order', 'payment', 'withdrawal'], array_keys($bagian));

        $nama = collect($bagian['marketplace'])->pluck('name')->all();
        $this->assertContains('marketplace.commission_rate', $nama);

        $komisi = collect($bagian['marketplace'])->firstWhere('name', 'marketplace.commission_rate');
        $this->assertEquals(5, $komisi['value']);
        $this->assertSame('float', $komisi['type']);
        $this->assertFalse($komisi['is_public']);
    }

    public function test_pengaturan_diubah_bertipe_dan_tercatat_pelakunya(): void
    {
        [$admin, $token] = $this->adminBaru();

        $this->ubah($token, 'marketplace.commission_rate', 7.5)->assertOk()->assertJsonPath('data.value', 7.5);
        $this->assertSame(7.5, Setting::getValue('marketplace.commission_rate'));
        $this->assertSame($admin->id, (int) Setting::query()->where('name', 'marketplace.commission_rate')->value('updated_by'));

        $this->ubah($token, 'marketplace.maintenance_mode', true)->assertOk()->assertJsonPath('data.value', true);
        $this->assertTrue(Setting::getValue('marketplace.maintenance_mode'));

        $this->ubah($token, 'payment.expiry_hours', 12)->assertOk();
        $this->assertSame(12, Setting::getValue('payment.expiry_hours'));

        $this->ubah($token, 'payment.allowed_types', ['bank_transfer', 'qris', 'qris'])->assertOk();
        $this->assertSame(['bank_transfer', 'qris'], Setting::getValue('payment.allowed_types'));

        $this->ubah($token, 'marketplace.name', 'Nexora Baru')->assertOk();
        $this->assertSame('Nexora Baru', Setting::getValue('marketplace.name'));
    }

    public function test_nilai_tidak_valid_ditolak_dan_tidak_mengubah_apa_pun(): void
    {
        [, $token] = $this->adminBaru();

        foreach ([150, -1, 'abc', null] as $nilai) {
            $this->ubah($token, 'marketplace.commission_rate', $nilai)->assertStatus(422)->assertJsonValidationErrors('value');
        }

        $this->ubah($token, 'marketplace.maintenance_mode', 'ya')->assertStatus(422);
        $this->ubah($token, 'marketplace.maintenance_mode', 1)->assertStatus(422);
        $this->ubah($token, 'payment.expiry_hours', 0)->assertStatus(422);
        $this->ubah($token, 'payment.expiry_hours', 100)->assertStatus(422);
        $this->ubah($token, 'payment.expiry_hours', 12.5)->assertStatus(422);
        $this->ubah($token, 'withdrawal.min_amount', 5000)->assertStatus(422);
        $this->ubah($token, 'payment.allowed_types', [])->assertStatus(422);
        $this->ubah($token, 'payment.allowed_types', ['paypal'])->assertStatus(422);
        $this->ubah($token, 'payment.allowed_types', 'bank_transfer')->assertStatus(422);

        $this->panggil('PUT', '/api/v1/admin/settings/marketplace.commission_rate', [], $token)
            ->assertStatus(422)->assertJsonValidationErrors('value');

        $this->ubah($token, 'tidak.ada', 1)->assertNotFound();

        $this->assertSame(5.0, Setting::getValue('marketplace.commission_rate'));
        $this->assertFalse(Setting::getValue('marketplace.maintenance_mode'));
        $this->assertSame(24, Setting::getValue('payment.expiry_hours'));
        $this->assertSame(['bank_transfer'], Setting::getValue('payment.allowed_types'));
    }

    public function test_hanya_admin(): void
    {
        [, $tokenPembeli] = $this->penggunaPeran('customer');
        [, $tokenPenjual] = $this->penggunaPeran('seller');

        foreach ([null, $tokenPembeli, $tokenPenjual] as $token) {
            $kode = $token === null ? 401 : 403;

            $this->panggil('GET', '/api/v1/admin/settings', [], $token)->assertStatus($kode);
            $this->ubah($token ?? '', 'marketplace.commission_rate', 1)->assertStatus($kode);
        }

        $this->assertSame(5.0, Setting::getValue('marketplace.commission_rate'));
    }
}
