<?php

namespace App\Services\Iak;

class CallbackService extends Iak
{
    /** Tanda tangan callback IAK: md5(username + api_key + ref_id). */
    public function isSignatureValid(array $payload): bool
    {
        $refId = $payload['ref_id'] ?? null;
        $sign = $payload['sign'] ?? null;

        if (! is_string($refId) || $refId === '' || ! is_string($sign) || $sign === '') {
            return false;
        }

        return hash_equals($this->sign($refId), $sign);
    }
}