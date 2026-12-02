<?php

namespace App\Services\Push;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use stdClass;
use Throwable;

/**
 * Firebase Cloud Messaging lewat HTTP v1. Token OAuth2 dibuat dari berkas akun layanan
 * (tanda tangan RS256) dan disimpan di cache, tanpa paket tambahan.
 */
class FcmPushSender implements PushSender
{
    private const SCOPE     = 'https://www.googleapis.com/auth/firebase.messaging';
    private const CACHE_KEY = 'fcm:access-token';

    /** @param  array<string, mixed>  $kredensial  isi berkas akun layanan Firebase */
    public function __construct(private readonly array $kredensial) {}

    /** Null jika berkas tidak ada atau tidak lengkap. */
    public static function fromPath(string $path): ?self
    {
        $jalur = self::resolvePath($path);

        if (! is_file($jalur)) {
            return null;
        }

        $json = json_decode((string) file_get_contents($jalur), true);

        if (! is_array($json)) {
            return null;
        }

        foreach (['project_id', 'client_email', 'private_key'] as $kolom) {
            if (! is_string($json[$kolom] ?? null) || $json[$kolom] === '') {
                return null;
            }
        }

        return new self($json);
    }

    public static function resolvePath(string $path): string
    {
        return preg_match('~^(?:[A-Za-z]:[\\\\/]|[\\\\/])~', $path) === 1 ? $path : base_path($path);
    }

    public function send(string $token, string $platform, array $message): string
    {
        try {
            $hasil = $this->kirim($token, $message);

            if ($hasil->status() === 401) {
                // Token akses kedaluwarsa atau dicabut: minta yang baru, coba sekali lagi.
                Cache::forget(self::CACHE_KEY);

                $hasil = $this->kirim($token, $message);
            }
        } catch (Throwable $e) {
            Log::warning('Push FCM gagal terkirim', ['kelas' => class_basename($e)]);

            return self::FAILED;
        }

        if ($hasil->successful()) {
            return self::SENT;
        }

        // Token dihapus hanya jika FCM menyebutnya tidak terdaftar atau tidak valid, bukan pada 404 biasa.
        $kode  = collect((array) $hasil->json('error.details'))->pluck('errorCode')->filter()->all();
        $pesan = strtolower((string) $hasil->json('error.message'));

        if (in_array('UNREGISTERED', $kode, true) || str_contains($pesan, 'registration token')) {
            return self::INVALID;
        }

        Log::warning('Push FCM ditolak', ['http' => $hasil->status(), 'status' => $hasil->json('error.status')]);

        return self::FAILED;
    }

    /** @param  array<string, mixed>  $message */
    private function kirim(string $token, array $message): Response
    {
        return Http::withToken($this->accessToken())
            ->acceptJson()
            ->timeout((int) config('push.fcm.timeout', 5))
            ->post('https://fcm.googleapis.com/v1/projects/' . $this->kredensial['project_id'] . '/messages:send', $this->muat($token, $message));
    }

    /**
     * Nilai "data" wajib teks menurut FCM, jadi semuanya diubah ke teks.
     *
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>
     */
    private function muat(string $token, array $message): array
    {
        $data = [];

        foreach ((array) ($message['data'] ?? []) as $kunci => $nilai) {
            $data[(string) $kunci] = (string) $nilai;
        }

        $notif = array_filter(
            ['channel_id' => $data['category'] ?? null, 'tag' => $message['tag'] ?? null],
            fn($v) => $v !== null && $v !== ''
        );

        return ['message' => array_filter([
            'token'        => $token,
            'notification' => ['title' => (string) $message['title'], 'body' => (string) $message['body']],
            'data'         => $data === [] ? null : $data,
            'android'      => ['priority' => 'high', 'notification' => $notif === [] ? new stdClass : $notif],
            'apns'         => ['payload' => ['aps' => ['sound' => 'default']]],
        ], fn($v) => $v !== null)];
    }

    /** @throws RuntimeException */
    private function accessToken(): string
    {
        $ada = Cache::get(self::CACHE_KEY);

        if (is_string($ada) && $ada !== '') {
            return $ada;
        }

        $tujuan = (string) ($this->kredensial['token_uri'] ?? 'https://oauth2.googleapis.com/token');
        $kini   = time();

        $header = $this->base64Url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $isi    = $this->base64Url((string) json_encode([
            'iss'   => $this->kredensial['client_email'],
            'scope' => self::SCOPE,
            'aud'   => $tujuan,
            'iat'   => $kini,
            'exp'   => $kini + 3600,
        ]));

        $kunci = openssl_pkey_get_private((string) $this->kredensial['private_key']);

        if ($kunci === false || ! openssl_sign("{$header}.{$isi}", $tanda, $kunci, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Kunci privat akun layanan tidak dapat dipakai.');
        }

        $res = Http::asForm()->timeout((int) config('push.fcm.timeout', 5))->post($tujuan, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => "{$header}.{$isi}." . $this->base64Url($tanda),
        ]);

        $akses = $res->json('access_token');

        if (! $res->successful() || ! is_string($akses) || $akses === '') {
            Log::warning('Token akses FCM gagal dibuat', ['http' => $res->status()]);

            throw new RuntimeException('Token akses FCM tidak diterima.');
        }

        Cache::put(self::CACHE_KEY, $akses, max(60, (int) $res->json('expires_in', 3600) - 300));

        return $akses;
    }

    private function base64Url(string $isi): string
    {
        return rtrim(strtr(base64_encode($isi), '+/', '-_'), '=');
    }
}
