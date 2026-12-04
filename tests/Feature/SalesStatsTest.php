<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SiapkanSengketa;
use Tests\TestCase;

/**
 * Menguji jumlah terjual (products.sold_count): pemicu dari status pesanan dan perintah hitung ulang.
 */
class SalesStatsTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanSengketa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aturSengketa();
    }

    private function produkDari(Order $o): Product
    {
        return Product::find(OrderItem::where('order_id', $o->id)->value('product_id'));
    }

    public function test_jumlah_terjual_bertambah_hanya_saat_pesanan_selesai(): void
    {
        [$user] = $this->pembeli();

        $o      = $this->sampaiUntuk($user);   // dibayar sampai "sampai", jumlah 2 pasang
        $produk = $this->produkDari($o);

        $this->assertSame(0, (int) $produk->fresh()->sold_count);

        $o->transitionTo(Order::STATUS_COMPLETED, Order::ACTOR_BUYER);

        $this->assertSame(2, (int) $produk->fresh()->sold_count);

        // Pesanan lain untuk produk yang sama menambah lagi, dan pesanan yang dibatalkan tidak mengubah apa pun.
        $o2 = $this->lunas($this->checkout($user));
        $o2->transitionTo(Order::STATUS_CANCELLED, Order::ACTOR_SELLER);

        $this->assertSame(2, (int) $produk->fresh()->sold_count);
    }

    public function test_pengembalian_dana_mengurangi_hanya_jika_pesanan_sudah_selesai(): void
    {
        [$user] = $this->pembeli();

        // Dari "selesai" ke "dikembalikan": jumlah terjual berkurang dan tidak pernah di bawah nol.
        $a = $this->sampaiUntuk($user);
        $a->transitionTo(Order::STATUS_COMPLETED, Order::ACTOR_BUYER);

        $produkA = $this->produkDari($a);
        $this->assertSame(2, (int) $produkA->fresh()->sold_count);

        $a->fresh()->transitionTo(Order::STATUS_REFUNDED, Order::ACTOR_ADMIN);

        $this->assertSame(0, (int) $produkA->fresh()->sold_count);

        // Dari "sampai" ke "dikembalikan": belum pernah dihitung, jadi tidak berkurang.
        $b       = $this->sampaiUntuk($user);
        $produkB = $this->produkDari($b);

        $produkB->forceFill(['sold_count' => 7])->save();
        $b->fresh()->transitionTo(Order::STATUS_REFUNDED, Order::ACTOR_ADMIN);

        $this->assertSame(7, (int) $produkB->fresh()->sold_count);

        // Pengurangan tidak membuat nilai negatif walau angka tersimpan lebih kecil.
        $c       = $this->sampaiUntuk($user);
        $produkC = $this->produkDari($c);

        $c->transitionTo(Order::STATUS_COMPLETED, Order::ACTOR_BUYER);
        $produkC->forceFill(['sold_count' => 1])->save();
        $c->fresh()->transitionTo(Order::STATUS_REFUNDED, Order::ACTOR_ADMIN);

        $this->assertSame(0, (int) $produkC->fresh()->sold_count);
    }

    public function test_perintah_hitung_ulang_memperbaiki_angka_dan_dijaga_di_production(): void
    {
        [$user] = $this->pembeli();

        $a = $this->sampaiUntuk($user);
        $a->transitionTo(Order::STATUS_COMPLETED, Order::ACTOR_BUYER);   // jumlah 2 dan selesai
        $b = $this->sampaiUntuk($user);                                  // baru sampai, belum selesai
        $c = $this->sampaiUntuk($user);                                  // baru sampai, belum selesai

        $pa = $this->produkDari($a);
        $pb = $this->produkDari($b);
        $pc = $this->produkDari($c);

        // Angka tersimpan melenceng.
        $pa->forceFill(['sold_count' => 99])->save();
        $pb->forceFill(['sold_count' => 5])->save();
        $pc->forceFill(['sold_count' => 8])->save();

        // Di production tanpa --force: ditolak dan tidak ada yang berubah.
        $this->app['env'] = 'production';

        try {
            $this->artisan('nexora:recount-sales')->assertExitCode(1);

            $this->assertSame([99, 5, 8], [(int) $pa->fresh()->sold_count, (int) $pb->fresh()->sold_count, (int) $pc->fresh()->sold_count]);

            // Dengan --force: dijalankan.
            $this->artisan('nexora:recount-sales', ['--force' => true])->assertExitCode(0)->expectsOutputToContain('3 produk diperbarui');
        } finally {
            $this->app['env'] = 'testing';
        }

        // Hanya pesanan yang sudah selesai yang dihitung.
        $this->assertSame([2, 0, 0], [(int) $pa->fresh()->sold_count, (int) $pb->fresh()->sold_count, (int) $pc->fresh()->sold_count]);

        // Dijalankan lagi: tidak ada yang berubah.
        $this->artisan('nexora:recount-sales')->assertExitCode(0)->expectsOutputToContain('0 produk diperbarui');
    }
}
