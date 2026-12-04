<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\EcosystemApp;
use App\Models\HomeSection;
use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SiapkanTransaksiAdmin;
use Tests\TestCase;

class AdminContentTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanTransaksiAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function bannerBaru(string $token, array $tambah = []): TestResponse
    {
        return $this->kirimForm('/api/v1/admin/banners', $tambah + [
            'title' => 'Promo Akhir Tahun',
            'image' => UploadedFile::fake()->image('promo.jpg', 1200, 400),
        ], $token);
    }

    public function test_banner_dibuat_dengan_gambar_dan_jadwal(): void
    {
        [, $token] = $this->adminBaru();

        $r = $this->bannerBaru($token, [
            'link_type'  => 'product',
            'link_value' => (string) Str::uuid(),
            'starts_at'  => now()->addDay()->toIso8601String(),
            'ends_at'    => now()->addDays(7)->toIso8601String(),
        ]);

        $r->assertStatus(201)
            ->assertJsonPath('data.title', 'Promo Akhir Tahun')
            ->assertJsonPath('data.status', 'scheduled')
            ->assertJsonPath('data.link_type', 'product')
            ->assertJsonPath('data.position', 'home_top')
            ->assertJsonPath('data.is_active', true);

        $this->assertNotNull($r->json('data.image_url'));
        Storage::disk('public')->assertExists(Banner::query()->firstOrFail()->image_path);

        $this->bannerBaru($token)->assertStatus(201)->assertJsonPath('data.status', 'live');
    }

    public function test_banner_menolak_data_tidak_valid(): void
    {
        [, $token] = $this->adminBaru();

        $this->bannerBaru($token, ['link_type' => 'product'])->assertStatus(422)->assertJsonValidationErrors('link_value');
        $this->bannerBaru($token, ['link_type' => 'product', 'link_value' => 'bukan-uuid'])->assertStatus(422)->assertJsonValidationErrors('link_value');
        $this->bannerBaru($token, ['link_type' => 'url', 'link_value' => 'http://contoh.com'])->assertStatus(422)->assertJsonValidationErrors('link_value');
        $this->bannerBaru($token, ['starts_at' => '2026-05-10 00:00:00', 'ends_at' => '2026-05-01 00:00:00'])->assertStatus(422)->assertJsonValidationErrors('ends_at');

        $this->kirimForm('/api/v1/admin/banners', ['title' => 'Tanpa gambar'], $token)
            ->assertStatus(422)->assertJsonValidationErrors('image');

        $this->kirimForm('/api/v1/admin/banners', ['title' => 'Bukan gambar', 'image' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], $token)
            ->assertStatus(422)->assertJsonValidationErrors('image');

        $this->assertSame(0, Banner::query()->count());
    }

    public function test_banner_diperbarui_dan_status_dihitung_server(): void
    {
        [, $token] = $this->adminBaru();
        $id        = $this->bannerBaru($token)->json('data.id');
        $uri       = "/api/v1/admin/banners/{$id}";

        $this->panggil('PATCH', $uri, ['is_active' => false], $token)->assertOk()->assertJsonPath('data.status', 'inactive');

        $this->panggil('PATCH', $uri, [
            'is_active'  => true,
            'link_type'  => 'url',
            'link_value' => 'https://nexora.test/promo',
            'ends_at'    => now()->subDay()->toIso8601String(),
        ], $token)->assertOk()->assertJsonPath('data.status', 'expired')->assertJsonPath('data.link_value', 'https://nexora.test/promo');

        $this->panggil('PATCH', $uri, ['ends_at' => null, 'link_type' => 'none'], $token)
            ->assertOk()->assertJsonPath('data.status', 'live')->assertJsonPath('data.link_value', null);

        $this->panggil('PATCH', $uri, ['link_type' => 'url', 'link_value' => 'ftp://x'], $token)
            ->assertStatus(422)->assertJsonValidationErrors('link_value');

        $this->panggil('PATCH', '/api/v1/admin/banners/999999', ['title' => 'Tidak ada'], $token)->assertNotFound();
    }

    public function test_gambar_banner_diganti_dan_banner_dihapus(): void
    {
        [, $token] = $this->adminBaru();
        $id        = $this->bannerBaru($token)->json('data.id');
        $lama      = Banner::query()->findOrFail($id)->image_path;

        $this->kirimForm("/api/v1/admin/banners/{$id}/image", ['image' => UploadedFile::fake()->image('baru.png', 1000, 300)], $token)->assertOk();

        $baru = Banner::query()->findOrFail($id)->image_path;
        $this->assertNotSame($lama, $baru);
        Storage::disk('public')->assertMissing($lama);
        Storage::disk('public')->assertExists($baru);

        $this->panggil('DELETE', "/api/v1/admin/banners/{$id}", [], $token)->assertOk();
        $this->assertSame(0, Banner::query()->count());
        Storage::disk('public')->assertMissing($baru);
    }

    public function test_urutan_banner_disimpan(): void
    {
        [, $token] = $this->adminBaru();
        $a = $this->bannerBaru($token)->json('data.id');
        $b = $this->bannerBaru($token)->json('data.id');
        $c = $this->bannerBaru($token)->json('data.id');

        $this->panggil('POST', '/api/v1/admin/banners/reorder', ['ids' => [$c, $a, $b]], $token)->assertOk();

        $urut = collect($this->panggil('GET', '/api/v1/admin/banners', [], $token)->json('data'))->pluck('id')->all();
        $this->assertSame([$c, $a, $b], $urut);

        $this->panggil('POST', '/api/v1/admin/banners/reorder', ['ids' => [$a, 999999]], $token)->assertStatus(422)->assertJsonValidationErrors('ids');
        $this->panggil('POST', '/api/v1/admin/banners/reorder', ['ids' => [$a, $a]], $token)->assertStatus(422);
    }

    public function test_bagian_beranda_dikelola(): void
    {
        [, $token] = $this->adminBaru();
        $uri       = '/api/v1/admin/home-sections';

        $r = $this->panggil('POST', $uri, ['code' => 'flash_sale', 'title' => 'Flash Sale', 'type' => 'discounted_products', 'config' => ['limit' => 8]], $token);
        $r->assertStatus(201)->assertJsonPath('data.config.limit', 8)->assertJsonPath('data.is_active', true);
        $id = $r->json('data.id');

        $this->panggil('POST', $uri, ['code' => 'flash_sale', 'title' => 'Dobel', 'type' => 'new_products'], $token)->assertStatus(422)->assertJsonValidationErrors('code');
        $this->panggil('POST', $uri, ['code' => 'Flash Sale', 'title' => 'Kode jelek', 'type' => 'new_products'], $token)->assertStatus(422)->assertJsonValidationErrors('code');
        $this->panggil('POST', $uri, ['code' => 'jenis_salah', 'title' => 'X', 'type' => 'ngawur'], $token)->assertStatus(422)->assertJsonValidationErrors('type');
        $this->panggil('POST', $uri, ['code' => 'batas_besar', 'title' => 'X', 'type' => 'new_products', 'config' => ['limit' => 99]], $token)->assertStatus(422)->assertJsonValidationErrors('config.limit');

        $this->panggil('PATCH', "{$uri}/{$id}", ['title' => 'Flash Sale Hari Ini', 'is_active' => false, 'config' => ['limit' => 12]], $token)
            ->assertOk()->assertJsonPath('data.title', 'Flash Sale Hari Ini')->assertJsonPath('data.is_active', false)->assertJsonPath('data.config.limit', 12);

        $this->panggil('PATCH', "{$uri}/{$id}", ['code' => 'ganti_kode'], $token)->assertStatus(422)->assertJsonValidationErrors('code');

        $kedua = $this->panggil('POST', $uri, ['code' => 'baru_masuk', 'title' => 'Baru Masuk', 'type' => 'new_products'], $token)->json('data.id');
        $this->panggil('POST', "{$uri}/reorder", ['ids' => [$kedua, $id]], $token)->assertOk();
        $this->assertSame([$kedua, $id], collect($this->panggil('GET', $uri, [], $token)->json('data'))->pluck('id')->all());

        $this->panggil('DELETE', "{$uri}/{$id}", [], $token)->assertOk();
        $this->assertSame(1, HomeSection::query()->count());
    }

    public function test_halaman_statis_dibersihkan_dari_html(): void
    {
        [, $token] = $this->adminBaru();
        $uri       = '/api/v1/admin/pages';

        $r = $this->panggil('POST', $uri, [
            'slug'    => 'syarat-ketentuan',
            'title'   => 'Syarat <b>dan</b> Ketentuan',
            'content' => 'Selamat datang.<script>alert(1)</script><b>Aturan</b> berlaku.',
        ], $token);

        $r->assertStatus(201)->assertJsonPath('data.title', 'Syarat dan Ketentuan')->assertJsonPath('data.is_published', true);
        $this->assertStringNotContainsString('<script', $r->json('data.content'));
        $this->assertStringNotContainsString('<b>', $r->json('data.content'));
        $this->assertStringContainsString('Aturan', $r->json('data.content'));

        $this->panggil('POST', $uri, ['slug' => 'syarat-ketentuan', 'title' => 'Dobel', 'content' => 'x'], $token)->assertStatus(422)->assertJsonValidationErrors('slug');
        $this->panggil('POST', $uri, ['slug' => 'Syarat Baru!', 'title' => 'Jelek', 'content' => 'x'], $token)->assertStatus(422)->assertJsonValidationErrors('slug');

        $this->panggil('PATCH', "{$uri}/syarat-ketentuan", ['is_published' => false, 'content' => 'Isi baru'], $token)
            ->assertOk()->assertJsonPath('data.is_published', false)->assertJsonPath('data.content', 'Isi baru');

        $daftar = $this->panggil('GET', $uri, [], $token)->assertOk();
        $this->assertFalse($daftar->json('data.0.is_published'));
        $this->assertArrayNotHasKey('content', $daftar->json('data.0'));

        $this->panggil('PATCH', "{$uri}/syarat-ketentuan", ['slug' => 'ganti'], $token)->assertStatus(422);

        $this->panggil('DELETE', "{$uri}/syarat-ketentuan", [], $token)->assertOk();
        $this->panggil('GET', "{$uri}/syarat-ketentuan", [], $token)->assertNotFound();
        $this->assertSame(0, Page::query()->count());
    }

    public function test_aplikasi_ekosistem_diedit(): void
    {
        [, $token] = $this->adminBaru();
        EcosystemApp::query()->create(['name' => 'Absen Pintar', 'slug' => 'absen-pintar']);
        $uri = '/api/v1/admin/ecosystem-apps/absen-pintar';

        $this->panggil('GET', '/api/v1/admin/ecosystem-apps', [], $token)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.available', false);

        $this->panggil('PATCH', $uri, [
            'play_store_url' => 'https://play.google.com/store/apps/details?id=id.nexora.absen',
            'tagline'        => 'Absensi <i>mudah</i> dan cepat',
        ], $token)->assertOk()->assertJsonPath('data.available', true)->assertJsonPath('data.tagline', 'Absensi mudah dan cepat');

        $this->panggil('PATCH', $uri, ['play_store_url' => 'http://play.google.com/store/apps/details?id=id.nexora.absen'], $token)
            ->assertStatus(422)->assertJsonValidationErrors('play_store_url');
        $this->panggil('PATCH', $uri, ['play_store_url' => 'https://contoh.com/aplikasi'], $token)
            ->assertStatus(422)->assertJsonValidationErrors('play_store_url');

        $this->panggil('PATCH', $uri, ['play_store_url' => null], $token)->assertOk()->assertJsonPath('data.available', false);

        $r = $this->kirimForm("{$uri}/image/icon", ['image' => UploadedFile::fake()->image('ikon.png', 512, 512)], $token)->assertOk();
        $this->assertNotNull($r->json('data.icon_url'));
        Storage::disk('public')->assertExists(EcosystemApp::query()->firstOrFail()->icon_path);

        $this->kirimForm("{$uri}/image/logo", ['image' => UploadedFile::fake()->image('x.png')], $token)->assertNotFound();
        $this->panggil('GET', '/api/v1/admin/ecosystem-apps/tidak-ada', [], $token)->assertNotFound();
    }

    public function test_hanya_admin(): void
    {
        [, $tokenPembeli] = $this->penggunaPeran('customer');
        [, $tokenPenjual] = $this->penggunaPeran('seller');

        foreach ([null, $tokenPembeli, $tokenPenjual] as $token) {
            $kode = $token === null ? 401 : 403;

            foreach (['/banners', '/home-sections', '/pages', '/ecosystem-apps'] as $path) {
                $this->panggil('GET', "/api/v1/admin{$path}", [], $token)->assertStatus($kode);
            }

            $this->panggil('POST', '/api/v1/admin/pages', ['slug' => 'uji-akses', 'title' => 'X', 'content' => 'x'], $token)->assertStatus($kode);
        }

        $this->assertSame(0, Page::query()->count());
    }
}
