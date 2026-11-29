<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Services\ChatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SiapkanChat;
use Tests\TestCase;

/**
 * Menguji percakapan: memulai, daftar pembeli dan seller, akses, dan jumlah belum dibaca.
 */
class ChatApiTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanChat;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aturChat();
    }

    private function ids($res): array
    {
        return collect($res->json('data'))->pluck('id')->all();
    }

    public function test_endpoint_chat_butuh_login_akun_aktif_dan_daftar_seller_khusus_seller(): void
    {
        $u    = $this->uuidAsing();
        $rute = [
            ['POST', '/api/v1/stores/abc/conversation'],
            ['GET', '/api/v1/conversations'],
            ['GET', "/api/v1/conversations/{$u}"],
            ['GET', "/api/v1/conversations/{$u}/messages"],
            ['POST', "/api/v1/conversations/{$u}/messages"],
            ['POST', "/api/v1/conversations/{$u}/read"],
            ['GET', "/api/v1/conversations/{$u}/messages/{$u}/image"],
            ['GET', '/api/v1/chat/unread-count'],
            ['GET', '/api/v1/seller/conversations'],
        ];

        foreach ($rute as [$method, $uri]) {
            $this->kirim($method, $uri)->assertStatus(401);
        }

        [, $nonaktif] = $this->pembeli('suspended');
        [, $biasa]    = $this->pembeli();

        foreach ($rute as [$method, $uri]) {
            $this->kirim($method, $uri, [], $nonaktif)->assertStatus(403);
        }

        $this->kirim('GET', '/api/v1/seller/conversations', [], $biasa)->assertStatus(403);
    }

    public function test_memulai_percakapan_aman_diulang_dan_menolak_toko_sendiri_nonaktif_atau_tidak_ada(): void
    {
        $toko = $this->tokoBaru();

        [$user, $token]  = $this->pembeli();
        [, $tokenLain]   = $this->pembeli();

        $res = $this->mulaiChat($token, $toko)
            ->assertStatus(201)
            ->assertJson(['success' => true, 'message' => 'Percakapan dibuat.'])
            ->assertJsonPath('data.side', 'buyer')
            ->assertJsonPath('data.counterpart.type', 'store')
            ->assertJsonPath('data.counterpart.id', $toko->uuid)
            ->assertJsonPath('data.counterpart.name', $toko->name)
            ->assertJsonPath('data.counterpart.slug', $toko->slug)
            ->assertJsonPath('data.unread_count', 0)
            ->assertJsonPath('data.last_message', null)
            ->assertJsonPath('data.can_send', true);

        $this->assertStringNotContainsString($user->email, $res->getContent());
        $this->assertStringNotContainsString('628123456789', $res->getContent());

        $id = $res->json('data.id');

        $this->assertSame(1, Conversation::count());

        // Diulang: percakapan yang sama dibuka, bukan dibuat lagi.
        $this->mulaiChat($token, $toko)
            ->assertOk()->assertJson(['message' => 'Percakapan dibuka.'])->assertJsonPath('data.id', $id);

        $this->assertSame(1, Conversation::count());

        // Pembeli lain mendapat percakapan sendiri.
        $this->mulaiChat($tokenLain, $toko)->assertStatus(201)->assertJsonPath('data.id', fn($v) => $v !== $id);

        $this->assertSame(2, Conversation::count());

        // Toko sendiri.
        $tokenOwner = $toko->owner->createToken('test', ['*'], now()->addDay())->plainTextToken;

        $this->mulaiChat($tokenOwner, $toko)
            ->assertStatus(422)->assertJsonPath('errors.store.0', ChatService::PESAN_TOKO_SENDIRI);

        // Toko tidak aktif dan tidak ada.
        $blokir = $this->tokoBaru();
        $blokir->forceFill(['status' => 'suspended'])->save();

        $this->mulaiChat($token, $blokir)->assertStatus(404);
        $this->kirim('POST', '/api/v1/stores/tidak-ada/conversation', [], $token)->assertStatus(404);

        $this->assertSame(2, Conversation::count());
    }

    public function test_pembeli_melihat_daftar_percakapan_yang_berisi_pesan_dengan_belum_dibaca_filter_dan_paginasi(): void
    {
        [$user, $token] = $this->pembeli();
        [, $tokenLain]  = $this->pembeli();

        $a = $this->tokoBaru();
        $b = $this->tokoBaru();
        $c = $this->tokoBaru();

        $ca = $this->percakapan($user, $a);
        $cb = $this->percakapan($user, $b);
        $this->percakapan($user, $c);   // kosong: tidak tampil

        $this->pesan($ca, $user, 'Halo toko A');
        $this->pesan($ca, $a->owner, 'Halo, ada yang bisa dibantu?');
        $this->pesan($cb, $b->owner, str_repeat('x', 150));

        $res = $this->kirim('GET', '/api/v1/conversations', [], $token)->assertOk()->assertJson(['success' => true]);

        $this->assertSame([$cb->uuid, $ca->uuid], $this->ids($res));
        $this->assertSame(2, $res->json('meta.total'));

        // Percakapan toko B: pesan terakhir dari toko, panjang dipotong untuk pratinjau.
        $this->assertSame(103, mb_strlen($res->json('data.0.last_message.preview')));
        $this->assertSame([false, 'text', false, 1], [
            $res->json('data.0.last_message.mine'),
            $res->json('data.0.last_message.type'),
            $res->json('data.0.last_message.has_image'),
            $res->json('data.0.unread_count'),
        ]);
        $this->assertSame([$b->name, 'store'], [$res->json('data.0.counterpart.name'), $res->json('data.0.counterpart.type')]);
        $this->assertSame('Halo, ada yang bisa dibantu?', $res->json('data.1.last_message.preview'));

        $this->assertStringNotContainsString($user->email, $res->getContent());
        $this->assertStringNotContainsString('user_id', $res->getContent());

        // Urutan mengikuti waktu pesan terakhir.
        Conversation::query()->whereKey($ca->id)->update(['last_message_at' => now()->addMinutes(5)]);

        $this->assertSame([$ca->uuid, $cb->uuid], $this->ids($this->kirim('GET', '/api/v1/conversations', [], $token)->assertOk()));

        // Paginasi.
        $hal = $this->kirim('GET', '/api/v1/conversations?per_page=1&page=2', [], $token)->assertOk();

        $this->assertSame([$cb->uuid], $this->ids($hal));
        $this->assertSame([2, 2, 1], [$hal->json('meta.total'), $hal->json('meta.last_page'), $hal->json('meta.per_page')]);

        // Filter belum dibaca: setelah percakapan B dibaca, hanya A yang tersisa.
        $cb->fresh()->markReadBy($user);

        $this->assertSame([$ca->uuid], $this->ids($this->kirim('GET', '/api/v1/conversations?unread=1', [], $token)->assertOk()));

        // Pembeli lain hanya melihat miliknya, dan masukan tidak valid ditolak.
        $this->assertSame([], $this->ids($this->kirim('GET', '/api/v1/conversations', [], $tokenLain)->assertOk()));

        foreach (['?unread=abc', '?per_page=0', '?per_page=100', '?page=0'] as $salah) {
            $this->kirim('GET', "/api/v1/conversations{$salah}", [], $token)->assertStatus(422);
        }
    }

    public function test_seller_melihat_percakapan_tokonya_dengan_nama_pembeli_tersamar(): void
    {
        $toko        = $this->tokoBaru();
        $tokenSeller = $this->tokenToko($toko);
        $lain        = $this->tokoBaru();
        $tokenLain   = $this->tokenToko($lain);

        [$u1, $t1] = $this->pembeli();
        [$u2]      = $this->pembeli();
        [$u3]      = $this->pembeli();

        $u1->forceFill(['name' => 'Budi Santoso'])->save();
        $u2->forceFill(['name' => 'Citra Dewi'])->save();

        $c1 = $this->percakapan($u1, $toko);
        $c2 = $this->percakapan($u2, $toko);
        $c3 = $this->percakapan($u1, $lain);
        $this->percakapan($u3, $toko);   // kosong: tidak tampil

        $this->pesan($c1, $u1, 'Apakah ready?');
        $this->pesan($c1, $u1, 'Tolong dijawab ya');
        $this->pesan($c2, $u2, 'Halo');
        $this->pesan($c3, $u1, 'Halo toko lain');

        Conversation::query()->whereKey($c1->id)->update(['last_message_at' => now()->addMinutes(5)]);

        $res = $this->kirim('GET', '/api/v1/seller/conversations', [], $tokenSeller)->assertOk()->assertJson(['success' => true]);

        $this->assertSame([$c1->uuid, $c2->uuid], $this->ids($res));
        $this->assertSame(['B*** S***', 'C*** D***'], [$res->json('data.0.counterpart.name'), $res->json('data.1.counterpart.name')]);
        $this->assertSame(['store', 'buyer', 2, 1], [
            $res->json('data.0.side'),
            $res->json('data.0.counterpart.type'),
            $res->json('data.0.unread_count'),
            $res->json('data.1.unread_count'),
        ]);
        $this->assertSame([true, 'Tolong dijawab ya'], [$res->json('data.0.last_message.mine') === false, $res->json('data.0.last_message.preview')]);

        foreach (['Budi', 'Citra', '@nexora.test', 'user_id'] as $terlarang) {
            $this->assertStringNotContainsString($terlarang, $res->getContent());
        }

        // Filter belum dibaca: setelah seller membaca percakapan pertama, hanya yang kedua tersisa.
        $c1->fresh()->markReadBy($toko->owner);

        $this->assertSame([$c2->uuid], $this->ids($this->kirim('GET', '/api/v1/seller/conversations?unread=1', [], $tokenSeller)->assertOk()));

        // Seller toko lain hanya melihat percakapan tokonya sendiri.
        $this->assertSame([$c3->uuid], $this->ids($this->kirim('GET', '/api/v1/seller/conversations', [], $tokenLain)->assertOk()));
        $this->kirim('GET', '/api/v1/seller/conversations?per_page=0', [], $tokenSeller)->assertStatus(422);

        // Pembeli biasa bukan seller.
        $this->kirim('GET', '/api/v1/seller/conversations', [], $t1)->assertStatus(403);
    }

    public function test_hanya_peserta_yang_bisa_membuka_percakapan_dan_orang_asing_mendapat_404(): void
    {
        $toko        = $this->tokoBaru();
        $lain        = $this->tokoBaru();
        $tokenSeller = $this->tokenToko($toko);
        $tokenLainS  = $this->tokenToko($lain);

        [$user, $token] = $this->pembeli();
        [, $tokenAsing] = $this->pembeli();
        $user->forceFill(['name' => 'Budi Santoso'])->save();

        $c = $this->percakapan($user, $toko);
        $m = $this->pesan($c, $user, 'Halo');

        $rute = [
            ['GET', "/api/v1/conversations/{$c->uuid}"],
            ['GET', "/api/v1/conversations/{$c->uuid}/messages"],
            ['POST', "/api/v1/conversations/{$c->uuid}/read"],
            ['GET', "/api/v1/conversations/{$c->uuid}/messages/{$m->uuid}/image"],
        ];

        foreach ([$tokenAsing, $tokenLainS] as $t) {
            foreach ($rute as [$method, $uri]) {
                $this->kirim($method, $uri, [], $t)->assertStatus(404);
            }

            $this->kirimPesan($t, $c, ['body' => 'Numpang masuk'])->assertStatus(404);
        }

        $this->assertSame(1, Message::count());
        $this->assertSame(1, (int) $c->fresh()->store_unread_count);

        // Pembeli: melihat toko sebagai lawan bicara.
        $this->kirim('GET', "/api/v1/conversations/{$c->uuid}", [], $token)
            ->assertOk()
            ->assertJsonPath('data.side', 'buyer')
            ->assertJsonPath('data.counterpart.name', $toko->name)
            ->assertJsonPath('data.last_message.preview', 'Halo')
            ->assertJsonPath('data.last_message.mine', true)
            ->assertJsonPath('data.unread_count', 0);

        // Seller: melihat pembeli tersamar.
        $this->kirim('GET', "/api/v1/conversations/{$c->uuid}", [], $tokenSeller)
            ->assertOk()
            ->assertJsonPath('data.side', 'store')
            ->assertJsonPath('data.counterpart.type', 'buyer')
            ->assertJsonPath('data.counterpart.name', 'B*** S***')
            ->assertJsonPath('data.unread_count', 1)
            ->assertJsonPath('data.last_message.mine', false);

        // Pesan teks tidak punya foto, dan percakapan yang tidak ada atau bukan UUID dijawab 404.
        $this->kirim('GET', "/api/v1/conversations/{$c->uuid}/messages/{$m->uuid}/image", [], $token)->assertStatus(404);
        $this->kirim('GET', '/api/v1/conversations/' . $this->uuidAsing(), [], $token)->assertStatus(404);
        $this->kirim('GET', '/api/v1/conversations/abc', [], $token)->assertStatus(404);
    }

    public function test_jumlah_belum_dibaca_dihitung_sebagai_pembeli_dan_sebagai_seller(): void
    {
        $tokoV = $this->tokoBaru();
        $tokoW = $this->tokoBaru();

        [$pembeli, $tokenPembeli] = $this->pembeli();

        $pemilik      = $tokoV->owner;
        $tokenPemilik = $pemilik->createToken('test', ['*'], now()->addDay())->plainTextToken;

        // Pemilik toko V juga membeli di toko W: dua pesan dari toko W belum ia baca.
        $c1 = $this->percakapan($pemilik, $tokoW);
        $this->pesan($c1, $tokoW->owner, 'Satu');
        $this->pesan($c1, $tokoW->owner, 'Dua');

        // Pembeli menulis tiga pesan ke toko V: belum dibaca oleh toko V.
        $c2 = $this->percakapan($pembeli, $tokoV);

        foreach (['A', 'B', 'C'] as $isi) {
            $this->pesan($c2, $pembeli, $isi);
        }

        $this->kirim('GET', '/api/v1/chat/unread-count', [], $tokenPemilik)
            ->assertOk()
            ->assertJson(['success' => true])
            ->assertJsonPath('data.as_buyer', 2)
            ->assertJsonPath('data.as_seller', 3)
            ->assertJsonPath('data.total', 5);

        $this->kirim('GET', '/api/v1/chat/unread-count', [], $tokenPembeli)
            ->assertOk()->assertJsonPath('data.as_buyer', 0)->assertJsonPath('data.as_seller', 0)->assertJsonPath('data.total', 0);

        // Setelah dibaca, angkanya turun.
        $c1->fresh()->markReadBy($pemilik);
        $c2->fresh()->markReadBy($pemilik);

        $this->kirim('GET', '/api/v1/chat/unread-count', [], $tokenPemilik)->assertOk()->assertJsonPath('data.total', 0);
    }
}
