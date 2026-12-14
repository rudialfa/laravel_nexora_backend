<?php

namespace App\Services\Iak;

use InvalidArgumentException;
use RuntimeException;

class TopUpService extends Iak
{
    /** ref_id harus unik dan sama dengan nomor pesanan internal. */
    public function topUp(string $customerId, string $productCode, string $refId): array
    {
        $customerId = trim($customerId);
        $productCode = trim($productCode);
        $refId = trim($refId);

        if ($customerId === '' || $productCode === '' || $refId === '') {
            throw new InvalidArgumentException('Customer ID, kode produk, dan ref ID wajib diisi.');
        }

        $json = $this->http()->post($this->prepaidUrl() . '/api/top-up', [
            'customer_id' => $customerId,
            'product_code' => $productCode,
            'ref_id' => $refId,
            'username' => $this->username,
            'sign' => $this->sign($refId),
        ])->throw()->json();

        if (! is_array($json)) {
            throw new RuntimeException('Respons top-up IAK tidak valid.');
        }

        return $json;
    }
}