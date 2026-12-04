<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\WebhookLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SiapkanTransaksiAdmin;
use Tests\TestCase;

class AdminPaymentLogTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanTransaksiAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aturSengketa();
    }

    public function test_daftar_pembayaran_dan_filter(): void
    {
        [, $token] = $this->adminBaru();
        [$pembeli] = $this->pembeli();
        $o         = $this->pesananDibayar($pembeli);

        $lunas = Payment::create([
            'checkout_group_id' => $o->checkout_group_id,
            'attempt'           => 9,
            'midtrans_order_id' => 'NXR-UJI-0009',
            'payment_type'      => 'bank_transfer',
            'bank'              => 'bca',
            'gross_amount'      => 211000,
        ]);
        $lunas->forceFill(['status' => Payment::STATUS_PAID, 'paid_at' => now()])->save();

        $lewat = Payment::create([
            'checkout_group_id' => $o->checkout_group_id,
            'attempt'           => 8,
            'midtrans_order_id' => 'NXR-UJI-0008',
            'payment_type'      => 'gopay',
            'gross_amount'      => 211000,
        ]);
        $lewat->forceFill(['status' => Payment::STATUS_EXPIRED])->save();

        $r = $this->panggil('GET', '/api/v1/admin/payments', ['q' => 'NXR-UJI-0009'], $token);
        $r->assertOk()
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.items.0.id', $lunas->uuid)
            ->assertJsonPath('data.items.0.status', 'paid')
            ->assertJsonPath('data.items.0.gross_amount', 211000)
            ->assertJsonPath('data.items.0.checkout.buyer.email', $pembeli->email);

        $gopay = $this->panggil('GET', '/api/v1/admin/payments', ['method' => 'gopay'], $token);
        $gopay->assertOk()->assertJsonPath('data.meta.total', 1)->assertJsonPath('data.items.0.midtrans_order_id', 'NXR-UJI-0008');

        $kedaluwarsa = collect($this->panggil('GET', '/api/v1/admin/payments', ['status' => 'expired'], $token)->json('data.items'))->pluck('midtrans_order_id');
        $this->assertTrue($kedaluwarsa->contains('NXR-UJI-0008'));
        $this->assertFalse($kedaluwarsa->contains('NXR-UJI-0009'));

        $this->panggil('GET', '/api/v1/admin/payments', ['status' => 'ngawur'], $token)
            ->assertStatus(422)->assertJsonValidationErrors('status');
    }

    public function test_daftar_log_webhook_dan_filter(): void
    {
        [, $token] = $this->adminBaru();

        WebhookLog::create([
            'provider' => 'midtrans',
            'event' => 'notification',
            'external_id' => 'UJI39B-A',
            'payload' => ['order_id' => 'UJI39B-A', 'signature_key' => 'rahasia-uji', 'status_code' => '200'],
            'is_valid' => false,
            'processing_status' => 'failed',
            'error' => 'Signature tidak valid.',
            'ip_address' => '203.0.113.9',
        ]);
        WebhookLog::create([
            'provider' => 'midtrans',
            'event' => 'notification',
            'external_id' => 'UJI39B-B',
            'payload' => ['order_id' => 'UJI39B-B'],
            'is_valid' => true,
            'processing_status' => 'processed',
        ]);
        WebhookLog::create([
            'provider' => 'biteship',
            'event' => 'order.status',
            'external_id' => 'UJI39B-C',
            'payload' => ['order_id' => 'UJI39B-C'],
            'is_valid' => true,
            'processing_status' => 'ignored',
        ]);

        $uri = '/api/v1/admin/webhook-logs';

        $semua = $this->panggil('GET', $uri, ['q' => 'UJI39B-'], $token);
        $semua->assertOk()->assertJsonPath('data.meta.total', 3);
        $this->assertArrayNotHasKey('payload', $semua->json('data.items.0'));

        $this->panggil('GET', $uri, ['q' => 'UJI39B-', 'provider' => 'biteship'], $token)
            ->assertOk()->assertJsonPath('data.meta.total', 1)->assertJsonPath('data.items.0.external_id', 'UJI39B-C');

        $this->panggil('GET', $uri, ['q' => 'UJI39B-', 'status' => 'failed'], $token)
            ->assertOk()->assertJsonPath('data.meta.total', 1)->assertJsonPath('data.items.0.external_id', 'UJI39B-A');

        $this->panggil('GET', $uri, ['q' => 'UJI39B-', 'valid' => 0], $token)
            ->assertOk()->assertJsonPath('data.meta.total', 1);

        $this->panggil('GET', $uri, ['q' => 'UJI39B-', 'valid' => 1], $token)
            ->assertOk()->assertJsonPath('data.meta.total', 2);

        $this->panggil('GET', $uri, ['q' => 'UJI39B-', 'needs_attention' => 1], $token)
            ->assertOk()->assertJsonPath('data.meta.total', 1)->assertJsonPath('data.items.0.external_id', 'UJI39B-A');

        $this->panggil('GET', $uri, ['provider' => 'ngawur'], $token)
            ->assertStatus(422)->assertJsonValidationErrors('provider');
    }

    public function test_detail_log_webhook_menyembunyikan_signature(): void
    {
        [, $token] = $this->adminBaru();

        $log = WebhookLog::create([
            'provider' => 'midtrans',
            'event' => 'notification',
            'external_id' => 'UJI39B-D',
            'payload' => ['order_id' => 'UJI39B-D', 'signature_key' => 'rahasia-uji', 'status_code' => '200'],
            'is_valid' => false,
            'processing_status' => 'failed',
            'error' => 'Signature tidak valid.',
        ]);

        $r = $this->panggil('GET', "/api/v1/admin/webhook-logs/{$log->id}", [], $token);

        $r->assertOk()
            ->assertJsonPath('data.external_id', 'UJI39B-D')
            ->assertJsonPath('data.payload.order_id', 'UJI39B-D')
            ->assertJsonPath('data.payload.status_code', '200');

        $this->assertArrayNotHasKey('signature_key', $r->json('data.payload'));
        $this->assertStringNotContainsString('rahasia-uji', $r->getContent());

        $this->panggil('GET', '/api/v1/admin/webhook-logs/999999', [], $token)->assertNotFound();
    }

    public function test_hanya_admin(): void
    {
        [, $tokenPembeli] = $this->pembeli();
        [, $tokenPenjual] = $this->penggunaPeran('seller');

        foreach ([null, $tokenPembeli, $tokenPenjual] as $token) {
            $kode = $token === null ? 401 : 403;

            $this->panggil('GET', '/api/v1/admin/payments', [], $token)->assertStatus($kode);
            $this->panggil('GET', '/api/v1/admin/webhook-logs', [], $token)->assertStatus($kode);
            $this->panggil('GET', '/api/v1/admin/webhook-logs/1', [], $token)->assertStatus($kode);
        }
    }
}
