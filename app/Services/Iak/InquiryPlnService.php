<?php

namespace App\Services\Iak;

use RuntimeException;

class InquiryPlnService extends Iak
{
    public function inquiry(string $customerId): array
    {
        $customerId = trim($customerId);

        $json = $this->http()->post($this->prepaidUrl() . '/api/inquiry-pln', [
            'customer_id' => $customerId,
            'username' => $this->username,
            'sign' => $this->sign($customerId),
        ])->throw()->json();

        if (! is_array($json)) {
            throw new RuntimeException('Respons inquiry PLN IAK tidak valid.');
        }

        return $json;
    }
}