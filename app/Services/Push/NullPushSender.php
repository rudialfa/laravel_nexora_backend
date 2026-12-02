<?php

namespace App\Services\Push;

class NullPushSender implements PushSender
{
    public function send(string $token, string $platform, array $message): string
    {
        return self::SENT;
    }
}
