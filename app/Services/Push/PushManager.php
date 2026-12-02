<?php

namespace App\Services\Push;

use Illuminate\Support\Facades\Log;

class PushManager
{
    /** Memilih penyiar dari config. FCM tanpa kredensial yang sah jatuh ke penyiar log. */
    public function driver(): PushSender
    {
        $nama = (string) config('push.driver', 'log');

        if ($nama === 'null') {
            return new NullPushSender;
        }

        if ($nama === 'fcm') {
            $fcm = FcmPushSender::fromPath((string) config('push.fcm.credentials_path'));

            if ($fcm !== null) {
                return $fcm;
            }

            Log::warning('Push FCM dipilih tetapi berkas kredensial tidak ada atau tidak lengkap; memakai penyiar log.');
        }

        return new LogPushSender;
    }
}
