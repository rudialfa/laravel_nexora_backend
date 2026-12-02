<?php

namespace App\Jobs;

use App\Models\DeviceToken;
use App\Models\NotificationSetting;
use App\Models\User;
use App\Services\Push\PushManager;
use App\Services\Push\PushSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Mengirim push untuk satu notifikasi ke semua perangkat pengguna, jika pengguna mengizinkan kategorinya. */
class SendPushNotification implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** Satu percobaan: mengulang akan mengirim ganda ke perangkat yang sudah menerima. */
    public int $tries = 1;

    public function __construct(public string $notificationId)
    {
        // Dikirim setelah transaksi basis data yang membuatnya selesai.
        $this->afterCommit();
    }

    public function handle(PushManager $manager): void
    {
        try {
            $n = DatabaseNotification::query()->find($this->notificationId);
            $user = $n === null ? null : User::query()->find($n->notifiable_id);

            if ($n === null || $user === null) {
                return;
            }

            $data     = (array) $n->data;
            $kategori = (string) ($data['category'] ?? 'system');

            if (
                ! in_array($kategori, NotificationSetting::CATEGORIES, true)
                || ! NotificationSetting::channelEnabled($user->id, $kategori, NotificationSetting::CHANNEL_PUSH)
            ) {
                return;
            }

            $perangkat = DeviceToken::query()->where('user_id', $user->id)->orderBy('id')->get();

            if ($perangkat->isEmpty()) {
                return;
            }

            $pesan = [
                'title' => (string) ($data['title'] ?? 'Nexora'),
                'body'  => (string) ($data['body'] ?? ''),
                'tag'   => (string) ($data['conversation_id'] ?? ''),
                'data'  => [
                    'notification_id' => $n->id,
                    'type'            => $n->type,
                    'category'        => $kategori,
                    'target_type'     => (string) ($data['target']['type'] ?? ''),
                    'target_id'       => (string) ($data['target']['id'] ?? ''),
                    'count'           => (string) ($data['count'] ?? 1),
                ],
            ];

            $pengirim = $manager->driver();

            foreach ($perangkat as $d) {
                try {
                    if ($pengirim->send($d->token, $d->platform, $pesan) === PushSender::INVALID) {
                        $d->delete();
                    }
                } catch (Throwable $e) {
                    Log::warning('Push ke satu perangkat gagal', ['kelas' => class_basename($e)]);
                }
            }
        } catch (Throwable $e) {
            // Push tidak pernah boleh menjatuhkan alur yang memicunya.
            Log::warning('Pengiriman push gagal', ['kelas' => class_basename($e)]);
        }
    }
}
