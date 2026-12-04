<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SiapkanModerasi;
use Tests\TestCase;

/**
 * Menguji log audit: isi, filter, validasi, dan penyembunyian rincian untuk catatan non-moderasi.
 */
class AdminAuditLogTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanModerasi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aturModerasi();
    }

    public function test_log_audit_memuat_pelaku_dan_subjek_dengan_filter_dan_menyembunyikan_catatan_non_moderasi(): void
    {
        [$admin, $ta] = $this->akunPeran('admin');
        [$korban]     = $this->akunPeran('customer', ['nama' => 'Dewi Lestari']);
        $toko         = $this->tokoBaru();
        $produk       = $this->produk(['toko' => $toko]);

        $this->kirim('POST', "/api/v1/admin/users/{$korban->uuid}/suspend", ['reason' => 'Penipuan berulang'], $ta)->assertOk();
        $this->kirim('POST', "/api/v1/admin/products/{$produk->uuid}/feature", [], $ta)->assertOk();

        // Catatan non-moderasi (misalnya login) bisa memuat data pribadi: rinciannya tidak boleh ikut tampil.
        ActivityLog::create(['user_id' => $korban->id, 'action' => 'auth.login', 'properties' => ['email' => 'rahasia@contoh.test']]);

        $url = '/api/v1/admin/audit-logs';
        $res = $this->kirim('GET', $url, [], $ta)->assertOk()->assertJson(['success' => true]);

        // Terbaru lebih dulu.
        $this->assertSame(['auth.login', 'admin.product.featured', 'admin.user.suspended'], collect($res->json('data'))->pluck('action')->all());
        $this->assertSame(3, $res->json('meta.total'));

        $this->assertNull($res->json('data.0.properties'));
        $this->assertNull($res->json('data.0.subject'));
        $this->assertStringNotContainsString('rahasia@contoh.test', $res->getContent());

        $this->assertSame('Penipuan berulang', $res->json('data.2.properties.reason'));
        $this->assertSame([$admin->uuid, $admin->name], [$res->json('data.2.actor.id'), $res->json('data.2.actor.name')]);
        $this->assertSame(['user', $korban->uuid, 'Dewi Lestari'], [$res->json('data.2.subject.type'), $res->json('data.2.subject.id'), $res->json('data.2.subject.name')]);
        $this->assertSame(['product', $produk->uuid, $produk->name], [$res->json('data.1.subject.type'), $res->json('data.1.subject.id'), $res->json('data.1.subject.name')]);
        $this->assertNotNull($res->json('data.2.created_at'));

        $aksi = fn(string $q) => collect($this->kirim('GET', $url . $q, [], $ta)->assertOk()->json('data'))->pluck('action')->all();

        // Filter aksi berupa awalan, dan garis bawah serta persen diperlakukan apa adanya.
        $this->assertSame(['admin.product.featured', 'admin.user.suspended'], $aksi('?action=admin'));
        $this->assertSame(['admin.user.suspended'], $aksi('?action=admin.user'));
        $this->assertSame([], $aksi('?action=admin_'));

        // Filter pelaku.
        $this->assertSame(['admin.product.featured', 'admin.user.suspended'], $aksi("?user={$admin->uuid}"));
        $this->assertSame(['auth.login'], $aksi("?user={$korban->uuid}"));

        // Filter tanggal dan paginasi.
        $hariIni = now()->format('Y-m-d');

        $this->assertCount(3, $aksi("?from={$hariIni}&to={$hariIni}"));
        $this->assertSame([], $aksi('?from=2000-01-01&to=2000-01-02'));
        $this->assertSame(['admin.user.suspended'], $aksi('?per_page=1&page=3'));
    }

    public function test_log_audit_menolak_masukan_tidak_valid(): void
    {
        [, $ta] = $this->akunPeran('admin');

        $kasus = [
            ['?action=' . urlencode('a b'), 'action'],
            ['?action=' . urlencode('%'), 'action'],
            ['?user=abc', 'user'],
            ['?from=abc', 'from'],
            ['?to=abc', 'to'],
            ['?from=2026-11-20&to=2026-11-10', 'to'],
            ['?per_page=0', 'per_page'],
            ['?per_page=100', 'per_page'],
            ['?page=0', 'page'],
        ];

        foreach ($kasus as [$query, $kolom]) {
            $this->kirim('GET', "/api/v1/admin/audit-logs{$query}", [], $ta)->assertStatus(422)->assertJsonValidationErrors([$kolom]);
        }
    }
}
