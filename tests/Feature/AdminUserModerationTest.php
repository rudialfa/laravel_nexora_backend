<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Store;
use App\Services\AdminModerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SiapkanModerasi;
use Tests\TestCase;

/**
 * Menguji moderasi pengguna oleh admin: daftar, penangguhan, pemulihan, hierarki, dan toko milik seller.
 */
class AdminUserModerationTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanModerasi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aturModerasi();
    }

    public function test_seluruh_endpoint_moderasi_hanya_untuk_admin(): void
    {
        $u    = $this->uuidAsing();
        $rute = [
            ['GET', '/api/v1/admin/users'],
            ['GET', "/api/v1/admin/users/{$u}"],
            ['POST', "/api/v1/admin/users/{$u}/suspend"],
            ['POST', "/api/v1/admin/users/{$u}/restore"],
            ['GET', '/api/v1/admin/stores'],
            ['GET', "/api/v1/admin/stores/{$u}"],
            ['POST', "/api/v1/admin/stores/{$u}/suspend"],
            ['POST', "/api/v1/admin/stores/{$u}/close"],
            ['POST', "/api/v1/admin/stores/{$u}/restore"],
            ['PATCH', "/api/v1/admin/stores/{$u}/commission"],
            ['GET', '/api/v1/admin/products'],
            ['GET', "/api/v1/admin/products/{$u}"],
            ['POST', "/api/v1/admin/products/{$u}/feature"],
            ['POST', "/api/v1/admin/products/{$u}/unfeature"],
            ['POST', "/api/v1/admin/products/{$u}/suspend"],
            ['POST', "/api/v1/admin/products/{$u}/restore"],
            ['GET', '/api/v1/admin/audit-logs'],
        ];

        foreach ($rute as [$method, $uri]) {
            $this->kirim($method, $uri)->assertStatus(401);
        }

        [, $nonaktif] = $this->pembeli('suspended');
        [, $biasa]    = $this->pembeli();
        $tokenSeller  = $this->tokenToko($this->tokoBaru());

        foreach ([$nonaktif, $biasa, $tokenSeller] as $token) {
            foreach ($rute as [$method, $uri]) {
                $this->kirim($method, $uri, [], $token)->assertStatus(403);
            }
        }
    }

    public function test_daftar_dan_detail_pengguna_dengan_filter_tanpa_data_sensitif(): void
    {
        [$admin, $ta] = $this->akunPeran('admin');
        [$budi]       = $this->akunPeran('customer', ['nama' => 'Budi Santoso', 'telepon' => '628111111111']);
        [$citra]      = $this->akunPeran('customer', ['nama' => 'Citra Dewi']);
        $citra->forceFill(['status' => 'suspended'])->save();

        $toko = $this->tokoBaru();
        $this->tokenToko($toko);
        $penjual = $toko->owner->fresh();

        $url = '/api/v1/admin/users';
        $res = $this->kirim('GET', $url, [], $ta)->assertOk()->assertJson(['success' => true]);

        $this->assertSame([$penjual->uuid, $citra->uuid, $budi->uuid, $admin->uuid], $this->ids($res));
        $this->assertSame(4, $res->json('meta.total'));

        foreach (['password', 'remember_token', 'birth_date', 'id_numerik'] as $terlarang) {
            $this->assertArrayNotHasKey($terlarang, $res->json('data.0'));
        }

        $this->assertSame([$budi->uuid], $this->ids($this->kirim('GET', "{$url}?q=budi", [], $ta)));
        $this->assertSame([$budi->uuid], $this->ids($this->kirim('GET', "{$url}?q=8111", [], $ta)));
        $this->assertSame([], $this->ids($this->kirim('GET', "{$url}?q=" . urlencode('%'), [], $ta)));
        $this->assertSame([], $this->ids($this->kirim('GET', "{$url}?q=" . urlencode('_'), [], $ta)));
        $this->assertSame([$penjual->uuid], $this->ids($this->kirim('GET', "{$url}?role=seller", [], $ta)));
        $this->assertSame([$admin->uuid], $this->ids($this->kirim('GET', "{$url}?role=admin", [], $ta)));
        $this->assertSame([$citra->uuid], $this->ids($this->kirim('GET', "{$url}?status=suspended", [], $ta)));
        $this->assertSame([$budi->uuid, $admin->uuid], $this->ids($this->kirim('GET', "{$url}?per_page=2&page=2", [], $ta)));

        foreach (['?role=abc', '?status=abc', '?per_page=0', '?per_page=100', '?page=0'] as $salah) {
            $this->kirim('GET', "{$url}{$salah}", [], $ta)->assertStatus(422);
        }

        // Detail: toko milik seller dan riwayat moderasi yang masih kosong.
        $this->kirim('GET', "{$url}/{$penjual->uuid}", [], $ta)
            ->assertOk()
            ->assertJsonPath('data.roles', ['seller'])
            ->assertJsonPath('data.orders_count', 0)
            ->assertJsonPath('data.store.name', $toko->name)
            ->assertJsonPath('data.moderation', []);

        $this->kirim('GET', "{$url}/{$budi->uuid}", [], $ta)->assertOk()->assertJsonPath('data.store', null)->assertJsonPath('data.phone', '628111111111');
        $this->kirim('GET', "{$url}/" . $this->uuidAsing(), [], $ta)->assertStatus(404);
    }

    public function test_menangguhkan_dan_memulihkan_akun_mencabut_token_dan_mengikutsertakan_toko(): void
    {
        [$admin, $ta]    = $this->akunPeran('admin');
        [$korban, $tk]   = $this->akunPeran('customer');
        $toko            = $this->tokoBaru();
        $tokenSeller     = $this->tokenToko($toko);
        $penjual         = $toko->owner->fresh();

        // Alasan wajib.
        foreach ([[], ['reason' => 'abc'], ['reason' => str_repeat('a', 251)]] as $data) {
            $this->kirim('POST', "/api/v1/admin/users/{$korban->uuid}/suspend", $data, $ta)->assertStatus(422)->assertJsonValidationErrors(['reason']);
        }

        $this->kirim('GET', '/api/v1/cart', [], $tk)->assertOk();

        $this->kirim('POST', "/api/v1/admin/users/{$korban->uuid}/suspend", ['reason' => '  Penipuan berulang  '], $ta)
            ->assertOk()
            ->assertJson(['success' => true, 'message' => 'Akun ditangguhkan.'])
            ->assertJsonPath('data.status', 'suspended')
            ->assertJsonPath('data.moderation.0.action', 'admin.user.suspended')
            ->assertJsonPath('data.moderation.0.reason', 'Penipuan berulang')
            ->assertJsonPath('data.moderation.0.by', $admin->name);

        // Token lama langsung tidak berlaku.
        $this->kirim('GET', '/api/v1/cart', [], $tk)->assertStatus(401);
        $this->assertSame(0, $korban->tokens()->count());

        $log = ActivityLog::where('action', 'admin.user.suspended')->first();

        $this->assertSame([$admin->id, $korban->id, 'Penipuan berulang', 'active'], [(int) $log->user_id, (int) $log->subject_id, $log->properties['reason'], $log->properties['previous_status']]);
        $this->assertSame('127.0.0.1', $log->ip_address);

        $this->kirim('POST', "/api/v1/admin/users/{$korban->uuid}/suspend", ['reason' => 'Alasan yang kedua'], $ta)->assertStatus(422)->assertJsonValidationErrors(['user']);

        $this->kirim('POST', "/api/v1/admin/users/{$korban->uuid}/restore", [], $ta)
            ->assertOk()->assertJson(['message' => 'Akun dipulihkan.'])->assertJsonPath('data.status', 'active');
        $this->kirim('POST', "/api/v1/admin/users/{$korban->uuid}/restore", [], $ta)->assertStatus(422)->assertJsonValidationErrors(['user']);

        // Seller: tokonya ikut ditangguhkan, lalu dipulihkan bersama akunnya.
        $this->kirim('GET', '/api/v1/seller/store', [], $tokenSeller)->assertOk();

        $this->kirim('POST', "/api/v1/admin/users/{$penjual->uuid}/suspend", ['reason' => 'Pelanggaran ketentuan berjualan'], $ta)
            ->assertOk()->assertJsonPath('data.store.status', 'suspended');

        $this->assertSame('suspended', Store::find($toko->id)->status);
        $this->assertTrue(ActivityLog::where('action', 'admin.store.suspended')->where('subject_id', $toko->id)->exists());
        $this->kirim('GET', '/api/v1/seller/store', [], $tokenSeller)->assertStatus(401);

        $this->kirim('POST', "/api/v1/admin/users/{$penjual->uuid}/restore", [], $ta)->assertOk()->assertJsonPath('data.store.status', 'active');

        $this->assertSame('active', Store::find($toko->id)->status);
        $this->assertTrue(ActivityLog::where('action', 'admin.store.restored')->where('subject_id', $toko->id)->exists());
    }

    public function test_hierarki_admin_hanya_super_admin_memoderasi_admin_dan_tidak_boleh_diri_sendiri(): void
    {
        [$admin, $ta]      = $this->akunPeran('admin');
        [$admin2]          = $this->akunPeran('admin');
        [$super, $ts]      = $this->akunPeran('super_admin');

        $suspend = fn(string $token, $target) => $this->kirim('POST', "/api/v1/admin/users/{$target->uuid}/suspend", ['reason' => 'Pelanggaran kebijakan'], $token);

        // Admin biasa tidak boleh memoderasi admin lain maupun super admin, dan tidak boleh dirinya sendiri.
        $suspend($ta, $admin2)->assertStatus(422)->assertJsonPath('errors.user.0', AdminModerationService::PESAN_HANYA_SUPER);
        $suspend($ta, $super)->assertStatus(422)->assertJsonPath('errors.user.0', AdminModerationService::PESAN_HANYA_SUPER);
        $suspend($ta, $admin)->assertStatus(422)->assertJsonPath('errors.user.0', AdminModerationService::PESAN_DIRI_SENDIRI);

        $this->assertSame('active', $admin2->fresh()->status);

        // Super admin boleh memoderasi admin, tetapi tidak dirinya sendiri.
        $suspend($ts, $admin2)->assertOk()->assertJsonPath('data.status', 'suspended');
        $suspend($ts, $super)->assertStatus(422)->assertJsonPath('errors.user.0', AdminModerationService::PESAN_DIRI_SENDIRI);

        $this->kirim('POST', "/api/v1/admin/users/{$admin2->uuid}/restore", [], $ta)->assertStatus(422);
        $this->kirim('POST', "/api/v1/admin/users/{$admin2->uuid}/restore", [], $ts)->assertOk();
        $this->kirim('POST', '/api/v1/admin/users/' . $this->uuidAsing() . '/suspend', ['reason' => 'Pelanggaran kebijakan'], $ts)->assertStatus(404);
    }

    public function test_toko_yang_sudah_ditangguhkan_terpisah_tetap_tertangguh_saat_akun_dipulihkan(): void
    {
        [, $ta]      = $this->akunPeran('admin');
        $toko        = $this->tokoBaru();
        $this->tokenToko($toko);
        $penjual     = $toko->owner->fresh();

        // Admin menangguhkan toko secara terpisah, lalu akun, lalu memulihkan akun.
        $this->kirim('POST', "/api/v1/admin/stores/{$toko->uuid}/suspend", ['reason' => 'Produk melanggar ketentuan'], $ta)->assertOk();
        $this->kirim('POST', "/api/v1/admin/users/{$penjual->uuid}/suspend", ['reason' => 'Pelanggaran ketentuan berjualan'], $ta)->assertOk();
        $this->kirim('POST', "/api/v1/admin/users/{$penjual->uuid}/restore", [], $ta)->assertOk()->assertJsonPath('data.status', 'active');

        $this->assertSame('suspended', Store::find($toko->id)->status);
        $this->assertFalse(ActivityLog::where('action', 'admin.store.restored')->exists());
    }
}
