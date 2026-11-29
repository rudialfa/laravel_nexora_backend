<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\Store;
use App\Models\User;
use App\Services\ChatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SiapkanChat;
use Tests\TestCase;

/**
 * Menguji pesan: kirim, foto, polling, penanda dibaca, toko ditangguhkan, dan penghitungan ulang.
 */
class ChatMessageTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanChat;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aturChat();
    }

    /** @return array{0: User, 1: string, 2: Store, 3: string, 4: Conversation} pembeli, token, toko, token seller, percakapan */
    private function siap(): array
    {
        $toko = $this->tokoBaru();

        [$user, $token] = $this->pembeli();

        return [$user, $token, $toko, $this->tokenToko($toko), $this->percakapan($user, $toko)];
    }

    public function test_pengiriman_pesan_menolak_masukan_tidak_valid(): void
    {
        [, $token,,, $c] = $this->siap();

        $kasus = [
            [[], 'body'],
            [['body' => str_repeat('a', 2001)], 'body'],
            [['body' => 'Halo', 'photo' => UploadedFile::fake()->create('dokumen.pdf', 10, 'application/pdf')], 'photo'],
            [['body' => 'Halo', 'photo' => UploadedFile::fake()->create('gambar.svg', 10, 'image/svg+xml')], 'photo'],
            [['photo' => UploadedFile::fake()->image('besar.jpg')->size(6000)], 'photo'],
        ];

        foreach ($kasus as [$data, $kolom]) {
            $this->kirimPesan($token, $c, $data)->assertStatus(422)->assertJson(['success' => false])->assertJsonValidationErrors([$kolom]);
        }

        $this->assertSame(0, Message::count());
    }

    public function test_mengirim_pesan_teks_menaikkan_belum_dibaca_lawan_dan_membersihkan_isi(): void
    {
        [$user, $token, $toko, $tokenSeller, $c] = $this->siap();

        $res = $this->kirimPesan($token, $c, ['body' => "  Halo\x07, apakah barang ini ready?  "])
            ->assertStatus(201)
            ->assertJson(['success' => true, 'message' => 'Pesan terkirim.'])
            ->assertJsonPath('data.side', 'buyer')
            ->assertJsonPath('data.mine', true)
            ->assertJsonPath('data.type', 'text')
            ->assertJsonPath('data.body', 'Halo, apakah barang ini ready?')
            ->assertJsonPath('data.image', null)
            ->assertJsonPath('data.read_at', null)
            ->assertJsonMissingPath('data.sender_id');

        $this->assertStringNotContainsString($user->email, $res->getContent());

        $m = Message::first();

        $this->assertSame([$user->id, 'buyer', 'text'], [(int) $m->sender_id, $m->sender_side, $m->type]);
        $this->assertSame($m->uuid, $res->json('data.id'));

        $segar = $c->fresh();

        $this->assertSame([0, 1], [(int) $segar->buyer_unread_count, (int) $segar->store_unread_count]);
        $this->assertNotNull($segar->last_message_at);

        // Seller membalas: kini toko masih punya 1 yang belum dibaca dan pembeli punya 1.
        $this->kirimPesan($tokenSeller, $c, ['body' => 'Ready, silakan dipesan'])
            ->assertStatus(201)->assertJsonPath('data.side', 'store')->assertJsonPath('data.mine', true);

        $segar = $c->fresh();

        $this->assertSame([1, 1], [(int) $segar->buyer_unread_count, (int) $segar->store_unread_count]);

        // Penanda "mine" bergantung pada siapa yang melihat.
        $this->assertSame([true, false], collect($this->kirim('GET', "/api/v1/conversations/{$c->uuid}/messages", [], $token)->json('data'))->pluck('mine')->all());
        $this->assertSame([false, true], collect($this->kirim('GET', "/api/v1/conversations/{$c->uuid}/messages", [], $tokenSeller)->json('data'))->pluck('mine')->all());
    }

    public function test_foto_diproses_ulang_disimpan_privat_dan_hanya_peserta_yang_bisa_membukanya(): void
    {
        [$user, $token,, $tokenSeller, $c] = $this->siap();
        [, $tokenAsing]                      = $this->pembeli();

        $res = $this->kirimPesan($token, $c, ['body' => 'Ini fotonya', 'photo' => UploadedFile::fake()->image('besar.png', 3000, 2000)])
            ->assertStatus(201)
            ->assertJsonPath('data.type', 'image')
            ->assertJsonPath('data.body', 'Ini fotonya');

        $url = $res->json('data.image.url');

        $this->assertStringContainsString("/api/v1/conversations/{$c->uuid}/messages/", $url);
        $this->assertStringEndsWith('/image', $url);

        $a = MessageAttachment::first();

        $this->assertSame('image/jpeg', $a->mime_type);
        $this->assertSame($a->size_bytes, $res->json('data.image.size_bytes'));

        // Disimpan di disk privat, bukan di disk publik, dan sudah menjadi JPEG yang dikecilkan.
        Storage::disk('local')->assertExists($a->path);
        Storage::disk('public')->assertMissing($a->path);

        $info = getimagesizefromstring(Storage::disk('local')->get($a->path));

        $this->assertSame(IMAGETYPE_JPEG, $info[2]);
        $this->assertLessThanOrEqual(1600, max($info[0], $info[1]));
        $this->assertSame(1067, $info[1]);

        // Peserta bisa membuka foto, orang asing dan yang belum login tidak.
        $path = parse_url($url, PHP_URL_PATH);

        foreach ([$token, $tokenSeller] as $t) {
            $img = $this->kirim('GET', $path, [], $t)->assertOk();

            $this->assertStringStartsWith('image/jpeg', (string) $img->headers->get('Content-Type'));
            $this->assertSame('nosniff', $img->headers->get('X-Content-Type-Options'));
        }

        $this->kirim('GET', $path, [], $tokenAsing)->assertStatus(404);
        $this->kirim('GET', $path)->assertStatus(401);

        // Foto saja tanpa teks juga diterima.
        $this->kirimPesan($token, $c, ['photo' => UploadedFile::fake()->image('kecil.jpg', 400, 300)])
            ->assertStatus(201)->assertJsonPath('data.type', 'image')->assertJsonPath('data.body', null);

        $this->assertSame(2, MessageAttachment::count());
        $this->assertSame(2, Message::count());
    }

    public function test_polling_dan_riwayat_dengan_after_before_limit_dan_acuan_yang_sah(): void
    {
        [$user, $token, $toko, $tokenSeller, $c] = $this->siap();

        $uuid = [];

        for ($i = 1; $i <= 5; $i++) {
            $uuid[$i] = $this->pesan($c, $i % 2 === 1 ? $user : $toko->owner, "Pesan {$i}")->uuid;
        }

        $url = "/api/v1/conversations/{$c->uuid}/messages";

        // Tanpa acuan: yang terbaru, urut dari lama ke baru.
        $semua = $this->kirim('GET', $url, [], $token)->assertOk()->assertJson(['success' => true]);

        $this->assertSame(['Pesan 1', 'Pesan 2', 'Pesan 3', 'Pesan 4', 'Pesan 5'], $this->isiPesan($semua));
        $this->assertFalse($semua->json('meta.has_more'));

        // Belum dibaca menurut sisi masing-masing.
        $this->assertSame(2, $semua->json('meta.unread_count'));
        $this->assertSame(3, $this->kirim('GET', $url, [], $tokenSeller)->json('meta.unread_count'));

        // Batas jumlah: yang terbaru, dan masih ada yang lama.
        $dua = $this->kirim('GET', "{$url}?limit=2", [], $token)->assertOk();

        $this->assertSame(['Pesan 4', 'Pesan 5'], $this->isiPesan($dua));
        $this->assertTrue($dua->json('meta.has_more'));

        // Riwayat yang lebih lama.
        $b1 = $this->kirim('GET', "{$url}?before={$uuid[4]}&limit=2", [], $token)->assertOk();

        $this->assertSame(['Pesan 2', 'Pesan 3'], $this->isiPesan($b1));
        $this->assertTrue($b1->json('meta.has_more'));

        $b2 = $this->kirim('GET', "{$url}?before={$uuid[2]}&limit=2", [], $token)->assertOk();

        $this->assertSame(['Pesan 1'], $this->isiPesan($b2));
        $this->assertFalse($b2->json('meta.has_more'));

        // Polling pesan yang lebih baru.
        $a1 = $this->kirim('GET', "{$url}?after={$uuid[2]}&limit=2", [], $token)->assertOk();

        $this->assertSame(['Pesan 3', 'Pesan 4'], $this->isiPesan($a1));
        $this->assertTrue($a1->json('meta.has_more'));

        $a2 = $this->kirim('GET', "{$url}?after={$uuid[4]}", [], $token)->assertOk();

        $this->assertSame(['Pesan 5'], $this->isiPesan($a2));
        $this->assertFalse($a2->json('meta.has_more'));

        $a3 = $this->kirim('GET', "{$url}?after={$uuid[5]}", [], $token)->assertOk();

        $this->assertSame([], $this->isiPesan($a3));
        $this->assertFalse($a3->json('meta.has_more'));

        // Acuan dari percakapan lain, atau yang tidak ada, ditolak.
        [$lain] = $this->pembeli();
        $cLain  = $this->percakapan($lain, $toko);
        $asing  = $this->pesan($cLain, $lain, 'Pesan percakapan lain')->uuid;

        $this->kirim('GET', "{$url}?after={$asing}", [], $token)->assertStatus(422)->assertJsonValidationErrors(['after']);
        $this->kirim('GET', "{$url}?before={$asing}", [], $token)->assertStatus(422)->assertJsonValidationErrors(['before']);
        $this->kirim('GET', "{$url}?after=" . $this->uuidAsing(), [], $token)->assertStatus(422)->assertJsonValidationErrors(['after']);

        // Masukan tidak valid.
        $this->kirim('GET', "{$url}?after={$uuid[1]}&before={$uuid[3]}", [], $token)->assertStatus(422)->assertJsonValidationErrors(['after']);

        foreach (['?after=abc', '?before=abc', '?limit=0', '?limit=51', '?limit=abc'] as $salah) {
            $this->kirim('GET', $url . $salah, [], $token)->assertStatus(422);
        }
    }

    public function test_menandai_dibaca_hanya_pesan_lawan_dan_angka_belum_dibaca_turun_ke_nol(): void
    {
        [$user, $token, $toko, $tokenSeller, $c] = $this->siap();

        $b1 = $this->pesan($c, $user, 'B1');
        $s1 = $this->pesan($c, $toko->owner, 'S1');
        $b2 = $this->pesan($c, $user, 'B2');
        $s2 = $this->pesan($c, $toko->owner, 'S2');

        $segar = $c->fresh();

        $this->assertSame([2, 2], [(int) $segar->buyer_unread_count, (int) $segar->store_unread_count]);

        $url = "/api/v1/conversations/{$c->uuid}/read";

        // Pembeli membaca: hanya pesan dari toko yang ditandai.
        $this->kirim('POST', $url, [], $token)
            ->assertOk()
            ->assertJson(['success' => true, 'message' => 'Pesan ditandai sudah dibaca.'])
            ->assertJsonPath('data.marked', 2)
            ->assertJsonPath('data.unread_count', 0);

        $this->assertNotNull(Message::find($s1->id)->read_at);
        $this->assertNotNull(Message::find($s2->id)->read_at);
        $this->assertNull(Message::find($b1->id)->read_at);
        $this->assertNull(Message::find($b2->id)->read_at);

        $segar = $c->fresh();

        $this->assertSame([0, 2], [(int) $segar->buyer_unread_count, (int) $segar->store_unread_count]);

        // Diulang: tidak ada yang baru.
        $this->kirim('POST', $url, [], $token)->assertOk()->assertJsonPath('data.marked', 0);

        // Seller membaca: pesan pembeli ditandai, dan pembeli bisa melihat status baca pesannya.
        $this->kirim('POST', $url, [], $tokenSeller)->assertOk()->assertJsonPath('data.marked', 2);

        $segar = $c->fresh();

        $this->assertSame([0, 0], [(int) $segar->buyer_unread_count, (int) $segar->store_unread_count]);
        $this->assertNotNull(Message::find($b1->id)->read_at);

        $daftar = $this->kirim('GET', "/api/v1/conversations/{$c->uuid}/messages", [], $token)->assertOk()->json('data');

        $this->assertSame([true, true, true, true], collect($daftar)->map(fn($p) => $p['read_at'] !== null)->all());

        // Pesan baru kembali menambah belum dibaca.
        $this->pesan($c, $toko->owner, 'S3');

        $this->assertSame(1, (int) $c->fresh()->buyer_unread_count);
    }

    public function test_toko_yang_ditangguhkan_tetap_bisa_dibaca_tetapi_tidak_bisa_dikirimi_pesan(): void
    {
        [$user, $token, $toko, $tokenSeller, $c] = $this->siap();

        $this->pesan($c, $user, 'Halo sebelum ditangguhkan');
        $toko->forceFill(['status' => 'suspended'])->save();

        $this->kirim('GET', "/api/v1/conversations/{$c->uuid}", [], $token)->assertOk()->assertJsonPath('data.can_send', false);
        $this->kirim('GET', "/api/v1/conversations/{$c->uuid}/messages", [], $token)->assertOk();
        $this->kirim('POST', "/api/v1/conversations/{$c->uuid}/read", [], $tokenSeller)->assertOk();

        foreach ([$token, $tokenSeller] as $t) {
            $this->kirimPesan($t, $c, ['body' => 'Pesan baru'])
                ->assertStatus(422)->assertJsonPath('errors.conversation.0', ChatService::PESAN_TOKO_NONAKTIF);
        }

        $this->assertSame(1, Message::count());
    }

    public function test_pengiriman_pesan_dibatasi_tiga_puluh_per_menit(): void
    {
        [, $token,,, $c] = $this->siap();

        for ($n = 1; $n <= 30; $n++) {
            $this->kirim('POST', "/api/v1/conversations/{$c->uuid}/messages", [], $token)->assertStatus(422);
        }

        $this->kirim('POST', "/api/v1/conversations/{$c->uuid}/messages", [], $token)->assertStatus(429);
    }

    public function test_jumlah_belum_dibaca_selalu_dikoreksi_dari_data_pesan(): void
    {
        [$user, $token, $toko, $tokenSeller, $c] = $this->siap();

        // Angka tersimpan sempat melenceng jauh.
        DB::table('conversations')->where('id', $c->id)->update(['store_unread_count' => 99, 'buyer_unread_count' => 77]);

        $this->kirimPesan($token, $c, ['body' => 'Satu pesan saja'])->assertStatus(201);

        $segar = $c->fresh();

        // Hanya satu pesan pembeli yang belum dibaca toko, dan tidak ada pesan toko yang belum dibaca pembeli.
        $this->assertSame([0, 1], [(int) $segar->buyer_unread_count, (int) $segar->store_unread_count]);

        // Menandai dibaca juga mengoreksi angka sisi lawan.
        DB::table('conversations')->where('id', $c->id)->update(['store_unread_count' => 50, 'buyer_unread_count' => 40]);

        $this->kirim('POST', "/api/v1/conversations/{$c->uuid}/read", [], $tokenSeller)->assertOk()->assertJsonPath('data.marked', 1);

        $segar = $c->fresh();

        $this->assertSame([0, 0], [(int) $segar->buyer_unread_count, (int) $segar->store_unread_count]);
    }
}
