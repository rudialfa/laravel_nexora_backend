<?php

namespace App\Services\Iak;

use RuntimeException;

class PriceListService extends Iak
{
    public function getAll(string $status = 'all'): array
    {
        $json = $this->http()->post($this->prepaidUrl() . '/api/pricelist', [
            'status' => $status,
            'username' => $this->username,
            'sign' => $this->sign('pl'),
        ])->throw()->json();

        if (! is_array($json)) {
            throw new RuntimeException('Respons daftar harga IAK tidak valid.');
        }

        return $json;
    }
}