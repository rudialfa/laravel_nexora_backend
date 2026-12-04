<?php

namespace Tests\Feature;

use App\Models\CheckoutGroup;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\Refund;
use App\Models\Store;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\SiapkanTransaksiAdmin;
use Tests\TestCase;

class AdminOrderTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanTransaksiAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aturSengketa();
    }

    public function test_daftar_pesanan_dengan_filter(): void
    {
        [, $token]   = $this->adminBaru();
        [$pembeli]   = $this->pembeli();
        $o           = $this->pesananDibayar($pembeli);
        $this->salinPesanan($o, Order::STATUS_CANCELLED);
        $toko = Store::query()->withTrashed()->findOrFail($o->store_id);

        $this->panggil('GET', '/api/v1/admin/orders', [], $token)
            ->assertOk()
            ->assertJsonPath('data.meta.total', 2);

        $dibayar = $this->panggil('GET', '/api/v1/admin/orders', ['status' => 'paid'], $token);
        $dibayar->assertOk()->assertJsonPath('data.meta.total', 1)->assertJsonPath('data.items.0.id', $o->uuid);
        $this->assertTrue($dibayar->json('data.items.0.can_cancel'));

        $this->panggil('GET', '/api/v1/admin/orders', ['q' => $o->number], $token)
            ->assertOk()->assertJsonPath('data.meta.total', 2);

        $this->panggil('GET', '/api/v1/admin/orders', ['q' => $pembeli->email], $token)
            ->assertOk()->assertJsonPath('data.meta.total', 2);

        $this->panggil('GET', '/api/v1/admin/orders', ['q' => 'tidak-ada-yang-cocok'], $token)
            ->assertOk()->assertJsonPath('data.meta.total', 0);

        $this->panggil('GET', '/api/v1/admin/orders', ['store' => $toko->uuid, 'status' => 'cancelled'], $token)
            ->assertOk()->assertJsonPath('data.meta.total', 1);

        $this->panggil('GET', '/api/v1/admin/orders', ['from' => '2000-01-01', 'to' => '2000-01-31'], $token)
            ->assertOk()->assertJsonPath('data.meta.total', 0);

        $this->panggil('GET', '/api/v1/admin/orders', ['status' => 'ngawur'], $token)
            ->assertStatus(422)->assertJsonValidationErrors('status');

        $this->panggil('GET', '/api/v1/admin/orders', ['per_page' => 1], $token)
            ->assertOk()->assertJsonPath('data.meta.last_page', 2);
    }

    public function test_detail_pesanan(): void
    {
        [, $token] = $this->adminBaru();
        [$pembeli] = $this->pembeli();
        $o         = $this->pesananDibayar($pembeli);

        $r = $this->panggil('GET', "/api/v1/admin/orders/{$o->uuid}", [], $token);

        $r->assertOk()
            ->assertJsonPath('data.id', $o->uuid)
            ->assertJsonPath('data.buyer.email', $pembeli->email)
            ->assertJsonPath('data.checkout.number', CheckoutGroup::findOrFail($o->checkout_group_id)->number);

        $this->assertTrue($r->json('data.can_cancel'));
        $this->assertNotEmpty($r->json('data.items'));
        $this->assertNotEmpty($r->json('data.timeline'));
        $this->assertIsArray($r->json('data.shipping_address'));
        $this->assertSame([], $r->json('data.refunds'));
    }

    public function test_detail_pesanan_tidak_ada_404(): void
    {
        [, $token] = $this->adminBaru();

        $this->panggil('GET', '/api/v1/admin/orders/' . Str::uuid(), [], $token)->assertNotFound();
    }

    public function test_batalkan_pesanan_dibayar(): void
    {
        [, $token] = $this->adminBaru();
        [$pembeli] = $this->pembeli();
        $o         = $this->pesananDibayar($pembeli);

        $item          = $o->items()->firstOrFail();
        $stokSebelum   = (int) ProductVariant::query()->findOrFail($item->variant_id)->stock;
        $mutasiSebelum = WalletTransaction::query()->count();
        $notifSebelum  = $pembeli->notifications()->count();
        $biaya         = (int) CheckoutGroup::query()->findOrFail($o->checkout_group_id)->service_fee;

        $this->assertGreaterThan(0, $biaya);

        $r = $this->panggil('POST', "/api/v1/admin/orders/{$o->uuid}/cancel", ['reason' => 'Toko tidak dapat dihubungi dan stok ternyata kosong'], $token);

        $r->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.can_cancel', false)
            ->assertJsonCount(1, 'data.refunds');

        $o = $o->fresh();
        $this->assertSame(Order::STATUS_CANCELLED, $o->status);

        $this->assertSame($stokSebelum + (int) $item->quantity, (int) ProductVariant::query()->findOrFail($item->variant_id)->stock);

        $refund = Refund::query()->where('order_id', $o->id)->firstOrFail();
        $this->assertSame((int) $o->grand_total + $biaya, $refund->amount);
        $this->assertSame(Refund::STATUS_PENDING, $refund->status);
        $this->assertSame(Refund::METHOD_MANUAL, $refund->method);
        $this->assertStringContainsString('Dibatalkan admin', (string) $refund->reason);

        $riwayat = $o->statusHistories()->get()->last();
        $this->assertSame('admin', $riwayat->actor_type);
        $this->assertSame('cancelled', $riwayat->to_status);
        $this->assertStringContainsString('stok ternyata kosong', (string) $riwayat->note);

        $this->assertGreaterThan($mutasiSebelum, WalletTransaction::query()->count());
        $this->assertGreaterThan($notifSebelum, $pembeli->notifications()->count());

        $notifPembeli = $pembeli->notifications()->where('type', 'order.cancelled_admin')->get();
        $this->assertCount(1, $notifPembeli);
        $this->assertSame($o->uuid, $notifPembeli->first()->data['target']['id']);
        $this->assertStringContainsString('stok ternyata kosong', $notifPembeli->first()->data['body']);
        $this->assertStringContainsString('Dana Anda akan dikembalikan', $notifPembeli->first()->data['body']);

        $pemilik = Store::query()->withTrashed()->findOrFail($o->store_id)->owner;
        $this->assertCount(1, $pemilik->notifications()->where('type', 'order.cancelled_admin')->get());
    }

    public function test_batalkan_sebagian_checkout_tanpa_biaya_layanan(): void
    {
        [, $token] = $this->adminBaru();
        [$pembeli] = $this->pembeli();
        $o         = $this->pesananDibayar($pembeli);
        $this->salinPesanan($o, Order::STATUS_PAID);

        $this->panggil('POST', "/api/v1/admin/orders/{$o->uuid}/cancel", ['reason' => 'Pelanggaran aturan toko, pesanan dihentikan'], $token)
            ->assertOk();

        $refund = Refund::query()->where('order_id', $o->id)->firstOrFail();
        $this->assertSame((int) $o->grand_total, $refund->amount);
    }

    public function test_batalkan_pesanan_diproses(): void
    {
        $this->batalkanSetelah([Order::STATUS_PROCESSING]);
    }

    public function test_batalkan_pesanan_dikemas(): void
    {
        $this->batalkanSetelah([Order::STATUS_PROCESSING, Order::STATUS_PACKED]);
    }

    public function test_pembatalan_ditolak_untuk_status_lain(): void
    {
        [, $token] = $this->adminBaru();
        [$pembeli] = $this->pembeli();

        // Belum dibayar.
        $grup  = $this->checkout($pembeli);
        $belum = Order::where('checkout_group_id', $grup->id)->firstOrFail();

        $this->panggil('POST', "/api/v1/admin/orders/{$belum->uuid}/cancel", ['reason' => 'Percobaan membatalkan pesanan belum dibayar'], $token)
            ->assertStatus(422)->assertJsonValidationErrors('order');

        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $belum->fresh()->status);
        $this->assertSame(0, Refund::query()->count());
    }

    public function test_pembatalan_ditolak_setelah_sampai_dan_dua_kali(): void
    {
        [, $token] = $this->adminBaru();
        [$pembeli] = $this->pembeli();
        $o         = $this->pesananDibayar($pembeli);

        $alasan = ['reason' => 'Percobaan pembatalan paksa oleh admin'];

        $this->panggil('POST', "/api/v1/admin/orders/{$o->uuid}/cancel", $alasan, $token)->assertOk();
        $this->panggil('POST', "/api/v1/admin/orders/{$o->uuid}/cancel", $alasan, $token)
            ->assertStatus(422)->assertJsonValidationErrors('order');

        $this->assertSame(1, Refund::query()->where('order_id', $o->id)->count());
    }

    public function test_alasan_wajib(): void
    {
        [, $token] = $this->adminBaru();
        [$pembeli] = $this->pembeli();
        $o         = $this->pesananDibayar($pembeli);
        $uri       = "/api/v1/admin/orders/{$o->uuid}/cancel";

        $this->panggil('POST', $uri, [], $token)->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->panggil('POST', $uri, ['reason' => 'pendek'], $token)->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->panggil('POST', $uri, ['reason' => str_repeat('a', 301)], $token)->assertStatus(422)->assertJsonValidationErrors('reason');

        $this->assertSame(Order::STATUS_PAID, $o->fresh()->status);
        $this->assertSame(0, Refund::query()->count());
    }

    public function test_hanya_admin(): void
    {
        [$pembeli, $tokenPembeli] = $this->pembeli();
        [, $tokenPenjual]         = $this->penggunaPeran('seller');
        $o                        = $this->pesananDibayar($pembeli);

        foreach ([null, $tokenPembeli, $tokenPenjual] as $token) {
            $kode = $token === null ? 401 : 403;

            $this->panggil('GET', '/api/v1/admin/orders', [], $token)->assertStatus($kode);
            $this->panggil('GET', "/api/v1/admin/orders/{$o->uuid}", [], $token)->assertStatus($kode);
            $this->panggil('POST', "/api/v1/admin/orders/{$o->uuid}/cancel", ['reason' => 'Percobaan tanpa hak akses admin'], $token)->assertStatus($kode);
        }

        $this->assertSame(Order::STATUS_PAID, $o->fresh()->status);
        $this->assertSame(0, Refund::query()->count());
    }

    public function test_pembatalan_ditolak_setelah_sampai(): void
    {
        [, $token] = $this->adminBaru();
        [$pembeli] = $this->pembeli();
        $o         = $this->sampaikan($this->pesananDibayar($pembeli));

        $this->panggil('POST', "/api/v1/admin/orders/{$o->uuid}/cancel", ['reason' => 'Percobaan membatalkan pesanan yang sudah sampai'], $token)
            ->assertStatus(422)->assertJsonValidationErrors('order');

        $this->assertSame(Order::STATUS_DELIVERED, $o->fresh()->status);
        $this->assertSame(0, Refund::query()->count());
    }

    /** @param array<int, string> $langkah */
    private function batalkanSetelah(array $langkah): void
    {
        [, $token] = $this->adminBaru();
        [$pembeli] = $this->pembeli();
        $o         = $this->pesananDibayar($pembeli);

        foreach ($langkah as $ke) {
            $o->transitionTo($ke, Order::ACTOR_SELLER);
        }

        $this->panggil('POST', "/api/v1/admin/orders/{$o->uuid}/cancel", ['reason' => 'Pembatalan paksa pada pesanan yang sedang disiapkan'], $token)
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(1, Refund::query()->where('order_id', $o->id)->count());
    }
}
