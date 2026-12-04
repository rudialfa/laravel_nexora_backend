<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Dispute;
use App\Models\OrderItem;
use App\Models\ProductQuestion;
use App\Models\ProductReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SiapkanLaporan;
use Tests\TestCase;

/**
 * Menguji dashboard seller: penjualan per jendela waktu, hal yang perlu ditindaklanjuti, dan toko kosong.
 */
class SellerDashboardTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanLaporan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aturLaporan();
    }

    public function test_dashboard_toko_baru_semuanya_nol(): void
    {
        $toko  = $this->tokoLaporan();
        $token = $this->tokenToko($toko);

        $res = $this->kirim('GET', '/api/v1/seller/dashboard', [], $token)
            ->assertOk()
            ->assertJson(['success' => true])
            ->assertJsonPath('data.store.name', $toko->name)
            ->assertJsonPath('data.store.timezone', 'Asia/Jakarta')
            ->assertJsonPath('data.store.is_open', true)
            ->assertJsonPath('data.wallet.available', 0)
            ->assertJsonPath('data.wallet.pending', 0)
            ->assertJsonPath('data.products', ['total' => 0, 'active' => 0, 'draft' => 0]);

        $nol = ['orders' => 0, 'gross_sales' => 0, 'net_income' => 0];

        $this->assertSame([$nol, $nol, $nol, $nol], [
            $res->json('data.sales.today'),
            $res->json('data.sales.yesterday'),
            $res->json('data.sales.last_7_days'),
            $res->json('data.sales.this_month'),
        ]);
        $this->assertSame(0, array_sum($res->json('data.attention')));
        $this->assertNotNull($res->json('data.generated_at'));
    }

    public function test_dashboard_menghitung_penjualan_per_jendela_dan_hal_yang_perlu_ditindaklanjuti(): void
    {
        $toko  = $this->tokoLaporan();
        $token = $this->tokenToko($toko);

        $utama = $this->produk(['toko' => $toko, 'nama' => 'Utama']);
        $kecil = $this->produk(['toko' => $toko, 'nama' => 'Hampir habis']);
        $this->produk(['toko' => $toko, 'nama' => 'Draf', 'status' => 'draft']);

        $this->stok($utama, 50);
        $this->stok($kecil, 3);

        // Penjualan (sekarang 20 November 2026, 10.00 WIB).
        $oa = $this->jual($toko, '2026-11-20 09:00', ['produk' => $utama, 'jumlah' => 1, 'harga' => 100000, 'status' => 'delivered']);
        $ob = $this->jual($toko, '2026-11-19 14:00', ['produk' => $utama, 'jumlah' => 2, 'harga' => 100000, 'status' => 'completed']);
        $oc = $this->jual($toko, '2026-11-15 08:00', ['produk' => $utama, 'jumlah' => 1, 'harga' => 40000, 'status' => 'shipped']);
        $this->jual($toko, '2026-11-05 10:00', ['produk' => $utama, 'jumlah' => 1, 'harga' => 100000, 'status' => 'completed']);
        $this->jual($toko, '2026-10-31 10:00', ['produk' => $utama, 'status' => 'completed']);   // bulan lalu

        // Pesanan yang perlu tindakan (30 Oktober, di luar semua jendela penjualan).
        foreach (['paid', 'paid', 'processing', 'packed', 'in_transit'] as $status) {
            $this->jual($toko, '2026-10-30 10:00', ['produk' => $utama, 'status' => $status]);
        }

        // Toko lain tidak ikut terhitung.
        $this->jual($this->tokoLaporan(), '2026-11-20 09:00');

        // Komplain: satu menunggu tanggapan, satu sudah ditanggapi.
        $d1 = new Dispute(['type' => 'complaint', 'reason_code' => 'damaged', 'description' => 'Barang rusak saat diterima']);
        $d1->forceFill(['order_id' => $ob->id, 'user_id' => $ob->user_id, 'store_id' => $toko->id, 'status' => 'open'])->save();

        $d2 = new Dispute(['type' => 'complaint', 'reason_code' => 'damaged', 'description' => 'Barang tidak sesuai deskripsi']);
        $d2->forceFill(['order_id' => $oc->id, 'user_id' => $oc->user_id, 'store_id' => $toko->id, 'status' => 'open', 'seller_decision' => 'agree'])->save();

        // Pertanyaan: satu belum dijawab, satu sudah dijawab, satu tersembunyi.
        foreach ([['status' => 'published', 'answer' => null], ['status' => 'published', 'answer' => 'Ada'], ['status' => 'hidden', 'answer' => null]] as $i => $data) {
            $q = new ProductQuestion(['question' => "Pertanyaan nomor {$i} tentang produk"]);
            $q->forceFill(['product_id' => $utama->id, 'user_id' => $oa->user_id, 'status' => $data['status'], 'answer' => $data['answer']])->save();
        }

        // Ulasan: satu belum dibalas, satu sudah dibalas, satu tersembunyi.
        foreach ([[$oa, 'published', null], [$ob, 'published', 'Terima kasih'], [$oc, 'hidden', null]] as [$o, $status, $balasan]) {
            $r = new ProductReview(['rating' => 5, 'comment' => 'Bagus', 'is_anonymous' => false]);
            $r->forceFill([
                'order_item_id' => OrderItem::where('order_id', $o->id)->value('id'),
                'user_id'       => $o->user_id,
                'product_id'    => $utama->id,
                'status'        => $status,
                'seller_reply'  => $balasan,
            ])->save();
        }

        // Chat belum dibaca dari dua pembeli: 3 dan 2.
        foreach ([[$oa->user_id, 3], [$ob->user_id, 2]] as [$pembeliId, $belum]) {
            Conversation::create(['user_id' => $pembeliId, 'store_id' => $toko->id])->forceFill(['store_unread_count' => $belum])->save();
        }

        $res = $this->kirim('GET', '/api/v1/seller/dashboard', [], $token)->assertOk()->assertJson(['success' => true]);

        // Hari ini 100.000 (bersih 95.000), kemarin 200.000 (190.000), 7 hari 340.000 (323.000), bulan ini 440.000 (418.000).
        $this->assertSame(['orders' => 1, 'gross_sales' => 100000, 'net_income' => 95000], $res->json('data.sales.today'));
        $this->assertSame(['orders' => 1, 'gross_sales' => 200000, 'net_income' => 190000], $res->json('data.sales.yesterday'));
        $this->assertSame(['orders' => 3, 'gross_sales' => 340000, 'net_income' => 323000], $res->json('data.sales.last_7_days'));
        $this->assertSame(['orders' => 4, 'gross_sales' => 440000, 'net_income' => 418000], $res->json('data.sales.this_month'));

        $this->assertSame([
            'orders_to_process'          => 2,
            'orders_to_pack'             => 1,
            'orders_to_ship'             => 1,
            'orders_in_delivery'         => 2,
            'disputes_awaiting_response' => 1,
            'questions_unanswered'       => 1,
            'reviews_unreplied'          => 1,
            'unread_chats'               => 5,
            'low_stock_variants'         => 1,
            'pending_withdrawals'        => 0,
        ], $res->json('data.attention'));

        $this->assertSame(['total' => 3, 'active' => 2, 'draft' => 1], $res->json('data.products'));

        // Seller toko lain melihat dashboard yang kosong.
        $lain = $this->tokoLaporan();

        $this->kirim('GET', '/api/v1/seller/dashboard', [], $this->tokenToko($lain))
            ->assertOk()->assertJsonPath('data.sales.this_month.orders', 0)->assertJsonPath('data.attention.orders_to_process', 0);
    }
}
