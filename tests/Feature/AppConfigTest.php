<?php

namespace Tests\Feature;

use App\Models\HomeSection;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\BrandingSettingSeeder;
use Database\Seeders\HomeSectionSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AppConfigTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SettingSeeder::class);
        $this->seed(BrandingSettingSeeder::class);
        $this->seed(HomeSectionSeeder::class);
    }

    private function admin(): string
    {
        $a = User::factory()->create();
        Role::findOrCreate('admin', 'web');
        $a->assignRole('admin');

        return $a->createToken('uji')->plainTextToken;
    }

    private function kirim(string $method, string $uri, ?string $token = null, array $data = [])
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        if ($token !== null) {
            $this->withToken($token);
        }

        return $this->json($method, '/api/v1' . $uri, $data);
    }

    private function unggah(string $token, UploadedFile $file)
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->withToken($token)->withHeader('Accept', 'application/json')
            ->post('/api/v1/admin/branding/logo', ['logo' => $file]);
    }

    public function test_konfigurasi_publik_memuat_merek_dan_bagian_beranda(): void
    {
        $res = $this->kirim('GET', '/app-config')->assertOk();

        $res->assertJsonPath('data.app.name', 'Nexora')
            ->assertJsonPath('data.app.min_version', '1.0.0')
            ->assertJsonPath('data.app.maintenance_mode', false)
            ->assertJsonPath('data.branding.logo_url', null)
            ->assertJsonPath('data.branding.colors.primary', '#FF5F00')
            ->assertJsonPath('data.branding.colors.secondary', '#3C9AFB')
            ->assertJsonPath('data.branding.colors.neutral', '#475569')
            ->assertJsonPath('data.branding.colors.border', '#E2E8F0')
            ->assertJsonPath('data.branding.colors.error', '#FF0000')
            ->assertJsonCount(5, 'data.home_sections')
            ->assertJsonPath('data.home_sections.0.code', 'banners')
            ->assertJsonPath('data.home_sections.0.type', 'banner_slider')
            ->assertJsonPath('data.home_sections.4.code', 'best_sellers');

        $this->assertSame(12, strlen((string) $res->json('data.config_version')));
    }

    public function test_tanpa_data_tetap_memakai_nilai_bawaan(): void
    {
        Setting::query()->delete();
        HomeSection::query()->delete();
        Cache::flush();

        $this->kirim('GET', '/app-config')->assertOk()
            ->assertJsonPath('data.app.name', 'Nexora')
            ->assertJsonPath('data.app.min_version', '1.0.0')
            ->assertJsonPath('data.branding.colors.primary', '#FF5F00')
            ->assertJsonPath('data.branding.logo_url', null)
            ->assertJsonPath('data.home_sections', []);
    }

    public function test_admin_mengubah_warna_dan_versi_tercatat_di_konfigurasi(): void
    {
        $token = $this->admin();
        $awal  = $this->kirim('GET', '/app-config')->json('data.config_version');

        $this->kirim('PUT', '/admin/settings/branding.primary_color', $token, ['value' => '#aa3300'])
            ->assertOk()->assertJsonPath('data.value', '#AA3300');

        $this->kirim('PUT', '/admin/settings/app.min_version', $token, ['value' => '1.2.3'])->assertOk();

        $baru = $this->kirim('GET', '/app-config')->assertOk()
            ->assertJsonPath('data.branding.colors.primary', '#AA3300')
            ->assertJsonPath('data.app.min_version', '1.2.3');

        $this->assertNotSame($awal, $baru->json('data.config_version'));
    }

    public function test_warna_dan_versi_tidak_valid_ditolak(): void
    {
        $token = $this->admin();

        foreach ([
            ['branding.primary_color', 'merah'],
            ['branding.primary_color', '#FFF'],
            ['branding.primary_color', '#FFFFFF'],
            ['branding.neutral_color', '#CCCCCC'],
            ['branding.error_color', '#FFFF99'],
            ['app.min_version', '1.0'],
            ['app.min_version', 'v1.0.0'],
            ['branding.logo_path', 'branding/apa-saja.png'],
        ] as [$nama, $nilai]) {
            $this->kirim('PUT', "/admin/settings/{$nama}", $token, ['value' => $nilai])
                ->assertStatus(422)->assertJsonValidationErrors(['value']);
        }

        $this->kirim('GET', '/app-config')
            ->assertJsonPath('data.branding.colors.primary', '#FF5F00')
            ->assertJsonPath('data.app.min_version', '1.0.0')
            ->assertJsonPath('data.branding.logo_url', null);
    }

    public function test_unggah_ganti_dan_hapus_logo(): void
    {
        Storage::fake('public');
        $token = $this->admin();

        $res = $this->unggah($token, UploadedFile::fake()->image('logo.png', 300, 300))->assertOk();
        $res->assertJsonStructure(['data' => ['logo_url']]);

        $lama = Setting::getValue('branding.logo_path');
        $this->assertStringStartsWith('branding/logo-', $lama);
        Storage::disk('public')->assertExists($lama);
        $this->assertSame($res->json('data.logo_url'), $this->kirim('GET', '/app-config')->json('data.branding.logo_url'));

        $this->unggah($token, UploadedFile::fake()->image('baru.jpg', 200, 200))->assertOk();
        $baru = Setting::getValue('branding.logo_path');
        $this->assertNotSame($lama, $baru);
        Storage::disk('public')->assertMissing($lama);
        Storage::disk('public')->assertExists($baru);

        $this->unggah($token, UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf'))
            ->assertStatus(422)->assertJsonValidationErrors(['logo']);
        $this->unggah($token, UploadedFile::fake()->image('kecil.png', 20, 20))->assertStatus(422);
        Storage::disk('public')->assertExists($baru);

        $this->kirim('DELETE', '/admin/branding/logo', $token)->assertOk();
        Storage::disk('public')->assertMissing($baru);
        $this->assertNull($this->kirim('GET', '/app-config')->json('data.branding.logo_url'));
    }

    public function test_hanya_admin(): void
    {
        $pelanggan = User::factory()->create()->createToken('uji')->plainTextToken;

        $this->kirim('PUT', '/admin/settings/branding.primary_color', null, ['value' => '#112233'])->assertUnauthorized();
        $this->kirim('PUT', '/admin/settings/branding.primary_color', $pelanggan, ['value' => '#112233'])->assertForbidden();
        $this->unggah($pelanggan, UploadedFile::fake()->image('l.png', 100, 100))->assertForbidden();
        $this->kirim('DELETE', '/admin/branding/logo', $pelanggan)->assertForbidden();
        $this->kirim('POST', '/admin/branding/logo', null)->assertUnauthorized();
    }
}