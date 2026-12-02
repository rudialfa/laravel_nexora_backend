<?php

namespace Tests\Feature;

use App\Models\DeviceToken;
use App\Models\NotificationSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Tests\Concerns\SiapkanNotifikasi;
use Tests\TestCase;

/**
 * Menguji notifikasi dalam aplikasi, pengaturan push, dan pendaftaran perangkat lewat HTTP.
 */
class NotificationApiTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanNotifikasi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aturNotifikasi();
    }

    private function ids($res): array
    {
        return collect($res->json('data'))->pluck('id')->all();
    }

    public function test_endpoint_notifikasi_butuh_login_dan_akun_aktif(): void
    {
        $u    = $this->uuidAsing();
        $rute = [
            ['GET', '/api/v1/notifications'],
            ['GET', '/api/v1/notifications/unread-count'],
            ['POST', '/api/v1/notifications/read-all'],
            ['POST', "/api/v1/notifications/{$u}/read"],
            ['DELETE', "/api/v1/notifications/{$u}"],
            ['GET', '/api/v1/notification-settings'],
            ['PUT', '/api/v1/notification-settings'],
            ['POST', '/api/v1/devices'],
            ['DELETE', '/api/v1/devices'],
        ];

        foreach ($rute as [$method, $uri]) {
            $this->kirim($method, $uri)->assertStatus(401);
        }

        [, $nonaktif] = $this->pembeli('suspended');

        foreach ($rute as [$method, $uri]) {
            $this->kirim($method, $uri, [], $nonaktif)->assertStatus(403);
        }
    }

    public function test_daftar_notifikasi_dengan_filter_paginasi_dan_isolasi_antar_pengguna(): void
    {
        [$user, $token]  = $this->pembeli();
        [$lain, $tokenL] = $this->pembeli();

        $n1 = $this->buatNotif($user, 'order', ['waktu' => now()->subMinutes(4), 'judul' => 'Satu']);
        $n2 = $this->buatNotif($user, 'payment', ['waktu' => now()->subMinutes(3)]);
        $n3 = $this->buatNotif($user, 'order', ['waktu' => now()->subMinutes(2), 'dibaca' => now()]);
        $n4 = $this->buatNotif($user, 'chat', ['waktu' => now()->subMinutes(1), 'target' => ['type' => 'conversation', 'id' => 'abc']]);
        $this->buatNotif($lain, 'order');

        $res = $this->kirim('GET', '/api/v1/notifications', [], $token)->assertOk()->assertJson(['success' => true]);

        $this->assertSame([$n4->id, $n3->id, $n2->id, $n1->id], $this->ids($res));
        $this->assertSame(4, $res->json('meta.total'));

        $kartu = $res->json('data.0');

        $this->assertSame([$n4->id, 'chat.uji', 'chat', 'Judul uji', 'Isi uji', 1, null], [
            $kartu['id'],
            $kartu['type'],
            $kartu['category'],
            $kartu['title'],
            $kartu['body'],
            $kartu['count'],
            $kartu['read_at'],
        ]);
        $this->assertSame(['type' => 'conversation', 'id' => 'abc'], $kartu['target']);
        $this->assertNotNull($kartu['created_at']);
        $this->assertNotNull($res->json('data.1.read_at'));

        foreach (['notifiable_id', 'notifiable_type', 'data'] as $terlarang) {
            $this->assertArrayNotHasKey($terlarang, $kartu);
        }

        $this->assertSame([$n3->id, $n1->id], $this->ids($this->kirim('GET', '/api/v1/notifications?category=order', [], $token)->assertOk()));
        $this->assertSame([$n4->id, $n2->id, $n1->id], $this->ids($this->kirim('GET', '/api/v1/notifications?unread=1', [], $token)->assertOk()));
        $this->assertSame([$n1->id], $this->ids($this->kirim('GET', '/api/v1/notifications?category=order&unread=1', [], $token)->assertOk()));

        $hal = $this->kirim('GET', '/api/v1/notifications?per_page=2&page=2', [], $token)->assertOk();

        $this->assertSame([$n2->id, $n1->id], $this->ids($hal));
        $this->assertSame([4, 2, 2], [$hal->json('meta.total'), $hal->json('meta.last_page'), $hal->json('meta.per_page')]);

        foreach (['?category=abc', '?unread=abc', '?per_page=0', '?per_page=100', '?page=0'] as $salah) {
            $this->kirim('GET', "/api/v1/notifications{$salah}", [], $token)->assertStatus(422);
        }

        // Pengguna lain hanya melihat miliknya.
        $this->assertCount(1, $this->kirim('GET', '/api/v1/notifications', [], $tokenL)->assertOk()->json('data'));
    }

    public function test_jumlah_belum_dibaca_tandai_dibaca_tandai_semua_dan_hapus(): void
    {
        [$user, $token]  = $this->pembeli();
        [$lain, $tokenL] = $this->pembeli();

        $a = $this->buatNotif($user, 'order');
        $b = $this->buatNotif($user, 'order');
        $c = $this->buatNotif($user, 'chat');
        $this->buatNotif($user, 'payment', ['dibaca' => now()]);
        $x = $this->buatNotif($lain, 'order');

        $this->kirim('GET', '/api/v1/notifications/unread-count', [], $token)
            ->assertOk()
            ->assertJsonPath('data.total', 3)
            ->assertJsonPath('data.by_category', ['order' => 2, 'payment' => 0, 'shipping' => 0, 'chat' => 1, 'promo' => 0, 'system' => 0]);

        // Tandai satu notifikasi: aman diulang.
        $this->kirim('POST', "/api/v1/notifications/{$a->id}/read", [], $token)
            ->assertOk()->assertJson(['message' => 'Notifikasi ditandai sudah dibaca.'])->assertJsonPath('data.id', $a->id);

        $this->assertNotNull($a->fresh()->read_at);
        $this->kirim('POST', "/api/v1/notifications/{$a->id}/read", [], $token)->assertOk();
        $this->kirim('GET', '/api/v1/notifications/unread-count', [], $token)->assertOk()->assertJsonPath('data.total', 2);

        // Milik orang lain, tidak ada, dan bukan UUID: 404.
        $this->kirim('POST', "/api/v1/notifications/{$x->id}/read", [], $token)->assertStatus(404);
        $this->kirim('POST', '/api/v1/notifications/' . $this->uuidAsing() . '/read', [], $token)->assertStatus(404);
        $this->kirim('POST', '/api/v1/notifications/abc/read', [], $token)->assertStatus(404);
        $this->assertNull($x->fresh()->read_at);

        // Tandai semua per kategori, lalu semuanya.
        $this->kirim('POST', '/api/v1/notifications/read-all', ['category' => 'order'], $token)
            ->assertOk()->assertJson(['message' => 'Semua notifikasi ditandai sudah dibaca.'])->assertJsonPath('data.marked', 1);

        $this->assertNotNull($b->fresh()->read_at);
        $this->assertNull($c->fresh()->read_at);

        $this->kirim('POST', '/api/v1/notifications/read-all', [], $token)->assertOk()->assertJsonPath('data.marked', 1);
        $this->kirim('POST', '/api/v1/notifications/read-all', ['category' => 'abc'], $token)->assertStatus(422)->assertJsonValidationErrors(['category']);
        $this->assertNull($x->fresh()->read_at);

        // Hapus: hanya milik sendiri.
        $this->kirim('DELETE', "/api/v1/notifications/{$c->id}", [], $token)->assertOk()->assertJson(['message' => 'Notifikasi dihapus.']);

        $this->assertNull(DatabaseNotification::find($c->id));

        $this->kirim('DELETE', "/api/v1/notifications/{$c->id}", [], $token)->assertStatus(404);
        $this->kirim('DELETE', "/api/v1/notifications/{$x->id}", [], $token)->assertStatus(404);
        $this->assertNotNull(DatabaseNotification::find($x->id));
    }

    public function test_pengaturan_notifikasi_bawaan_diubah_sebagian_dan_terpisah_per_pengguna(): void
    {
        [$user, $token] = $this->pembeli();
        [, $tokenLain]  = $this->pembeli();

        $res = $this->kirim('GET', '/api/v1/notification-settings', [], $token)->assertOk()->assertJson(['success' => true]);

        $this->assertSame(['order', 'payment', 'shipping', 'chat', 'promo', 'system'], collect($res->json('data'))->pluck('category')->all());

        $per = collect($res->json('data'))->keyBy('category');

        $this->assertSame([true, false, 'Pesanan'], [$per['order']['push_enabled'], $per['promo']['push_enabled'], $per['order']['label']]);
        $this->assertSame([false, true], [$per['promo']['email_enabled'], $per['order']['email_enabled']]);

        // Mengubah push promo tidak membalik email promo (nilai bawaan dipertahankan).
        $this->kirim('PUT', '/api/v1/notification-settings', ['settings' => [
            ['category' => 'promo', 'push_enabled' => true],
            ['category' => 'order', 'push_enabled' => false, 'email_enabled' => false],
        ]], $token)
            ->assertOk()->assertJson(['message' => 'Pengaturan notifikasi disimpan.']);

        $per = collect($this->kirim('GET', '/api/v1/notification-settings', [], $token)->json('data'))->keyBy('category');

        $this->assertSame([true, false], [$per['promo']['push_enabled'], $per['promo']['email_enabled']]);
        $this->assertSame([false, false], [$per['order']['push_enabled'], $per['order']['email_enabled']]);
        $this->assertSame([true, true], [$per['chat']['push_enabled'], $per['chat']['email_enabled']]);

        $this->assertSame(2, NotificationSetting::where('user_id', $user->id)->count());
        $this->assertFalse(NotificationSetting::channelEnabled($user->id, 'order', 'push'));

        // Pengaturan pengguna lain tidak ikut berubah.
        $this->assertTrue(collect($this->kirim('GET', '/api/v1/notification-settings', [], $tokenLain)->json('data'))->firstWhere('category', 'order')['push_enabled']);

        foreach (
            [
                [[], 'settings'],
                [['settings' => []], 'settings'],
                [['settings' => [['category' => 'abc']]], 'settings.0.category'],
                [['settings' => [['category' => 'order'], ['category' => 'order']]], 'settings.0.category'],
                [['settings' => [['category' => 'order', 'push_enabled' => 'abc']]], 'settings.0.push_enabled'],
                [['settings' => [['push_enabled' => true]]], 'settings.0.category'],
            ] as [$data, $kolom]
        ) {
            $this->kirim('PUT', '/api/v1/notification-settings', $data, $token)->assertStatus(422)->assertJson(['success' => false])->assertJsonValidationErrors([$kolom]);
        }
    }

    public function test_mendaftarkan_perangkat_memindahkan_token_antar_akun_dan_membatasi_sepuluh(): void
    {
        [$user, $token]  = $this->pembeli();
        [$lain, $tokenL] = $this->pembeli();

        $t1 = 'token-perangkat-satu-' . str_repeat('a', 20);

        $this->kirim('POST', '/api/v1/devices', ['token' => $t1, 'platform' => 'android', 'device_name' => 'Pixel 8'], $token)
            ->assertStatus(201)->assertJson(['success' => true, 'message' => 'Perangkat terdaftar.'])->assertJsonPath('data.devices', 1);

        $d = DeviceToken::first();

        $this->assertSame([$user->id, 'android', 'Pixel 8'], [(int) $d->user_id, $d->platform, $d->device_name]);
        $this->assertNotNull($d->last_used_at);

        // Diulang: diperbarui, bukan digandakan.
        $this->kirim('POST', '/api/v1/devices', ['token' => $t1, 'platform' => 'ios', 'device_name' => 'iPhone'], $token)
            ->assertOk()->assertJson(['message' => 'Perangkat diperbarui.'])->assertJsonPath('data.devices', 1);

        $this->assertSame(1, DeviceToken::count());
        $this->assertSame(['ios', 'iPhone'], [DeviceToken::first()->platform, DeviceToken::first()->device_name]);

        // Perangkat yang dipakai bergantian pindah ke akun yang login.
        $this->kirim('POST', '/api/v1/devices', ['token' => $t1, 'platform' => 'ios'], $tokenL)->assertOk()->assertJsonPath('data.devices', 1);

        $this->assertSame(1, DeviceToken::count());
        $this->assertSame($lain->id, (int) DeviceToken::first()->user_id);
        $this->assertSame(0, DeviceToken::where('user_id', $user->id)->count());

        // Batas sepuluh: yang paling lama dilepas.
        for ($i = 1; $i <= 12; $i++) {
            $this->kirim('POST', '/api/v1/devices', ['token' => "token-batas-{$i}-" . str_repeat('b', 20), 'platform' => 'android'], $token)->assertSuccessful();
        }

        $this->assertSame(10, DeviceToken::where('user_id', $user->id)->count());
        $this->assertFalse(DeviceToken::where('token', 'like', 'token-batas-1-%')->exists());
        $this->assertFalse(DeviceToken::where('token', 'like', 'token-batas-2-%')->exists());
        $this->assertTrue(DeviceToken::where('token', 'like', 'token-batas-12-%')->exists());
    }

    public function test_melepas_perangkat_aman_diulang_dan_hanya_milik_sendiri_serta_masukan_divalidasi(): void
    {
        [$user, $token]  = $this->pembeli();
        [$lain, $tokenL] = $this->pembeli();

        $ta = 'token-milik-a-' . str_repeat('a', 20);
        $tb = 'token-milik-b-' . str_repeat('b', 20);

        $this->kirim('POST', '/api/v1/devices', ['token' => $ta, 'platform' => 'android'], $token)->assertStatus(201);
        $this->kirim('POST', '/api/v1/devices', ['token' => $tb, 'platform' => 'web'], $tokenL)->assertStatus(201);

        $this->kirim('DELETE', '/api/v1/devices', ['token' => $ta], $token)->assertOk()->assertJson(['message' => 'Perangkat dilepas.']);

        $this->assertFalse(DeviceToken::where('token', $ta)->exists());

        // Diulang, dan token milik orang lain tidak tersentuh.
        $this->kirim('DELETE', '/api/v1/devices', ['token' => $ta], $token)->assertOk();
        $this->kirim('DELETE', '/api/v1/devices', ['token' => $tb], $token)->assertOk();

        $this->assertTrue(DeviceToken::where('token', $tb)->exists());

        foreach (
            [
                [[], 'token'],
                [['token' => 'pendek', 'platform' => 'android'], 'token'],
                [['token' => str_repeat('a', 513), 'platform' => 'android'], 'token'],
                [['token' => str_repeat('a', 30)], 'platform'],
                [['token' => str_repeat('a', 30), 'platform' => 'windows'], 'platform'],
                [['token' => str_repeat('a', 30), 'platform' => 'ios', 'device_name' => str_repeat('a', 101)], 'device_name'],
            ] as [$data, $kolom]
        ) {
            $this->kirim('POST', '/api/v1/devices', $data, $token)->assertStatus(422)->assertJsonValidationErrors([$kolom]);
        }

        $this->kirim('DELETE', '/api/v1/devices', [], $token)->assertStatus(422)->assertJsonValidationErrors(['token']);
    }
}
