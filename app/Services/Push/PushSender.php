<?php

namespace App\Services\Push;

interface PushSender
{
    public const SENT    = 'sent';
    public const INVALID = 'invalid';
    public const FAILED  = 'failed';

    /**
     * @param  array{title: string, body: string, data?: array<string, mixed>, tag?: string}  $message
     * @return string SENT, INVALID (token mati dan harus dihapus), atau FAILED
     */
    public function send(string $token, string $platform, array $message): string;
}
