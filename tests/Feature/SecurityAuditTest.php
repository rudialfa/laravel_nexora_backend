<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\SecurityChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_header_keamanan_dan_respons_pengguna_tidak_disimpan_cache(): void
    {
        $res = $this->getJson('/api/v1/ping');
        $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));
        $this->assertSame('DENY', $res->headers->get('X-Frame-Options'));
        $this->assertSame('no-referrer', $res->headers->get('Referrer-Policy'));

        $u     = User::factory()->create();
        $token = $u->createToken('uji')->plainTextToken;

        $saya = $this->withToken($token)->getJson('/api/v1/me')->assertOk();
        $this->assertStringContainsString('no-store', (string) $saya->headers->get('Cache-Control'));
    }

    public function test_rute_uji_hanya_ada_di_luar_production(): void
    {
        $this->getJson('/api/v1/uji-error')->assertStatus(500);

        $this->app['env'] = 'production';

        $this->getJson('/api/v1/uji-error')->assertNotFound();
        $this->postJson('/api/v1/uji-validasi', [])->assertNotFound();
        $this->getJson('/api/v1/ping')->assertOk();
    }

    public function test_batas_laju_pengaman_global_per_ip(): void
    {
        $status = [];

        for ($i = 0; $i < 600; $i++) {
            $status[$this->getJson('/api/v1/ping')->status()] = true;
        }

        $this->assertSame([200], array_keys($status));
        $this->getJson('/api/v1/ping')->assertStatus(429);
    }

    public function test_semua_rute_api_dilindungi_sesuai_perannya(): void
    {
        $publik = [
            'GET app-config', 'GET brands', 'GET categories', 'GET categories/{slug}', 'GET ecosystem-apps', 'GET ecosystem-apps/{slug}',
            'GET home', 'GET home/sections', 'GET pages', 'GET pages/{slug}', 'GET ping', 'GET products',
            'GET products/{slug}', 'GET products/{slug}/questions', 'GET products/{slug}/related', 'GET products/{slug}/reviews',
            'GET settings/public', 'GET stores/{slug}', 'GET stores/{slug}/reviews',
            'POST auth/register', 'POST auth/login', 'POST auth/forgot-password', 'POST auth/reset-password',
            'GET auth/email/verify/{id}/{hash}', 'POST webhooks/biteship', 'POST webhooks/midtrans',
            'GET uji-error', 'POST uji-validasi',
        ];

        $router      = app('router');
        $pelanggaran = [];

        foreach ($router->getRoutes() as $rute) {
            $uri = $rute->uri();

            if (! str_starts_with($uri, 'api/v1/')) {
                continue;
            }

            $metode = collect($rute->methods())->first(fn ($m) => $m !== 'HEAD');
            $pendek = substr($uri, 7);
            $kunci  = "{$metode} {$pendek}";
            $mw     = implode('|', array_map(fn ($m) => is_string($m) ? $m : 'closure', $router->gatherRouteMiddleware($rute)));
            $masuk  = str_contains($mw, 'Authenticate:sanctum');

            if (! $masuk && ! in_array($kunci, $publik, true)) {
                $pelanggaran[] = "{$kunci}: tanpa autentikasi dan tidak ada di daftar publik";
            }

            if ($masuk && $kunci !== 'POST auth/logout' && ! str_contains($mw, 'EnsureAccountIsActive')) {
                $pelanggaran[] = "{$kunci}: tanpa pemeriksaan akun aktif";
            }

            if (str_starts_with($pendek, 'admin/') && ! str_contains($mw, 'RoleMiddleware:admin|super_admin')) {
                $pelanggaran[] = "{$kunci}: rute admin tanpa role admin";
            }

            if (str_starts_with($pendek, 'seller/')
                && ! (str_contains($mw, 'RoleMiddleware:seller') || str_contains($mw, 'EnsureSellerMember'))) {
                $pelanggaran[] = "{$kunci}: rute seller tanpa role atau keanggotaan";
            }

            if (str_starts_with($pendek, 'seller/') && ! str_contains($mw, 'ResolveSellerStore')) {
                $pelanggaran[] = "{$kunci}: rute seller tanpa penyiapan toko";
            }

            if (in_array($kunci, $publik, true) && $metode !== 'GET' && $kunci !== 'POST uji-validasi' && ! str_contains($mw, 'ThrottleRequests')) {
                $pelanggaran[] = "{$kunci}: rute publik penulisan tanpa batas laju";
            }
        }

        $this->assertSame([], $pelanggaran);
    }

    public function test_pemeriksa_production_menandai_pengaturan_pengembangan(): void
    {
        $hasil = array_column((new SecurityChecker())->jalankan(), null, 'id');

        $this->assertFalse($hasil['env_production']['lulus']);
        $this->artisan('nexora:security-check')->assertExitCode(1);
    }

    public function test_pemeriksa_production_lulus_untuk_pengaturan_aman(): void
    {
        $this->app['env'] = 'production';

        config([
            'app.debug'                                                   => false,
            'app.key'                                                     => 'base64:' . base64_encode(str_repeat('a', 32)),
            'app.url'                                                     => 'https://api.nexora.test',
            'queue.default'                                               => 'database',
            'database.connections.' . config('database.default') . '.password' => 'rahasia-uji',
            'midtrans.server_key'                                         => 'SB-Mid-server-uji',
            'midtrans.is_production'                                      => true,
            'mail.default'                                                => 'smtp',
            'cors.allowed_origins'                                        => ['https://app.nexora.test'],
            'session.secure'                                              => true,
        ]);

        $hasil = array_column((new SecurityChecker())->jalankan(), null, 'id');

        foreach (['env_production', 'debug', 'app_key', 'url_https', 'antrean', 'db_password', 'midtrans_key', 'midtrans_production', 'mail', 'cors', 'session_secure'] as $id) {
            $this->assertTrue($hasil[$id]['lulus'], "Pemeriksaan {$id} seharusnya lulus.");
        }
    }
}