<?php

namespace Tests\Feature;

use App\Jobs\SendPushNotification;
use App\Models\DeviceToken;
use App\Models\NotificationSetting;
use App\Services\NotificationService;
use App\Services\Push\FcmPushSender;
use App\Services\Push\LogPushSender;
use App\Services\Push\NullPushSender;
use App\Services\Push\PushManager;
use App\Services\Push\PushSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\SiapkanNotifikasi;
use Tests\TestCase;

/**
 * Menguji pengiriman push: pemilihan penyiar, FCM (tanpa menghubungi Google), pekerjaan antrean, dan perintah uji.
 */
class PushDeliveryTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanNotifikasi;

    /** @var array<int, string> */
    private array $berkas = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->aturNotifikasi();
        Cache::forget('fcm:access-token');
    }

    protected function tearDown(): void
    {
        foreach ($this->berkas as $b) {
            @unlink($b);
        }

        parent::tearDown();
    }

    /** @return array{0: string, 1: string} jalur berkas kredensial uji dan kunci publiknya */
    private function kredensialUji(): array
    {
        // Kunci RSA 2048-bit sekali pakai khusus tes ini (bukan kunci Firebase), agar tes tidak bergantung pada openssl.cnf.
        $pem = implode("\n", [
            '-----BEGIN PRIVATE KEY-----',
            'MIIEvQIBADANBgkqhkiG9w0BAQEFAASCBKcwggSjAgEAAoIBAQDUuCbq3chL8IML',
            'wbOTnlLMjNxIr1e92JTPfLwPTZ3q/DT38uYH9w62IO1z2oWAodprm7cvrnf6ecqv',
            '2Ic9r/NBU8EdOb0uNkozn+2pjFCuheg5Y9NlOGCMHUCGACZQYhgtk2jtAiIXgxQY',
            'p5FdLjH0SMt1lWuKWzoCnVfLs+vcrfwW1rlAjQKbtGbkCcHtjBwhVY6qaU6E0GuN',
            'HPsYT4q6gMwBqnJjdag/mhK6goysDU0pSvnuuuCHvpg1IUgsMp87iwe0y5NJGgE0',
            'GouaGesqP04CyPtdLMBptIKR3Co3GC63n572uJDTNugoCPallHLE6l81p8IJesuh',
            'vCCh7ehPAgMBAAECggEAK37GEmMr9/8jRI2kYuxOIN4ykrgruDlnYC+wom5r+mb8',
            'i7CCgaFuRCZidzx47M7rgvJRmDHT/YbWv3MGYEIweqyeAZRTTvYx4PF0HqV+v9jI',
            'naeAS6Ol9jBrB5tTOj98kyEfpMq5XtZiDxKAYi22cC1MUOwvE5jIuU0j7RaKhVI8',
            'a0rFuIOJxYqQboRDXY3y75PJMpBeDXYO0yxzRCqtzJg9Q/UeiSWa5Pcw5zZkC3pt',
            '4V7PWXoewA2/ejRbEjMvgUrNYdfb63uOSxGeI050nbnkxk0qfqJm/LKkKI3HftVz',
            'LAVxLdQuuqxqTb+guMn+d1RrRhXuotj5aPkbcxWzPQKBgQD4JcgWCHnSKz++ytX8',
            'jXO3gE+1dSSKJ9pRt7sniYHf90q8T3BIyTwcLtS++nTjVPmJNJ9MWkexaAFMJS+J',
            'w/ogOqsibjoREfWwoXnM0itBJoi/7yMiOD2Aq+kANEGZa1CAegEkwZn3FQCN1HyN',
            'qH+xq1CentUkG6xYpDr8OgujzQKBgQDbc16unleOXvgl+y1MDQQ9IadgBrYlShM8',
            '/VUYSnrVcdaEObQoxqD5YDs1nak1f1bBaMK0FEiKRjbmy0xRqtv5AB+pH+q33J5/',
            'RQBf7qdhQRzHetaE2kxR+Vk201xONSq+Oyl7alhjaicqcIye7f6ZPk0WQBZzPHlA',
            'Qt6x4APYiwKBgH7QMBSyeC8j0wvZ9MmAMGbSt+lv2CCShUvFrWtjJnAinJrnreZE',
            'kOeGN0ryC9IxluS7c709Ve4fzKnxRv4MnULjOJn74sjeeMSvgONfdKNy4efUegv+',
            '2c9sC0MDcZLJ+PXvY645Eknm/cV9lbl/JuLRPf4SBbLSQZ17MHm94DzxAoGAaLwB',
            'Hjm389zjdc0Q61DzCvH63duWJunZkKwfZr51LVVtWiHoF+XkgeApogci8MNbdmc3',
            'NZbQoB2uqiuwuvFeltI2ShNPhHyosHkQGrjd7Y6T26iGpVVCQ4VLzNzHGxRI2A2I',
            'WLyCfr/0/U5F7rwLXLvdMpdXn5vnCoJfomkVrM0CgYEA8RI4TR/bz/uvQZVgP15X',
            'E/WL9QPg4VOUJ3WsDZ/RaybMdfOygwXrxmP4xStxsSZ5kRpJTMBYMOZG+eVu/QGu',
            'C0MBuAOydG6tWYawmo2BAnKceM2DtnouKpYBoBP/OmzV6EhkAfJJjpsPcvdYTze4',
            'YcMR/f57ykjm1r7HY724ni0=',
            '-----END PRIVATE KEY-----',
        ])."\n";

        $kunci = openssl_pkey_get_private($pem);

        if ($kunci === false) {
            $this->markTestSkipped('OpenSSL tidak dapat membaca kunci uji.');
        }

        $jalur = sys_get_temp_dir().DIRECTORY_SEPARATOR.'fcm-uji-'.uniqid().'.json';

        file_put_contents($jalur, json_encode([
            'type'         => 'service_account',
            'project_id'   => 'proyek-uji',
            'client_email' => 'push@proyek-uji.iam.gserviceaccount.com',
            'private_key'  => $pem,
            'token_uri'    => 'https://oauth2.googleapis.com/token',
        ]));

        $this->berkas[] = $jalur;

        return [$jalur, openssl_pkey_get_details($kunci)['key']];
    }

    public function test_pengelola_push_memilih_penyiar_dan_jatuh_ke_log_jika_kredensial_tidak_sah(): void
    {
        $m = app(PushManager::class);

        config(['push.driver' => 'null']);
        $this->assertInstanceOf(NullPushSender::class, $m->driver());

        config(['push.driver' => 'log']);
        $this->assertInstanceOf(LogPushSender::class, $m->driver());

        config(['push.driver' => 'tidak-dikenal']);
        $this->assertInstanceOf(LogPushSender::class, $m->driver());

        // FCM tanpa berkas kredensial: jatuh ke log.
        config(['push.driver' => 'fcm', 'push.fcm.credentials_path' => 'storage/app/private/tidak-ada-berkas.json']);
        $this->assertInstanceOf(LogPushSender::class, $m->driver());

        // FCM dengan berkas sah, lalu dengan berkas yang tidak lengkap.
        [$jalur] = $this->kredensialUji();

        config(['push.fcm.credentials_path' => $jalur]);
        $this->assertInstanceOf(FcmPushSender::class, $m->driver());

        file_put_contents($jalur, '{"project_id":"x"}');
        $this->assertInstanceOf(LogPushSender::class, $m->driver());
    }

    public function test_pengirim_fcm_membuat_jwt_yang_sah_menyimpan_token_akses_dan_mengirim_data_bertipe_teks(): void
    {
        [$jalur, $publik] = $this->kredensialUji();

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'token-akses-uji', 'expires_in' => 3600, 'token_type' => 'Bearer']),
            'fcm.googleapis.com/*'        => Http::response(['name' => 'projects/proyek-uji/messages/1']),
        ]);

        $pengirim = FcmPushSender::fromPath($jalur);
        $pesan    = [
            'title' => 'Pesanan baru',
            'body'  => 'Pesanan NXR-1 sudah dibayar.',
            'tag'   => 'order-abc',
            'data'  => ['type' => 'order.new', 'category' => 'order', 'target_type' => 'order', 'target_id' => 'abc-123', 'count' => 5],
        ];

        $this->assertSame(PushSender::SENT, $pengirim->send('token-perangkat-satu', 'android', $pesan));
        $this->assertSame(PushSender::SENT, $pengirim->send('token-perangkat-dua', 'ios', $pesan));

        // Satu token akses (disimpan) dan dua pesan.
        Http::assertSentCount(3);

        Http::assertSent(function (Request $r) use ($publik) {
            if (! str_contains($r->url(), 'oauth2.googleapis.com/token')) {
                return false;
            }

            if ($r['grant_type'] !== 'urn:ietf:params:oauth:grant-type:jwt-bearer') {
                return false;
            }

            [$h, $c, $s] = explode('.', (string) $r['assertion']);

            $dekode = fn(string $x) => base64_decode(strtr($x, '-_', '+/') . str_repeat('=', (4 - strlen($x) % 4) % 4));
            $klaim  = json_decode($dekode($c), true);

            return json_decode($dekode($h), true)['alg'] === 'RS256'
                && $klaim['iss'] === 'push@proyek-uji.iam.gserviceaccount.com'
                && $klaim['scope'] === 'https://www.googleapis.com/auth/firebase.messaging'
                && $klaim['aud'] === 'https://oauth2.googleapis.com/token'
                && $klaim['exp'] - $klaim['iat'] === 3600
                && openssl_verify("{$h}.{$c}", $dekode($s), $publik, OPENSSL_ALGO_SHA256) === 1;
        });

        Http::assertSent(function (Request $r) {
            if (! str_contains($r->url(), '/v1/projects/proyek-uji/messages:send') || $r['message']['token'] !== 'token-perangkat-satu') {
                return false;
            }

            $semuaTeks = collect($r['message']['data'])->every(fn($v) => is_string($v));

            return $r->hasHeader('Authorization', 'Bearer token-akses-uji')
                && $r['message']['notification'] === ['title' => 'Pesanan baru', 'body' => 'Pesanan NXR-1 sudah dibayar.']
                && $semuaTeks
                && $r['message']['data']['count'] === '5'
                && $r['message']['data']['target_id'] === 'abc-123'
                && $r['message']['android']['priority'] === 'high'
                && $r['message']['android']['notification']['tag'] === 'order-abc'
                && $r['message']['android']['notification']['channel_id'] === 'order';
        });
    }

    public function test_klasifikasi_kesalahan_fcm_menghapus_hanya_token_yang_mati_dan_memperbarui_token_akses(): void
    {
        [$jalur] = $this->kredensialUji();

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'token-akses-uji', 'expires_in' => 3600]),
            'fcm.googleapis.com/*'        => Http::sequence()
                ->push(['error' => ['code' => 404, 'status' => 'NOT_FOUND', 'message' => 'Requested entity was not found.', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)
                ->push(['error' => ['code' => 400, 'status' => 'INVALID_ARGUMENT', 'message' => 'The registration token is not a valid FCM registration token']], 400)
                ->push(['error' => ['code' => 400, 'status' => 'INVALID_ARGUMENT', 'message' => "Invalid value at 'message.data[0].value'"]], 400)
                ->push(['error' => ['code' => 500, 'status' => 'INTERNAL']], 500)
                ->push(['error' => ['code' => 401, 'status' => 'UNAUTHENTICATED']], 401)
                ->push(['name' => 'projects/proyek-uji/messages/9'], 200),
        ]);

        $pengirim = FcmPushSender::fromPath($jalur);
        $pesan    = ['title' => 'Uji', 'body' => 'Uji', 'data' => ['category' => 'order']];

        $this->assertSame(PushSender::INVALID, $pengirim->send('token-mati', 'android', $pesan));
        $this->assertSame(PushSender::INVALID, $pengirim->send('token-rusak', 'android', $pesan));
        $this->assertSame(PushSender::FAILED, $pengirim->send('token-muatan-salah', 'android', $pesan));
        $this->assertSame(PushSender::FAILED, $pengirim->send('token-server-error', 'android', $pesan));

        // Token akses ditolak (401): diminta ulang sekali, lalu pengiriman berhasil.
        $this->assertSame(PushSender::SENT, $pengirim->send('token-hidup', 'ios', $pesan));

        $permintaanToken = collect(Http::recorded())->filter(fn($p) => str_contains($p[0]->url(), 'oauth2.googleapis.com/token'))->count();

        $this->assertSame(2, $permintaanToken);
    }

    public function test_pekerjaan_push_mengikuti_pengaturan_menghapus_token_mati_dan_mengirim_data_target(): void
    {
        [$jalur] = $this->kredensialUji();
        config(['push.driver' => 'fcm', 'push.fcm.credentials_path' => $jalur]);

        [$user] = $this->pembeli();

        $hidup = 'token-hidup-' . str_repeat('a', 20);
        $mati  = 'token-mati-' . str_repeat('b', 20);

        DeviceToken::create(['user_id' => $user->id, 'token' => $hidup, 'platform' => 'android']);
        DeviceToken::create(['user_id' => $user->id, 'token' => $mati, 'platform' => 'ios']);

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'token-akses-uji', 'expires_in' => 3600]),
            'fcm.googleapis.com/*'        => fn(Request $r) => $r['message']['token'] === $mati
                ? Http::response(['error' => ['code' => 404, 'status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)
                : Http::response(['name' => 'projects/proyek-uji/messages/1']),
        ]);

        $n = $this->buatNotif($user, 'order', ['type' => 'order.new', 'target' => ['type' => 'order', 'id' => 'uuid-pesanan']]);

        (new SendPushNotification($n->id))->handle(app(PushManager::class));

        // Token yang mati dihapus, yang hidup tetap, dan kedua perangkat dicoba.
        $this->assertFalse(DeviceToken::where('token', $mati)->exists());
        $this->assertTrue(DeviceToken::where('token', $hidup)->exists());

        Http::assertSent(fn(Request $r) => str_contains($r->url(), 'messages:send')
            && $r['message']['token'] === $hidup
            && $r['message']['data']['category'] === 'order'
            && $r['message']['data']['type'] === 'order.new'
            && $r['message']['data']['target_type'] === 'order'
            && $r['message']['data']['target_id'] === 'uuid-pesanan'
            && $r['message']['data']['notification_id'] === $n->id);

        $dikirim = collect(Http::recorded())->filter(fn($p) => str_contains($p[0]->url(), 'messages:send'))->count();

        $this->assertSame(2, $dikirim);

        // Pengguna mematikan push untuk kategori ini: tidak ada pengiriman lagi.
        NotificationSetting::create(['user_id' => $user->id, 'category' => 'order', 'push_enabled' => false, 'email_enabled' => true]);

        (new SendPushNotification($this->buatNotif($user, 'order')->id))->handle(app(PushManager::class));

        // Kategori lain tetap dikirim, dan pengguna tanpa perangkat diabaikan tanpa kesalahan.
        (new SendPushNotification($this->buatNotif($user, 'chat')->id))->handle(app(PushManager::class));

        [$tanpa] = $this->pembeli();

        (new SendPushNotification($this->buatNotif($tanpa, 'order')->id))->handle(app(PushManager::class));
        (new SendPushNotification($this->uuidAsing()))->handle(app(PushManager::class));

        $dikirim = collect(Http::recorded())->filter(fn($p) => str_contains($p[0]->url(), 'messages:send'))->count();

        $this->assertSame(3, $dikirim);
    }

    public function test_membuat_notifikasi_menjadwalkan_push_dan_kategori_tidak_dikenal_ditolak(): void
    {
        Queue::fake();

        [$user] = $this->pembeli();

        $n = app(NotificationService::class)->notify($user, 'order', 'order.uji', 'Judul', 'Isi', ['type' => 'order', 'id' => 'x']);

        $this->assertNotNull($n);
        $this->assertSame(['order', 'Judul', 'Isi'], [$n->data['category'], $n->data['title'], $n->data['body']]);

        Queue::assertPushed(SendPushNotification::class, fn($j) => $j->notificationId === $n->id);

        $this->assertNull(app(NotificationService::class)->notify($user, 'kategori-salah', 'x.y', 'J', 'I'));
        $this->assertSame(1, DatabaseNotification::count());
    }

    public function test_perintah_uji_push_mengirim_ke_perangkat_pengguna_dan_menolak_berjalan_di_production(): void
    {
        [$user] = $this->pembeli();

        $this->artisan('nexora:push-test', ['email' => 'tidak-ada@nexora.test'])->assertExitCode(1);
        $this->artisan('nexora:push-test', ['email' => $user->email])->assertExitCode(0)->expectsOutputToContain('belum punya perangkat');

        DeviceToken::create(['user_id' => $user->id, 'token' => 'token-uji-' . str_repeat('c', 20), 'platform' => 'android']);

        $this->artisan('nexora:push-test', ['email' => $user->email])->assertExitCode(0)->expectsOutputToContain('terkirim: 1');

        $this->app['env'] = 'production';

        try {
            $this->artisan('nexora:push-test', ['email' => $user->email])->assertExitCode(1);
        } finally {
            $this->app['env'] = 'testing';
        }
    }
}
