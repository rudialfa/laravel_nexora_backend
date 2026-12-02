<?php

namespace Tests\Feature;

use App\Models\CheckoutGroup;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Refund;
use App\Services\NotificationService;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Tests\Concerns\SiapkanNotifikasi;
use Tests\TestCase;

/**
 * Menguji pemicu notifikasi: siapa yang diberi tahu atas peristiwa apa.
 */
class NotificationEventTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanNotifikasi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aturNotifikasi();
    }

    private function urut(array $jenis): array
    {
        sort($jenis);

        return $jenis;
    }

    public function test_siklus_pesanan_memberi_tahu_pembeli_dan_seller_dengan_kategori_yang_tepat(): void
    {
        [$user] = $this->pembeli();

        $grup    = $this->checkout($user);
        $o       = $this->lunas($grup);
        $penjual = $o->store->owner;

        $this->assertSame(['order.new'], $this->jenis($penjual));
        $this->assertSame(['payment.received'], $this->jenis($user));

        $o->transitionTo(Order::STATUS_PROCESSING, Order::ACTOR_SELLER);
        $o->transitionTo(Order::STATUS_PACKED, Order::ACTOR_SELLER);
        $o->transitionTo(Order::STATUS_SHIPPED, Order::ACTOR_SYSTEM);
        $o->transitionTo(Order::STATUS_IN_TRANSIT, Order::ACTOR_SYSTEM);
        $o->transitionTo(Order::STATUS_DELIVERED, Order::ACTOR_SYSTEM);
        $o->transitionTo(Order::STATUS_COMPLETED, Order::ACTOR_BUYER);

        $this->assertSame(
            $this->urut(['payment.received', 'order.processing', 'order.packed', 'shipping.shipped', 'shipping.in_transit', 'shipping.delivered']),
            $this->jenis($user)
        );
        $this->assertSame($this->urut(['order.new', 'finance.released']), $this->jenis($penjual));

        // Kategori sesuai pemetaan.
        $this->assertSame(['order.packed', 'order.processing'], $this->jenis($user, 'order'));
        $this->assertSame(['shipping.delivered', 'shipping.in_transit', 'shipping.shipped'], $this->jenis($user, 'shipping'));
        $this->assertSame(['payment.received'], $this->jenis($user, 'payment'));

        // Isi tidak membocorkan data pribadi dan mengarah ke pesanan yang benar.
        $n = $this->notif($user, 'shipping.delivered');

        $this->assertSame(['shipping', 'Pesanan sudah sampai', ['type' => 'order', 'id' => $o->uuid]], [$n->data['category'], $n->data['title'], $n->data['target']]);
        $this->assertStringContainsString($o->number, $n->data['body']);
        $this->assertNull($n->read_at);

        foreach (DatabaseNotification::all() as $x) {
            $this->assertStringNotContainsString($user->email, json_encode($x->data));
            $this->assertStringNotContainsString('628123456789', json_encode($x->data));
        }
    }

    public function test_pembatalan_penjual_dan_kedaluwarsa_memberi_tahu_pembeli_tetapi_pembatalan_pembeli_tidak(): void
    {
        // Penjual membatalkan pesanan yang sudah dibayar.
        [$u1] = $this->pembeli();
        $o1   = $this->lunas($this->checkout($u1));

        $o1->transitionTo(Order::STATUS_CANCELLED, Order::ACTOR_SELLER);

        $this->assertSame(['order.cancelled', 'payment.received'], $this->jenis($u1));

        // Checkout kedaluwarsa karena batas waktu bayar habis.
        [$u2] = $this->pembeli();
        $g2   = $this->checkout($u2);

        $this->assertTrue(app(PaymentService::class)->closeGroup($g2, CheckoutGroup::STATUS_EXPIRED, 'Batas waktu pembayaran habis'));
        $this->assertSame(['payment.expired'], $this->jenis($u2));
        $this->assertSame([], $this->jenis(Order::where('checkout_group_id', $g2->id)->first()->store->owner));

        // Pembeli membatalkan sendiri: tidak ada notifikasi "kedaluwarsa" yang menyesatkan.
        [$u3] = $this->pembeli();
        $g3   = $this->checkout($u3);

        $this->assertTrue(app(PaymentService::class)->closeGroup($g3, CheckoutGroup::STATUS_CANCELLED, 'Dibatalkan pembeli'));
        $this->assertSame([], $this->jenis($u3));
    }

    public function test_pesan_chat_dikelompokkan_per_percakapan_dan_ditandai_dibaca_saat_percakapan_dibaca(): void
    {
        [$user, $token] = $this->pembeli();
        $user->forceFill(['name' => 'Budi Santoso'])->save();

        $o          = $this->lunas($this->checkout($user));
        $toko       = $o->store;
        $penjual    = $toko->owner;
        $tokenS     = $this->penjual($o);
        $c          = $this->mulaiPercakapan($user, $toko);

        $this->kirimChat($token, $c->uuid, ['body' => 'Halo, apakah ready?'])->assertStatus(201);

        $n  = $this->notif($penjual, 'chat.message');
        $id = $n->id;

        $this->assertSame(['chat', 'B*** S***', 'Halo, apakah ready?', 1], [$n->data['category'], $n->data['title'], $n->data['body'], $n->data['count']]);
        $this->assertSame(['type' => 'conversation', 'id' => $c->uuid], $n->data['target']);
        $this->assertNull($n->read_at);
        $this->assertStringNotContainsString('Budi', json_encode($n->data));

        // Pesan berikutnya memperbarui notifikasi yang sama, dan pratinjau dipotong.
        $this->kirimChat($token, $c->uuid, ['body' => str_repeat('a', 100)])->assertStatus(201);

        $this->assertSame(['chat.message'], $this->jenis($penjual, 'chat'));

        $n = DatabaseNotification::find($id);

        $this->assertSame([2, str_repeat('a', 60) . '...'], [$n->data['count'], $n->data['body']]);

        // Foto saja.
        $this->kirimChat($token, $c->uuid, ['photo' => UploadedFile::fake()->image('a.jpg', 200, 200)])->assertStatus(201);

        $n = DatabaseNotification::find($id);

        $this->assertSame([3, 'Mengirim foto'], [$n->data['count'], $n->data['body']]);

        // Seller membaca percakapan: notifikasinya ikut dibaca, dan pesan berikutnya membuat notifikasi baru.
        $this->kirim('POST', "/api/v1/conversations/{$c->uuid}/read", [], $tokenS)->assertOk();

        $this->assertNotNull(DatabaseNotification::find($id)->read_at);

        $this->kirimChat($token, $c->uuid, ['body' => 'Satu lagi'])->assertStatus(201);

        $this->assertSame(['chat.message', 'chat.message'], $this->jenis($penjual, 'chat'));

        // Balasan seller memberi tahu pembeli dengan nama toko.
        $this->kirimChat($tokenS, $c->uuid, ['body' => 'Ready, silakan dipesan'])->assertStatus(201);

        $nb = $this->notif($user, 'chat.message');

        $this->assertSame([$toko->name, 'Ready, silakan dipesan', 1], [$nb->data['title'], $nb->data['body'], $nb->data['count']]);
    }

    public function test_komplain_dan_refund_memberi_tahu_pihak_yang_tepat_di_tiap_tahap(): void
    {
        [$user, $token, $o] = $this->pesananSampai();
        [, $ta]             = $this->akunAdmin();
        $penjual            = $o->store->owner;
        $tokenS             = $this->penjual($o);

        // Hanya notifikasi komplain yang dihitung: kedua pihak sudah menerima notifikasi pesanan sebelumnya.
        $komplain = fn ($u) => array_values(array_filter($this->jenis($u), fn ($t) => str_starts_with($t, 'dispute.')));

        $id = $this->ajukan($o, $token)->assertStatus(201)->json('data.id');

        $this->assertSame(['dispute.new'], $komplain($penjual));
        $this->assertSame([], $komplain($user));

        $this->kirimForm("/api/v1/seller/disputes/{$id}/respond", ['decision' => 'agree', 'response' => 'Kami setuju dengan komplain ini'], $tokenS)->assertOk();

        $this->assertSame(['dispute.response'], $komplain($user));

        $this->kirim('POST', "/api/v1/admin/disputes/{$id}/approve", [], $ta)->assertOk();

        $this->assertSame(['dispute.approved', 'dispute.response', 'dispute.review'], $komplain($user));
        $this->assertSame(['dispute.approved', 'dispute.new'], $komplain($penjual));

        // Refund selesai: pembeli diberi tahu lewat kategori pembayaran.
        $refund = Refund::first();

        $this->kirim('POST', "/api/v1/admin/refunds/{$refund->uuid}/complete", ['reference' => 'TRF-RF-1'], $ta)->assertOk();

        $this->assertContains('refund.completed', $this->jenis($user, 'payment'));

        // Penolakan komplain lain memberi tahu pembeli dan seller.
        [$u2, $t2, $o2] = $this->pesananSampai();
        $id2            = $this->ajukan($o2, $t2)->assertStatus(201)->json('data.id');

        $this->kirim('POST', "/api/v1/admin/disputes/{$id2}/reject", ['reason' => 'Bukti tidak menunjukkan kerusakan'], $ta)->assertOk();

        $this->assertContains('dispute.rejected', $komplain($u2));
        $this->assertContains('dispute.rejected', $komplain($o2->store->owner));
    }

    public function test_penarikan_dana_memberi_tahu_seller_saat_disetujui_dibayar_dan_ditolak(): void
    {
        [, $toko, $w, $admin] = $this->penjualBerdana(300000);

        $rek = $this->rekening($toko);

        $a = $w->requestWithdrawal($toko->owner, $rek, 60000);
        $b = $w->fresh()->requestWithdrawal($toko->owner, $rek, 70000);

        $this->assertSame([], $this->jenis($toko->owner));

        $a->approve($admin);

        $this->assertSame(['withdrawal.approved'], $this->jenis($toko->owner));

        $a->markPaid($admin, 'TRF-1');
        $b->reject($admin, 'Rekening tidak sesuai');

        $this->assertSame(['withdrawal.approved', 'withdrawal.paid', 'withdrawal.rejected'], $this->jenis($toko->owner, 'payment'));
    }

    public function test_ulasan_balasan_pertanyaan_dan_jawaban_memberi_tahu_pihak_yang_tepat(): void
    {
        [$user, $token] = $this->pembeli();

        $o = $this->sampaiUntuk($user);
        $o->transitionTo(Order::STATUS_COMPLETED, Order::ACTOR_BUYER);

        $penjual = $o->store->owner;
        $tokenS  = $this->penjual($o);
        $varian  = ProductVariant::find(OrderItem::where('order_id', $o->id)->value('variant_id'))->uuid;
        $produk  = Product::find(OrderItem::where('order_id', $o->id)->value('product_id'));

        $ulasan = $this->kirimForm("/api/v1/orders/{$o->uuid}/reviews", ['variant_id' => $varian, 'rating' => 5, 'comment' => 'Bagus sekali'], $token)->assertStatus(201);
        $this->kirim('POST', "/api/v1/orders/{$o->uuid}/store-review", ['rating' => 4], $token)->assertStatus(201);

        $this->assertSame(['review.new', 'review.store'], $this->jenis($penjual, 'chat'));

        $this->kirim('POST', '/api/v1/seller/reviews/' . $ulasan->json('data.id') . '/reply', ['reply' => 'Terima kasih banyak'], $tokenS)->assertOk();

        $this->assertSame(['review.reply'], $this->jenis($user, 'chat'));

        // Pertanyaan dari pembeli lain dan jawaban seller.
        [$penanya, $tp] = $this->pembeli();

        $tanya = $this->kirim('POST', "/api/v1/products/{$produk->slug}/questions", ['question' => 'Apakah ukuran 43 masih ada?'], $tp)->assertStatus(201);

        $this->assertSame(['question.new', 'review.new', 'review.store'], $this->jenis($penjual, 'chat'));

        $this->kirim('POST', '/api/v1/seller/questions/' . $tanya->json('data.id') . '/answer', ['answer' => 'Ada, stok tersedia'], $tokenS)->assertOk();

        $this->assertSame(['question.answered'], $this->jenis($penanya, 'chat'));
        $this->assertSame($produk->uuid, $this->notif($penanya, 'question.answered')->data['target']['id']);
    }

    public function test_kegagalan_notifikasi_tidak_menggagalkan_alur_utama(): void
    {
        $this->app->bind(NotificationService::class, fn() => new class extends NotificationService {
            public function orderStatusChanged(OrderStatusHistory $h): void
            {
                throw new \RuntimeException('boom');
            }
        });

        [$user] = $this->pembeli();

        $o = $this->lunas($this->checkout($user));

        $this->assertSame('paid', $o->fresh()->status);
        $this->assertSame(1, OrderStatusHistory::where('order_id', $o->id)->count());
        $this->assertSame([], $this->jenis($user));

        // Notifikasi dengan kategori yang tidak dikenal dilewati tanpa kesalahan.
        $this->assertNull((new NotificationService)->notify($user, 'kategori-salah', 'x.y', 'J', 'I'));
        $this->assertSame(0, DatabaseNotification::count());
    }
}
