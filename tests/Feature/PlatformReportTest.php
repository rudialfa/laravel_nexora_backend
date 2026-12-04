<?php

namespace Tests\Feature;

use App\Models\CheckoutGroup;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\SiapkanTransaksiAdmin;
use Tests\TestCase;

class PlatformReportTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanTransaksiAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aturSengketa();
    }

    /**
     * Satu pesanan selesai, satu salinan yang batal setelah dibayar.
     * Waktu dibekukan pada 15 Maret 2026 18:30 UTC, yaitu 16 Maret 01:30 WIB,
     * supaya terbukti hari laporan mengikuti zona Asia/Jakarta, bukan UTC.
     *
     * @return array{0: string, 1: Order, 2: int}
     */
    private function siapkanData(): array
    {
        $this->travelTo(Carbon::parse('2026-03-15 18:30:00', 'UTC'));

        [, $token] = $this->adminBaru();
        [$pembeli] = $this->pembeli();

        $o = $this->sampaikan($this->pesananDibayar($pembeli));
        $o->transitionTo(Order::STATUS_COMPLETED, Order::ACTOR_BUYER);
        $o = $o->fresh();

        $this->salinPesanan($o, Order::STATUS_CANCELLED);

        $biaya = (int) CheckoutGroup::query()->findOrFail($o->checkout_group_id)->service_fee;

        return [$token, $o, $biaya];
    }

    public function test_laporan_harian_zona_jakarta(): void
    {
        [$token, $o, $biaya] = $this->siapkanData();

        $r = $this->panggil('GET', '/api/v1/admin/reports/platform', ['from' => '2026-03-01', 'to' => '2026-03-31'], $token);

        $r->assertOk()
            ->assertJsonPath('data.range.timezone', 'Asia/Jakarta')
            ->assertJsonPath('data.range.group_by', 'day')
            ->assertJsonPath('data.totals.orders_paid', 1)
            ->assertJsonPath('data.totals.gmv', (int) $o->grand_total)
            ->assertJsonPath('data.totals.average_order_value', (int) $o->grand_total)
            ->assertJsonPath('data.totals.orders_completed', 1)
            ->assertJsonPath('data.totals.commission', 10000)
            ->assertJsonPath('data.totals.service_fee', $biaya)
            ->assertJsonPath('data.totals.platform_revenue', 10000 + $biaya)
            ->assertJsonPath('data.totals.cancelled_after_payment.orders', 1)
            ->assertJsonPath('data.totals.cancelled_after_payment.amount', (int) $o->grand_total)
            ->assertJsonPath('data.totals.new_users', User::query()->count())
            ->assertJsonPath('data.orders_by_status.completed', 1)
            ->assertJsonPath('data.orders_by_status.cancelled', 1)
            ->assertJsonPath('data.orders_by_status.paid', 0)
            ->assertJsonPath('data.backlog.refunds_pending.count', 0);

        $seri = collect($r->json('data.series'));
        $this->assertCount(31, $seri);

        $hari = $seri->firstWhere('period', '2026-03-16');
        $this->assertSame(1, $hari['orders']);
        $this->assertSame((int) $o->grand_total, $hari['gmv']);
        $this->assertSame(10000, $hari['commission']);
        $this->assertSame($biaya, $hari['service_fee']);
        $this->assertSame(User::query()->count(), $hari['new_users']);

        $sebelumnya = $seri->firstWhere('period', '2026-03-15');
        $this->assertSame(0, $sebelumnya['orders']);
        $this->assertSame(0, $sebelumnya['gmv']);
        $this->assertSame(0, $sebelumnya['commission']);
    }

    public function test_laporan_bulanan(): void
    {
        [$token, $o] = $this->siapkanData();

        $r = $this->panggil('GET', '/api/v1/admin/reports/platform', ['from' => '2026-03-01', 'to' => '2026-03-31', 'group_by' => 'month'], $token);

        $r->assertOk()->assertJsonPath('data.range.group_by', 'month');

        $seri = $r->json('data.series');
        $this->assertCount(1, $seri);
        $this->assertSame('2026-03', $seri[0]['period']);
        $this->assertSame(1, $seri[0]['orders']);
        $this->assertSame((int) $o->grand_total, $seri[0]['gmv']);
        $this->assertSame(10000, $seri[0]['commission']);
    }

    public function test_rentang_tidak_valid(): void
    {
        [, $token] = $this->adminBaru();
        $uri       = '/api/v1/admin/reports/platform';

        $this->panggil('GET', $uri, ['from' => '2026-03-31', 'to' => '2026-03-01'], $token)
            ->assertStatus(422)->assertJsonValidationErrors('to');

        $this->panggil('GET', $uri, ['from' => '2025-01-01', 'to' => '2026-03-31'], $token)
            ->assertStatus(422)->assertJsonValidationErrors('to');

        $this->panggil('GET', $uri, ['from' => '15-03-2026'], $token)
            ->assertStatus(422)->assertJsonValidationErrors('from');

        $this->panggil('GET', $uri, ['group_by' => 'year'], $token)
            ->assertStatus(422)->assertJsonValidationErrors('group_by');
    }

    public function test_batas_baris(): void
    {
        [$token] = $this->siapkanData();

        config(['reports.max_rows' => 1]);

        $this->panggil('GET', '/api/v1/admin/reports/platform', ['from' => '2026-03-01', 'to' => '2026-03-31'], $token)
            ->assertStatus(422)->assertJsonValidationErrors('from');
    }

    public function test_rentang_bawaan_30_hari_terakhir(): void
    {
        [$token] = $this->siapkanData();

        $r = $this->panggil('GET', '/api/v1/admin/reports/platform', [], $token);

        $r->assertOk()
            ->assertJsonPath('data.range.to', '2026-03-16')
            ->assertJsonPath('data.totals.orders_paid', 1);

        $this->assertCount(30, $r->json('data.series'));
    }

    public function test_hanya_admin(): void
    {
        [, $tokenPembeli] = $this->pembeli();
        [, $tokenPenjual] = $this->penggunaPeran('seller');

        foreach ([null, $tokenPembeli, $tokenPenjual] as $token) {
            $this->panggil('GET', '/api/v1/admin/reports/platform', [], $token)
                ->assertStatus($token === null ? 401 : 403);
        }
    }
}
