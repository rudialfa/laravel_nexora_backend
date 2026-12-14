<?php

namespace App\Services\Iak;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class Iak
{
    protected string $username;

    protected string $apiKey;

    protected bool $isProduction;

    public function __construct()
    {
        $this->username = (string) config('iak.username');
        $this->isProduction = (bool) config('iak.is_production');
        $this->apiKey = (string) ($this->isProduction
            ? config('iak.api_key.prod')
            : config('iak.api_key.dev'));

        if ($this->username === '' || $this->apiKey === '') {
            throw new RuntimeException('IAK belum dikonfigurasi (IAK_USERNAME dan IAK_API_KEY_*).');
        }
    }

    protected function prepaidUrl(): string
    {
        return (string) ($this->isProduction
            ? config('iak.prepaid_url.prod')
            : config('iak.prepaid_url.dev'));
    }

    protected function postpaidUrl(): string
    {
        return (string) ($this->isProduction
            ? config('iak.postpaid_url.prod')
            : config('iak.postpaid_url.dev'));
    }

    /** md5(username + api_key + tambahan): tambahan = bl, pl, ref_id, atau customer_id. */
    protected function sign(string $additional): string
    {
        return md5($this->username . $this->apiKey . $additional);
    }

    protected function http(): PendingRequest
    {
        return Http::asJson()->acceptJson()->timeout(30);
    }
}