<?php

namespace Tests\Feature;

use App\Models\EcosystemApp;
use App\Models\HomeSection;
use App\Models\Page;
use App\Models\Setting;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SiapkanTransaksiAdmin;
use Tests\TestCase;

class PublicContentTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanTransaksiAdmin;

    public function test_halaman_hanya_yang_terbit(): void
    {
        Page::query()->create(['slug' => 'syarat-ketentuan', 'title' => 'Syarat dan Ketentuan', 'content' => 'Isi syarat.', 'is_published' => true]);
        Page::query()->create(['slug' => 'draf-baru', 'title' => 'Draf', 'content' => 'Belum terbit.', 'is_published' => false]);

        $daftar = $this->panggil('GET', '/api/v1/pages')->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame('syarat-ketentuan', $daftar->json('data.0.slug'));
        $this->assertArrayNotHasKey('content', $daftar->json('data.0'));

        $this->panggil('GET', '/api/v1/pages/syarat-ketentuan')->assertOk()->assertJsonPath('data.content', 'Isi syarat.');
        $this->panggil('GET', '/api/v1/pages/draf-baru')->assertNotFound();
        $this->panggil('GET', '/api/v1/pages/tidak-ada')->assertNotFound();
    }

    public function test_aplikasi_ekosistem_hanya_yang_aktif_dan_berurutan(): void
    {
        EcosystemApp::query()->create(['name' => 'Gudang Pro', 'slug' => 'gudang-pro', 'sort_order' => 2]);
        EcosystemApp::query()->create([
            'name' => 'Absen Pintar',
            'slug' => 'absen-pintar',
            'sort_order' => 1,
            'play_store_url' => 'https://play.google.com/store/apps/details?id=id.nexora.absen',
        ]);
        EcosystemApp::query()->create(['name' => 'Tersembunyi', 'slug' => 'tersembunyi', 'sort_order' => 3, 'is_active' => false]);

        $r = $this->panggil('GET', '/api/v1/ecosystem-apps')->assertOk()->assertJsonCount(2, 'data');

        $this->assertSame(['absen-pintar', 'gudang-pro'], collect($r->json('data'))->pluck('slug')->all());
        $this->assertSame([true, false], collect($r->json('data'))->pluck('available')->all());

        $this->panggil('GET', '/api/v1/ecosystem-apps/absen-pintar')->assertOk()->assertJsonPath('data.available', true);
        $this->panggil('GET', '/api/v1/ecosystem-apps/tersembunyi')->assertNotFound();
    }

    public function test_pengaturan_publik_hanya_yang_bertanda_publik(): void
    {
        $this->seed(SettingSeeder::class);

        $s = $this->panggil('GET', '/api/v1/settings/public')->assertOk()->json('data.settings');

        $this->assertSame('Nexora', $s['marketplace.name']);
        $this->assertFalse($s['marketplace.maintenance_mode']);
        $this->assertSame(['bank_transfer'], $s['payment.allowed_types']);

        $this->assertArrayNotHasKey('marketplace.commission_rate', $s);
        $this->assertArrayNotHasKey('withdrawal.min_amount', $s);
        $this->assertArrayNotHasKey('shipping.platform_absorb_limit', $s);

        Setting::put('marketplace.name', 'Nexora Baru');

        $this->assertSame('Nexora Baru', $this->panggil('GET', '/api/v1/settings/public')->json('data.settings')['marketplace.name']);
    }

    public function test_bagian_beranda_aktif_berurutan(): void
    {
        HomeSection::query()->create(['code' => 'baru_masuk', 'title' => 'Baru Masuk', 'type' => 'new_products', 'sort_order' => 2]);
        HomeSection::query()->create(['code' => 'unggulan', 'title' => 'Unggulan', 'type' => 'featured_products', 'config' => ['limit' => 8], 'sort_order' => 1]);
        HomeSection::query()->create(['code' => 'mati', 'title' => 'Nonaktif', 'type' => 'best_sellers', 'sort_order' => 3, 'is_active' => false]);

        $r = $this->panggil('GET', '/api/v1/home/sections')->assertOk()->assertJsonCount(2, 'data');

        $this->assertSame(['unggulan', 'baru_masuk'], collect($r->json('data'))->pluck('code')->all());
        $this->assertSame(8, $r->json('data.0.config.limit'));
    }
}
