<?php

namespace Tests\Feature;

use App\Events\ChatMessagesRead;
use App\Events\ChatMessageSent;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Store;
use App\Models\User;
use App\Support\ChatChannels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\SiapkanChat;
use Tests\TestCase;

/**
 * Menguji siaran real-time chat: aturan kanal, event yang disiarkan, ketahanan terhadap kegagalan, dan informasi koneksi.
 * Server Reverb sungguhan tidak dipakai: event dicatat atau penyiar "null" yang aktif.
 */
class ChatRealtimeTest extends TestCase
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

        return [$user->fresh(), $token, $toko, $this->tokenToko($toko), $this->percakapan($user, $toko)];
    }

    public function test_kanal_percakapan_hanya_untuk_peserta(): void
    {
        [$user,, $toko,, $c] = $this->siap();

        [$lain]  = $this->pembeli();
        $tokoLain = $this->tokoBaru();

        $this->assertTrue(ChatChannels::conversation($user, $c->uuid));
        $this->assertTrue(ChatChannels::conversation($toko->owner, $c->uuid));
        $this->assertTrue(ChatChannels::conversation($user, strtoupper($c->uuid)));   // huruf besar tetap dikenali

        $this->assertFalse(ChatChannels::conversation($lain, $c->uuid));
        $this->assertFalse(ChatChannels::conversation($tokoLain->owner, $c->uuid));
        $this->assertFalse(ChatChannels::conversation($user, $this->uuidAsing()));
        $this->assertFalse(ChatChannels::conversation($user, 'abc'));
    }

    public function test_kanal_kotak_masuk_pembeli_dan_toko_hanya_untuk_pemiliknya(): void
    {
        [$user,, $toko]  = $this->siap();
        [$lain]           = $this->pembeli();
        $tokoLain         = $this->tokoBaru();

        $this->assertTrue(ChatChannels::user($user, $user->uuid));
        $this->assertTrue(ChatChannels::user($user, strtoupper($user->uuid)));
        $this->assertFalse(ChatChannels::user($lain, $user->uuid));
        $this->assertFalse(ChatChannels::user($user, $this->uuidAsing()));
        $this->assertFalse(ChatChannels::user($user, ''));

        $this->assertTrue(ChatChannels::store($toko->owner, $toko->uuid));
        $this->assertFalse(ChatChannels::store($user, $toko->uuid));
        $this->assertFalse(ChatChannels::store($tokoLain->owner, $toko->uuid));
        $this->assertFalse(ChatChannels::store($toko->owner, $this->uuidAsing()));
    }

    public function test_pesan_baru_disiarkan_ke_percakapan_dan_kotak_masuk_pihak_lawan(): void
    {
        Event::fake([ChatMessageSent::class, ChatMessagesRead::class]);

        [$user, $token, $toko, $tokenSeller, $c] = $this->siap();
        $user->forceFill(['name' => 'Budi Santoso'])->save();

        $this->kirimPesan($token, $c, ['body' => 'Halo, apakah barang ini ready?'])->assertStatus(201);
        $this->kirimPesan($tokenSeller, $c, ['body' => 'Ready, silakan dipesan'])->assertStatus(201);

        $e = Event::dispatched(ChatMessageSent::class)->map(fn($a) => $a[0])->values();

        $this->assertCount(2, $e);

        // Pembeli menulis: kanal percakapan dan kotak masuk toko.
        $this->assertSame(['conversation.' . $c->uuid, 'store.' . $toko->uuid], $e[0]->kanal);
        $this->assertSame($c->uuid, $e[0]->data['conversation_id']);
        $this->assertSame(['buyer', 'text', 'Halo, apakah barang ini ready?'], [
            $e[0]->data['message']['side'],
            $e[0]->data['message']['type'],
            $e[0]->data['message']['body'],
        ]);
        $this->assertSame(['buyer' => 0, 'store' => 1], $e[0]->data['unread']);

        // Seller membalas: kanal percakapan dan kotak masuk pembeli.
        $this->assertSame(['conversation.' . $c->uuid, 'user.' . $user->uuid], $e[1]->kanal);
        $this->assertSame('store', $e[1]->data['message']['side']);
        $this->assertSame(['buyer' => 1, 'store' => 1], $e[1]->data['unread']);

        // Muatan tidak bergantung pada penerima dan tidak membocorkan data pribadi.
        foreach ($e as $event) {
            $this->assertArrayNotHasKey('mine', $event->data['message']);
            $this->assertSame('message.sent', $event->broadcastAs());

            $json = json_encode($event->broadcastWith());

            foreach ([$user->email, 'Budi', 'sender_id', 'user_id', '628123456789'] as $terlarang) {
                $this->assertStringNotContainsString($terlarang, $json);
            }
        }
    }

    public function test_penanda_dibaca_disiarkan_hanya_jika_ada_pesan_yang_ditandai(): void
    {
        Event::fake([ChatMessageSent::class, ChatMessagesRead::class]);

        [$user, $token, $toko, $tokenSeller, $c] = $this->siap();

        $this->pesan($c, $user, 'Halo dari pembeli');

        // Seller membaca: kanal percakapan dan kotak masuk toko.
        $this->kirim('POST', "/api/v1/conversations/{$c->uuid}/read", [], $tokenSeller)->assertOk()->assertJsonPath('data.marked', 1);

        // Dibaca lagi: tidak ada yang ditandai, jadi tidak ada siaran.
        $this->kirim('POST', "/api/v1/conversations/{$c->uuid}/read", [], $tokenSeller)->assertOk()->assertJsonPath('data.marked', 0);

        $this->pesan($c, $toko->owner, 'Balasan seller');

        // Pembeli membaca: kanal percakapan dan kotak masuk pembeli.
        $this->kirim('POST', "/api/v1/conversations/{$c->uuid}/read", [], $token)->assertOk()->assertJsonPath('data.marked', 1);

        $e = Event::dispatched(ChatMessagesRead::class)->map(fn($a) => $a[0])->values();

        $this->assertCount(2, $e);
        $this->assertSame(['conversation.' . $c->uuid, 'store.' . $toko->uuid], $e[0]->kanal);
        $this->assertSame(['store', 1], [$e[0]->data['reader_side'], $e[0]->data['marked']]);
        $this->assertSame(['buyer' => 0, 'store' => 0], $e[0]->data['unread']);
        $this->assertNotNull($e[0]->data['read_at']);

        $this->assertSame(['conversation.' . $c->uuid, 'user.' . $user->uuid], $e[1]->kanal);
        $this->assertSame(['buyer', 1], [$e[1]->data['reader_side'], $e[1]->data['marked']]);
        $this->assertSame('messages.read', $e[1]->broadcastAs());
    }

    public function test_pengiriman_pesan_tetap_berhasil_walau_siaran_gagal(): void
    {
        [, $token,,, $c] = $this->siap();

        // Server WebSocket "mati": pendengar melempar kesalahan saat event disiarkan.
        Event::listen(ChatMessageSent::class, function () {
            throw new \RuntimeException('Reverb mati');
        });

        $this->kirimPesan($token, $c, ['body' => 'Tetap harus terkirim'])
            ->assertStatus(201)
            ->assertJsonPath('data.body', 'Tetap harus terkirim');

        $this->assertSame(1, Message::count());
        $this->assertSame(1, (int) $c->fresh()->store_unread_count);
    }

    public function test_informasi_realtime_memuat_kanal_kotak_masuk_dan_tidak_membocorkan_rahasia(): void
    {
        [$user, $token, $toko, $tokenSeller] = $this->siap();

        $this->kirim('GET', '/api/v1/chat/realtime')->assertStatus(401);

        // Penyiar "null" (bawaan tes): real-time tidak aktif, dan tidak ada kunci yang tampil.
        $this->kirim('GET', '/api/v1/chat/realtime', [], $token)
            ->assertOk()->assertJson(['success' => true])->assertJsonPath('data.enabled', false)->assertJsonMissingPath('data.key');

        config([
            'broadcasting.default'                       => 'reverb',
            'broadcasting.connections.reverb.key'        => 'kunci-publik-uji',
            'broadcasting.connections.reverb.secret'     => 'rahasia-server-uji',
            'broadcasting.connections.reverb.options'    => ['host' => 'ws.contoh.test', 'port' => 443, 'scheme' => 'https'],
        ]);

        $res = $this->kirim('GET', '/api/v1/chat/realtime', [], $token)
            ->assertOk()
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.key', 'kunci-publik-uji')
            ->assertJsonPath('data.host', 'ws.contoh.test')
            ->assertJsonPath('data.port', 443)
            ->assertJsonPath('data.scheme', 'https')
            ->assertJsonPath('data.channels.inbox', ['user.' . $user->uuid])
            ->assertJsonPath('data.channels.conversation', 'conversation.{id}')
            ->assertJsonPath('data.events', ['message.sent', 'messages.read']);

        $this->assertStringEndsWith('/api/v1/broadcasting/auth', $res->json('data.auth_endpoint'));
        $this->assertStringNotContainsString('rahasia-server-uji', $res->getContent());

        // Seller mendapat kotak masuk pengguna dan kotak masuk tokonya.
        $this->kirim('GET', '/api/v1/chat/realtime', [], $tokenSeller)
            ->assertOk()
            ->assertJsonPath('data.channels.inbox', ['user.' . $toko->owner->fresh()->uuid, 'store.' . $toko->uuid]);
    }

    public function test_autentikasi_kanal_siaran_butuh_login_dan_akun_aktif(): void
    {
        $data = ['socket_id' => '123.456', 'channel_name' => 'private-user.abc'];

        $this->kirim('POST', '/api/v1/broadcasting/auth', $data)->assertStatus(401);

        [, $nonaktif] = $this->pembeli('suspended');

        $this->kirim('POST', '/api/v1/broadcasting/auth', $data, $nonaktif)->assertStatus(403);
    }
}
