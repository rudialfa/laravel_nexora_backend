<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Tests\Concerns\SiapkanModerasi;
use Tests\TestCase;

/**
 * Menguji moderasi toko (penangguhan, penutupan, komisi) dan produk (unggulan, penangguhan) oleh admin.
 */
class AdminStoreProductTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanModerasi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aturModerasi();
    }

    private function jenisNotif($user): array
    {
        return DatabaseNotification::where('notifiable_id', $user->id)->get()->pluck('type')->sort()->values()->all();
    }

    public function test_daftar_dan_detail_toko_dengan_filter_dan_komisi_efektif(): void
    {
        [, $ta] = $this->akunPeran('admin');

        $a = $this->tokoBaru();
        $a->forceFill(['name' => 'Toko Alfa', 'slug' => 'toko-alfa'])->save();
        $b = $this->tokoBaru();
        $b->forceFill(['status' => 'suspended', 'commission_rate' => 2.5])->save();

        $this->produk(['toko' => $a]);
        $this->produk(['toko' => $a]);

        $url = '/api/v1/admin/stores';
        $res = $this->kirim('GET', $url, [], $ta)->assertOk()->assertJson(['success' => true]);

        $this->assertSame([$b->uuid, $a->uuid], $this->ids($res));
        $this->assertSame([2, 2], [$res->json('data.1.products_count'), $res->json('meta.total')]);
        $this->assertEquals(5, $res->json('data.1.effective_commission_rate'));
        $this->assertNull($res->json('data.1.commission_rate'));
        $this->assertEquals(2.5, $res->json('data.0.effective_commission_rate'));
        $this->assertSame($a->owner->email, $res->json('data.1.owner.email'));

        $this->assertSame([$a->uuid], $this->ids($this->kirim('GET', "{$url}?q=alfa", [], $ta)));
        $this->assertSame([$b->uuid], $this->ids($this->kirim('GET', "{$url}?status=suspended", [], $ta)));
        $this->assertSame([$a->uuid], $this->ids($this->kirim('GET', "{$url}?per_page=1&page=2", [], $ta)));

        foreach (['?status=abc', '?per_page=0', '?page=0'] as $salah) {
            $this->kirim('GET', "{$url}{$salah}", [], $ta)->assertStatus(422);
        }

        $this->kirim('GET', "{$url}/{$a->uuid}", [], $ta)
            ->assertOk()
            ->assertJsonPath('data.orders_count', 0)
            ->assertJsonPath('data.wallet', ['available' => 0, 'pending' => 0])
            ->assertJsonPath('data.moderation', [])
            ->assertJsonPath('data.owner.phone', $a->owner->phone);

        $this->kirim('GET', "{$url}/" . $this->uuidAsing(), [], $ta)->assertStatus(404);
    }

    public function test_menangguhkan_menutup_dan_memulihkan_toko_dengan_aturan_peralihan_notifikasi_dan_audit(): void
    {
        [, $ta] = $this->akunPeran('admin');
        $toko   = $this->tokoBaru();
        $owner  = $toko->owner;
        $u      = "/api/v1/admin/stores/{$toko->uuid}";

        foreach (['suspend', 'close'] as $aksi) {
            foreach ([[], ['reason' => 'abc']] as $data) {
                $this->kirim('POST', "{$u}/{$aksi}", $data, $ta)->assertStatus(422)->assertJsonValidationErrors(['reason']);
            }
        }

        $this->kirim('POST', "{$u}/restore", [], $ta)->assertStatus(422)->assertJsonValidationErrors(['store']);

        $this->kirim('POST', "{$u}/suspend", ['reason' => 'Produk palsu ditemukan'], $ta)
            ->assertOk()->assertJson(['message' => 'Toko ditangguhkan.'])->assertJsonPath('data.status', 'suspended')
            ->assertJsonPath('data.moderation.0.reason', 'Produk palsu ditemukan');

        $this->kirim('POST', "{$u}/suspend", ['reason' => 'Alasan yang kedua'], $ta)->assertStatus(422)->assertJsonValidationErrors(['store']);

        $this->kirim('POST', "{$u}/close", ['reason' => 'Pelanggaran berulang'], $ta)->assertOk()->assertJsonPath('data.status', 'closed');
        $this->kirim('POST', "{$u}/close", ['reason' => 'Alasan yang kedua'], $ta)->assertStatus(422);
        $this->kirim('POST', "{$u}/suspend", ['reason' => 'Hanya toko aktif'], $ta)->assertStatus(422);

        $this->kirim('POST', "{$u}/restore", [], $ta)->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertSame('active', Store::find($toko->id)->status);
        $this->kirim('POST', "{$u}/restore", [], $ta)->assertStatus(422);

        // Pemilik diberi tahu lewat kategori sistem, dengan alasannya.
        $this->assertSame(['store.closed', 'store.restored', 'store.suspended'], $this->jenisNotif($owner));

        $n = DatabaseNotification::where('notifiable_id', $owner->id)->where('type', 'store.suspended')->first();

        $this->assertSame('system', $n->data['category']);
        $this->assertStringContainsString('Produk palsu ditemukan', $n->data['body']);

        // Audit: urutan tindakan dan status sebelumnya.
        $log = ActivityLog::where('subject_type', $toko->getMorphClass())->where('subject_id', $toko->id)->orderBy('id')->get();

        $this->assertSame(['admin.store.suspended', 'admin.store.closed', 'admin.store.restored'], $log->pluck('action')->all());
        $this->assertSame(['active', 'suspended', 'closed'], $log->map(fn($l) => $l->properties['previous_status'])->all());
    }

    public function test_komisi_toko_diatur_atau_dikembalikan_ke_tarif_umum_dan_tercatat(): void
    {
        [, $ta] = $this->akunPeran('admin');
        $toko   = $this->tokoBaru();
        $url    = "/api/v1/admin/stores/{$toko->uuid}/commission";

        foreach ([[], ['commission_rate' => 31], ['commission_rate' => -1], ['commission_rate' => 'abc']] as $data) {
            $this->kirim('PATCH', $url, $data, $ta)->assertStatus(422)->assertJsonValidationErrors(['commission_rate']);
        }

        $this->kirim('PATCH', $url, ['commission_rate' => 2.5], $ta)
            ->assertOk()->assertJson(['message' => 'Komisi toko diperbarui.'])
            ->assertJsonPath('data.commission_rate', 2.5)->assertJsonPath('data.effective_commission_rate', 2.5);

        $this->kirim('PATCH', $url, ['commission_rate' => 10], $ta)->assertOk()->assertJsonPath('data.commission_rate', 10);

        $this->assertEquals(10, Store::find($toko->id)->commission_rate);

        // null mengembalikan ke tarif umum.
        $res = $this->kirim('PATCH', $url, ['commission_rate' => null], $ta)->assertOk();

        $this->assertNull($res->json('data.commission_rate'));
        $this->assertEquals(5, $res->json('data.effective_commission_rate'));
        $this->assertNull(Store::find($toko->id)->commission_rate);

        $log = ActivityLog::where('action', 'admin.store.commission_changed')->orderBy('id')->get();

        $this->assertEquals([[null, 2.5], [2.5, 10.0], [10.0, null]], $log->map(fn($l) => [$l->properties['old'], $l->properties['new']])->all());
    }

    public function test_produk_unggulan_dan_penangguhan_dengan_pemulihan_ke_status_sebelumnya(): void
    {
        config(['admin.max_featured' => 2]);

        [, $ta] = $this->akunPeran('admin');
        $toko   = $this->tokoBaru();
        $lain   = $this->tokoBaru();

        $p1 = $this->produk(['toko' => $toko, 'nama' => 'Sepatu Merah']);
        $p2 = $this->produk(['toko' => $toko, 'nama' => 'Tas Ransel']);
        $p3 = $this->produk(['toko' => $toko, 'nama' => 'Topi Pantai']);
        $dr = $this->produk(['toko' => $toko, 'nama' => 'Produk Draf', 'status' => 'draft']);
        $po = $this->produk(['toko' => $lain, 'nama' => 'Produk Toko Lain']);

        $url = '/api/v1/admin/products';

        // Daftar dan filter.
        $this->assertSame(5, $this->kirim('GET', $url, [], $ta)->assertOk()->json('meta.total'));
        $this->assertSame([$p1->uuid], $this->ids($this->kirim('GET', "{$url}?q=sepatu", [], $ta)));
        $this->assertSame([$dr->uuid], $this->ids($this->kirim('GET', "{$url}?status=draft", [], $ta)));
        $this->assertSame([$po->uuid], $this->ids($this->kirim('GET', "{$url}?store={$lain->uuid}", [], $ta)));
        $this->kirim('GET', "{$url}?status=abc", [], $ta)->assertStatus(422);
        $this->kirim('GET', "{$url}?store=abc", [], $ta)->assertStatus(422);
        $this->kirim('GET', "{$url}/{$p1->uuid}", [], $ta)->assertOk()->assertJsonPath('data.variants_count', 1)->assertJsonPath('data.store.name', $toko->name);

        // Unggulan: hanya produk tayang, tidak ganda, dan dibatasi jumlahnya.
        $this->kirim('POST', "{$url}/{$dr->uuid}/feature", [], $ta)->assertStatus(422)->assertJsonValidationErrors(['product']);
        $this->kirim('POST', "{$url}/{$p1->uuid}/feature", [], $ta)->assertOk()->assertJson(['message' => 'Produk dijadikan unggulan.'])->assertJsonPath('data.is_featured', true);
        $this->kirim('POST', "{$url}/{$p1->uuid}/feature", [], $ta)->assertStatus(422);
        $this->kirim('POST', "{$url}/{$p2->uuid}/feature", [], $ta)->assertOk();

        $this->kirim('POST', "{$url}/{$p3->uuid}/feature", [], $ta)->assertStatus(422)->assertJsonValidationErrors(['product']);

        $this->assertSame([$p2->uuid, $p1->uuid], $this->ids($this->kirim('GET', "{$url}?featured=1", [], $ta)));

        $this->kirim('POST', "{$url}/{$p1->uuid}/unfeature", [], $ta)->assertOk()->assertJsonPath('data.is_featured', false);
        $this->kirim('POST', "{$url}/{$p1->uuid}/unfeature", [], $ta)->assertStatus(422);

        // Menangguhkan produk unggulan: hilang dari katalog, terlepas dari unggulan, dan pemilik diberi tahu.
        $this->kirim('GET', "/api/v1/products/{$p2->slug}")->assertOk();

        $this->kirim('POST', "{$url}/{$p2->uuid}/suspend", [], $ta)->assertStatus(422)->assertJsonValidationErrors(['reason']);
        $this->kirim('POST', "{$url}/{$p2->uuid}/suspend", ['reason' => 'Produk dilarang diperjualbelikan'], $ta)
            ->assertOk()->assertJsonPath('data.status', 'suspended')->assertJsonPath('data.is_featured', false);

        $this->kirim('GET', "/api/v1/products/{$p2->slug}")->assertStatus(404);
        $this->kirim('POST', "{$url}/{$p2->uuid}/suspend", ['reason' => 'Alasan yang kedua'], $ta)->assertStatus(422);
        $this->assertSame(['product.suspended'], $this->jenisNotif($toko->owner));

        // Pemulihan mengembalikan status sebelum ditangguhkan (tayang tetap tayang, draf tetap draf).
        $this->kirim('POST', "{$url}/{$p2->uuid}/restore", [], $ta)->assertOk()->assertJsonPath('data.status', 'active');
        $this->kirim('GET', "/api/v1/products/{$p2->slug}")->assertOk();
        $this->kirim('POST', "{$url}/{$p2->uuid}/restore", [], $ta)->assertStatus(422);

        $this->kirim('POST', "{$url}/{$dr->uuid}/suspend", ['reason' => 'Konten tidak pantas'], $ta)->assertOk();
        $this->kirim('POST', "{$url}/{$dr->uuid}/restore", [], $ta)->assertOk()->assertJsonPath('data.status', 'draft');

        $this->assertSame(['product.restored', 'product.restored', 'product.suspended', 'product.suspended'], $this->jenisNotif($toko->owner));
    }
}
