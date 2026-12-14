<?php

namespace App\Services\Iak;

use InvalidArgumentException;
use RuntimeException;

class CheckStatusService extends Iak
{
    public function check(string $refId): array
    {
        $refId = trim($refId);

        if ($refId === '') {
            throw new InvalidArgumentException('Ref ID wajib diisi.');
        }

        $json = $this->http()->post($this->prepaidUrl() . '/api/check-status', [
            'ref_id' => $refId,
            'username' => $this->username,
            'sign' => $this->sign($refId),
        ])->throw()->json();

        if (! is_array($json)) {
            throw new RuntimeException('Respons cek status IAK tidak valid.');
        }

        return $json;
    }
}