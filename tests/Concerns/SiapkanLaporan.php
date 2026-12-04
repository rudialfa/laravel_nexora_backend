<?php

namespace Tests\Concerns;

use App\Models\CheckoutGroup;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\Voucher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Bantuan bersama untuk tes laporan: toko berzona waktu tertentu dan pesanan dengan tanggal bayar yang diatur. */
trait SiapkanLaporan
{
    use SiapkanSosial;

    /** Waktu tetap (20 November 2026, 10.00 WIB) supaya hitungan "hari ini" stabil. */
    protected function aturLaporan(): void
    {
        $this->aturSosial();
        $this->travelTo(Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
    }

    /** Opsi: zona (zona waktu toko). */
    protected function tokoLaporan(array $o = []): Store
    {
        $t = $this->tokoBaru();

        if (isset($o['zona'])) {
            $t->forceFill(['timezone' => $o['zona']])->save();
        }

        return $t->fresh();
    }

    /** Mengatur stok awal varian pertama produk. */
    protected function stok(Product $p, int $jumlah): void
    {
        if ($jumlah > 0) {
            $p->variants()->first()->adjustStock($jumlah, 'initial');
        }
    }

    /**
     * Pesanan yang dibayar pada waktu lokal toko ("Y-m-d H:i"), dibuat langsung tanpa melewati transisi status.
     * Opsi: produk, jumlah, harga, komisi, ongkir, status (bawaan completed), belum_bayar.
     */
    protected function jual(Store $toko, string $waktuLokal, array $o = []): Order
    {
        $zona    = in_array((string) $toko->timezone, timezone_identifiers_list(), true) ? $toko->timezone : 'Asia/Jakarta';
        $dibayar = Carbon::parse($waktuLokal, $zona)->setTimezone(config('app.timezone'));
        $pembeli = $this->pembeli()[0];
        $produk  = $o['produk'] ?? $this->produk(['toko' => $toko]);
        $varian  = $produk->variants()->first();
        $jumlah  = $o['jumlah'] ?? 1;
        $harga   = $o['harga'] ?? 100000;
        $sub     = $jumlah * $harga;
        $ongkir  = $o['ongkir'] ?? 10000;
        $komisi  = $o['komisi'] ?? (int) round($sub * 0.05);
        $belum   = $o['belum_bayar'] ?? false;

        $grup = new CheckoutGroup([
            'user_id'            => $pembeli->id,
            'number'             => CheckoutGroup::generateNumber(),
            'subtotal'           => $sub,
            'shipping_total'     => $ongkir,
            'discount_total'     => 0,
            'service_fee'        => 0,
            'grand_total'        => $sub + $ongkir,
            'payment_expires_at' => now()->addDay(),
        ]);
        $grup->save();

        $order = new Order([
            'checkout_group_id' => $grup->id,
            'user_id'           => $pembeli->id,
            'store_id'          => $toko->id,
            'number'            => Order::generateNumber($grup, 1),
            'shipping_address'  => ['street' => 'Jl. Contoh No. 1'],
            'courier_company'   => 'jne',
            'courier_type'      => 'reg',
            'total_weight_gram' => 200 * $jumlah,
            'subtotal'          => $sub,
            'shipping_cost'     => $ongkir,
            'discount_total'    => 0,
            'grand_total'       => $sub + $ongkir,
            'commission_rate'   => 5,
            'commission_amount' => $komisi,
        ]);
        $order->save();

        $order->forceFill([
            'status'  => $belum ? 'pending_payment' : ($o['status'] ?? 'completed'),
            'paid_at' => $belum ? null : $dibayar,
        ])->save();

        $order->items()->create([
            'product_id'   => $produk->id,
            'variant_id'   => $varian->id,
            'product_name' => $produk->name,
            'variant_name' => 'Default',
            'price'        => $harga,
            'unit_price'   => $harga,
            'quantity'     => $jumlah,
            'subtotal'     => $sub,
            'weight_gram'  => 200,
        ]);

        return $order->fresh();
    }

    /** Voucher milik toko yang dipakai pada pesanan ini. */
    protected function voucherToko(Order $o, int $diskon): void
    {
        $v = new Voucher;
        $v->forceFill([
            'store_id'       => $o->store_id,
            'code'           => 'VT' . strtoupper(Str::random(8)),
            'name'           => 'Voucher toko',
            'discount_type'  => 'fixed',
            'discount_value' => $diskon,
            'min_purchase'   => 0,
            'per_user_limit' => 5,
            'is_active'      => true,
        ])->save();

        $v->fresh()->redeem($o->buyer, $o->checkoutGroup, (int) $o->subtotal);
    }
}
