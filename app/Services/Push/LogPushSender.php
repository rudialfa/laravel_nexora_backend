<?php

namespace App\Services\Push;

use Illuminate\Support\Facades\Log;

/** Hanya mencatat ke log: untuk pengembangan atau sebelum kredensial Firebase terpasang. */
class LogPushSender implements PushSender
{
    public function send(string $token, string $platform, array $message): string
    {
        Log::info('Push (log): ' . $message['title'], [
            'platform' => $platform,
            'kategori' => $message['data']['category'] ?? null,
            'token'    => substr($token, 0, 6) . '...',
        ]);

        return self::SENT;
    }
}
