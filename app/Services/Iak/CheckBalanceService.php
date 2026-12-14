<?php

namespace App\Services\Iak;

use RuntimeException;

class CheckBalanceService extends Iak
{
    public function check(): array
    {
        $json = $this->http()->post($this->prepaidUrl() . '/api/check-balance', [
            'username' => $this->username,
            'sign' => $this->sign('bl'),
        ])->throw()->json();

        if (! is_array($json)) {
            throw new RuntimeException('Respons saldo IAK tidak valid.');
        }

        return $json;
    }
}