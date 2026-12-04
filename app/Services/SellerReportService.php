<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\Store;
use App\Models\Voucher;
use App\Models\VoucherUsage;
use App\Support\CsvSafe;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Laporan penjualan seller. Tanggal dibaca dalam zona waktu toko. Agregasi dilakukan di PHP dari
 * pesanan yang sudah dibayar, dengan batas jumlah baris agar aman di basis data apa pun.
 */
class SellerReportService
{
    /** Pesanan yang dihitung sebagai penjualan. */
    public const AKTIF = [
        Order::STATUS_PAID,
        Order::STATUS_PROCESSING,
        Order::STATUS_PACKED,
        Order::STATUS_SHIPPED,
        Order::STATUS_IN_TRANSIT,
        Order::STATUS_DELIVERED,
        Order::STATUS_COMPLETED,
    ];

    public const MAKS_HARI  = 92;
    public const MAKS_BULAN = 24;
    public const MAKS_CSV   = 5000;

    // ----------------------------------------------------------------- WAKTU

    /** Zona waktu toko. Nilai yang tidak sah jatuh ke Asia/Jakarta. */
    public function zona(Store $toko): string
    {
        $z = (string) ($toko->timezone ?: 'Asia/Jakarta');

        return in_array($z, timezone_identifiers_list(), true) ? $z : 'Asia/Jakarta';
    }

    /**
     * Awal dan akhir rentang dalam zona waktu toko. Tanpa masukan: 30 hari terakhir.
     *
     * @return array{0: Carbon, 1: Carbon}
     *
     * @throws ValidationException
     */
    public function rentang(Store $toko, ?string $dari, ?string $sampai, string $kelompok = 'day'): array
    {
        $tz    = $this->zona($toko);
        $akhir = filled($sampai) ? Carbon::parse($sampai . ' 00:00:00', $tz)->endOfDay() : now($tz)->endOfDay();
        $awal  = filled($dari) ? Carbon::parse($dari . ' 00:00:00', $tz)->startOfDay() : $akhir->copy()->subDays(29)->startOfDay();

        if ($awal->gt($akhir)) {
            $this->tolak('to', 'Tanggal akhir harus sama dengan atau setelah tanggal mulai.');
        }

        if ($kelompok === 'month') {
            $bulan = ($akhir->year * 12 + $akhir->month) - ($awal->year * 12 + $awal->month) + 1;

            if ($bulan > self::MAKS_BULAN) {
                $this->tolak('to', 'Rentang maksimal ' . self::MAKS_BULAN . ' bulan.');
            }
        } else {
            $hari = intdiv($akhir->copy()->startOfDay()->timestamp - $awal->copy()->startOfDay()->timestamp, 86400) + 1;

            if ($hari > self::MAKS_HARI) {
                $this->tolak('to', 'Rentang maksimal ' . self::MAKS_HARI . ' hari untuk laporan harian. Gunakan group=month untuk rentang yang lebih panjang.');
            }
        }

        return [$awal, $akhir];
    }

    // --------------------------------------------------------------- LAPORAN

    /**
     * Penjualan per hari atau per bulan, total, dan rincian status.
     *
     * @param  array<string, mixed>  $f
     * @return array<string, mixed>
     */
    public function sales(Store $toko, array $f): array
    {
        $kelompok      = ($f['group'] ?? 'day') === 'month' ? 'month' : 'day';
        [$awal, $akhir] = $this->rentang($toko, $f['from'] ?? null, $f['to'] ?? null, $kelompok);
        $baris         = $this->pesananPerkaya($toko, $awal, $akhir);

        $kosong = fn(): array => [
            'orders' => 0,
            'units' => 0,
            'gross_sales' => 0,
            'store_voucher_discount' => 0,
            'commission' => 0,
            'net_income' => 0,
            'shipping_charge' => 0,
            'cancelled' => 0,
            'refunded' => 0,
        ];
        $kunci = fn(Carbon $t): string => $kelompok === 'month' ? $t->format('Y-m') : $t->format('Y-m-d');

        // Kerangka berisi semua periode, termasuk yang tanpa penjualan.
        $seri = [];
        $t    = $kelompok === 'month' ? $awal->copy()->startOfMonth() : $awal->copy()->startOfDay();

        while ($t->lte($akhir)) {
            $seri[$kunci($t)] = ['period' => $kunci($t)] + $kosong();

            $kelompok === 'month' ? $t->addMonthNoOverflow() : $t->addDay();
        }

        $status = array_fill_keys(array_merge(self::AKTIF, [Order::STATUS_CANCELLED, Order::STATUS_REFUNDED]), 0);

        foreach ($baris as $r) {
            $k = $kunci($r['paid_at']);

            if (! isset($seri[$k])) {
                continue;
            }

            $status[$r['status']] = ($status[$r['status']] ?? 0) + 1;

            if (in_array($r['status'], self::AKTIF, true)) {
                $seri[$k]['orders']++;
                $seri[$k]['units']                  += $r['units'];
                $seri[$k]['gross_sales']            += $r['subtotal'];
                $seri[$k]['store_voucher_discount'] += $r['discount'];
                $seri[$k]['commission']             += $r['commission'];
                $seri[$k]['net_income']             += $r['net'];
                $seri[$k]['shipping_charge']        += $r['shipping_charge'];
            } elseif ($r['status'] === Order::STATUS_CANCELLED) {
                $seri[$k]['cancelled']++;
            } elseif ($r['status'] === Order::STATUS_REFUNDED) {
                $seri[$k]['refunded']++;
            }
        }

        $total = $kosong();

        foreach ($seri as $b) {
            foreach (array_keys($total) as $kolom) {
                $total[$kolom] += $b[$kolom];
            }
        }

        $total['average_order_value'] = $total['orders'] > 0 ? (int) round($total['gross_sales'] / $total['orders']) : 0;

        return [
            'period'           => ['from' => $awal->format('Y-m-d'), 'to' => $akhir->format('Y-m-d'), 'group' => $kelompok, 'timezone' => $this->zona($toko)],
            'totals'           => $total,
            'status_breakdown' => $status,
            'series'           => array_values($seri),
        ];
    }

    /**
     * Produk terlaris pada rentang tanggal (hanya pesanan aktif).
     *
     * @param  array<string, mixed>  $f
     * @return array{items: array<int, array<string, mixed>>, meta: array<string, mixed>}
     */
    public function products(Store $toko, array $f): array
    {
        [$awal, $akhir] = $this->rentang($toko, $f['from'] ?? null, $f['to'] ?? null, 'month');

        $aktif = $this->ambilPesanan($toko, $awal, $akhir)->filter(fn(Order $o) => in_array($o->status, self::AKTIF, true));
        $agg   = [];

        foreach ($aktif->pluck('id')->chunk(500) as $c) {
            OrderItem::query()
                ->whereIn('order_id', $c->all())
                ->selectRaw('product_id, sum(quantity) as units, sum(subtotal) as revenue, count(distinct order_id) as orders')
                ->groupBy('product_id')
                ->get()
                ->each(function ($r) use (&$agg) {
                    $id = (int) $r->product_id;
                    $a  = $agg[$id] ?? ['product_id' => $id, 'units' => 0, 'revenue' => 0, 'orders' => 0];

                    $agg[$id] = [
                        'product_id' => $id,
                        'units'      => $a['units'] + (int) $r->units,
                        'revenue'    => $a['revenue'] + (int) $r->revenue,
                        'orders'     => $a['orders'] + (int) $r->orders,
                    ];
                });
        }

        $urut   = ($f['sort'] ?? 'units') === 'revenue' ? 'revenue' : 'units';
        $daftar = array_values($agg);

        usort($daftar, fn(array $x, array $y) => [$y[$urut], $y['revenue'], $y['units'], $x['product_id']] <=> [$x[$urut], $x['revenue'], $x['units'], $y['product_id']]);

        $atas  = array_slice($daftar, 0, (int) ($f['limit'] ?? 10));
        $produk = Product::withTrashed()->whereIn('id', array_column($atas, 'product_id'))->get()->keyBy('id');

        return [
            'items' => array_map(fn(array $a) => [
                'product' => ['id' => $produk->get($a['product_id'])?->uuid, 'name' => $produk->get($a['product_id'])?->name, 'slug' => $produk->get($a['product_id'])?->slug],
                'units'   => $a['units'],
                'revenue' => $a['revenue'],
                'orders'  => $a['orders'],
            ], $atas),
            'meta'  => ['period' => ['from' => $awal->format('Y-m-d'), 'to' => $akhir->format('Y-m-d'), 'timezone' => $this->zona($toko)], 'sort' => $urut],
        ];
    }

    /**
     * Tabel penghasilan per pesanan yang sudah dibayar, terbaru lebih dulu.
     *
     * @param  array<string, mixed>  $f
     * @return array{items: array<int, array<string, mixed>>, meta: array<string, mixed>}
     */
    public function orders(Store $toko, array $f): array
    {
        [$awal, $akhir] = $this->rentang($toko, $f['from'] ?? null, $f['to'] ?? null, 'month');

        $hal = $this->kueri($toko, $awal, $akhir, $f['status'] ?? null)
            ->orderByDesc('paid_at')->orderByDesc('id')
            ->paginate((int) ($f['per_page'] ?? 15), ['*'], 'page', (int) ($f['page'] ?? 1));

        $baris = $this->perkaya($toko, $hal->getCollection());

        return [
            'items' => $baris->map(fn(array $r) => [
                'id'                     => $r['uuid'],
                'number'                 => $r['number'],
                'status'                 => $r['status'],
                'paid_at'                => $r['paid_at']->toIso8601String(),
                'units'                  => $r['units'],
                'subtotal'               => $r['subtotal'],
                'store_voucher_discount' => $r['discount'],
                'commission'             => $r['commission'],
                'net_income'             => $r['net'],
                'shipping_charge'        => $r['shipping_charge'],
            ])->values()->all(),
            'meta'  => [
                'current_page' => $hal->currentPage(),
                'per_page'     => $hal->perPage(),
                'total'        => $hal->total(),
                'last_page'    => $hal->lastPage(),
                'period'       => ['from' => $awal->format('Y-m-d'), 'to' => $akhir->format('Y-m-d'), 'timezone' => $this->zona($toko)],
            ],
        ];
    }

    /**
     * Berkas CSV penghasilan per pesanan, urut dari yang terlama. Paling banyak 5.000 baris.
     *
     * @param  array<string, mixed>  $f
     *
     * @throws ValidationException
     */
    public function exportCsv(Store $toko, array $f): StreamedResponse
    {
        [$awal, $akhir] = $this->rentang($toko, $f['from'] ?? null, $f['to'] ?? null, 'month');

        $baris = $this->kueri($toko, $awal, $akhir, $f['status'] ?? null)
            ->orderBy('paid_at')->orderBy('id')
            ->limit(self::MAKS_CSV + 1)
            ->get();

        if ($baris->count() > self::MAKS_CSV) {
            $this->tolak('from', 'Jumlah pesanan melebihi ' . number_format(self::MAKS_CSV, 0, ',', '.') . ' baris untuk satu berkas. Persempit rentang tanggal.');
        }

        $data = $this->perkaya($toko, $baris);
        $nama = 'penjualan-' . $awal->format('Ymd') . '-' . $akhir->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($data) {
            $f = fopen('php://output', 'w');

            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, ['Nomor Pesanan', 'Tanggal Bayar', 'Status', 'Jumlah Barang', 'Subtotal', 'Diskon Voucher Toko', 'Komisi', 'Penghasilan Bersih', 'Selisih Ongkir Ditanggung'], ',', '"', '\\');

            foreach ($data as $r) {
                fputcsv($f, array_map([CsvSafe::class, 'cell'], [
                    $r['number'],
                    $r['paid_at']->format('Y-m-d H:i:s'),
                    $r['status'],
                    $r['units'],
                    $r['subtotal'],
                    $r['discount'],
                    $r['commission'],
                    $r['net'],
                    $r['shipping_charge'],
                ]), ',', '"', '\\');
            }

            fclose($f);
        }, $nama, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Varian aktif dari produk tayang yang stoknya sama dengan atau di bawah batas.
     *
     * @param  array<string, mixed>  $f
     * @return array{items: array<int, array<string, mixed>>, meta: array<string, int>}
     */
    public function lowStock(Store $toko, array $f): array
    {
        $ambang = (int) ($f['threshold'] ?? 5);

        $hal = $this->stokMenipis($toko, $ambang)
            ->with('product')
            ->orderBy('stock')->orderBy('id')
            ->paginate((int) ($f['per_page'] ?? 15), ['*'], 'page', (int) ($f['page'] ?? 1));

        return [
            'items' => $hal->getCollection()->map(fn(ProductVariant $v) => [
                'id'      => $v->uuid,
                'name'    => $v->name,
                'sku'     => $v->sku,
                'stock'   => (int) $v->stock,
                'product' => ['id' => $v->product?->uuid, 'name' => $v->product?->name, 'slug' => $v->product?->slug],
            ])->values()->all(),
            'meta'  => [
                'current_page' => $hal->currentPage(),
                'per_page'     => $hal->perPage(),
                'total'        => $hal->total(),
                'last_page'    => $hal->lastPage(),
                'threshold'    => $ambang,
            ],
        ];
    }

    public function lowStockCount(Store $toko, int $ambang = 5): int
    {
        return $this->stokMenipis($toko, $ambang)->count();
    }

    // ------------------------------------------------------------- DATA DASAR

    /** @return Collection<int, Order> pesanan terbayar pada rentang, urut menurut waktu bayar */
    public function ambilPesanan(Store $toko, Carbon $awal, Carbon $akhir): Collection
    {
        $maks  = max(1, (int) config('reports.max_rows', 20000));
        $baris = $this->kueri($toko, $awal, $akhir)->orderBy('paid_at')->orderBy('id')->limit($maks + 1)->get();

        if ($baris->count() > $maks) {
            $this->tolak('from', 'Jumlah pesanan pada rentang ini terlalu banyak. Persempit rentang tanggal.');
        }

        return $baris;
    }

    /**
     * Pesanan terbayar pada rentang, lengkap dengan voucher toko, komisi, penghasilan bersih, dan selisih ongkir.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function pesananPerkaya(Store $toko, Carbon $awal, Carbon $akhir): Collection
    {
        return $this->perkaya($toko, $this->ambilPesanan($toko, $awal, $akhir));
    }

    /**
     * Penghasilan bersih = subtotal − voucher toko − komisi (sama dengan rumus dompet). Selisih ongkir
     * hanya dihitung untuk pesanan selesai, yaitu kelebihan di atas batas yang ditanggung platform.
     *
     * @param  Collection<int, Order>  $pesanan
     * @return Collection<int, array<string, mixed>>
     */
    public function perkaya(Store $toko, Collection $pesanan): Collection
    {
        if ($pesanan->isEmpty()) {
            return collect();
        }

        $tz     = $this->zona($toko);
        $batas  = max(0, (int) Setting::getValue('shipping.platform_absorb_limit', 5000));
        $diskon = [];
        $unit   = [];
        $harga  = [];

        foreach ($pesanan->pluck('checkout_group_id')->unique()->values()->chunk(500) as $c) {
            VoucherUsage::query()
                ->whereIn('checkout_group_id', $c->all())
                ->whereIn('status', [VoucherUsage::STATUS_RESERVED, VoucherUsage::STATUS_USED])
                ->whereIn('voucher_id', Voucher::withTrashed()->where('store_id', $toko->id)->select('id'))
                ->selectRaw('checkout_group_id, sum(discount_amount) as total')
                ->groupBy('checkout_group_id')
                ->get()
                ->each(function ($r) use (&$diskon) {
                    $diskon[(int) $r->checkout_group_id] = (int) $r->total;
                });
        }

        foreach ($pesanan->pluck('id')->chunk(500) as $c) {
            OrderItem::query()
                ->whereIn('order_id', $c->all())
                ->selectRaw('order_id, sum(quantity) as total')
                ->groupBy('order_id')
                ->get()
                ->each(function ($r) use (&$unit) {
                    $unit[(int) $r->order_id] = (int) $r->total;
                });

            Shipment::query()
                ->whereIn('order_id', $c->all())
                ->whereNotNull('courier_price')
                ->get(['order_id', 'courier_price'])
                ->each(function ($r) use (&$harga) {
                    $harga[(int) $r->order_id] = (int) $r->courier_price;
                });
        }

        return $pesanan->map(function (Order $o) use ($tz, $batas, $diskon, $unit, $harga) {
            $d = $diskon[(int) $o->checkout_group_id] ?? 0;

            return [
                'id'              => (int) $o->id,
                'uuid'            => $o->uuid,
                'number'          => $o->number,
                'status'          => $o->status,
                'paid_at'         => Carbon::parse($o->paid_at)->setTimezone($tz),
                'units'           => $unit[(int) $o->id] ?? 0,
                'subtotal'        => (int) $o->subtotal,
                'discount'        => $d,
                'commission'      => (int) $o->commission_amount,
                'net'             => max(0, (int) $o->subtotal - $d - (int) $o->commission_amount),
                'shipping_charge' => $o->status === Order::STATUS_COMPLETED && isset($harga[(int) $o->id])
                    ? max(0, $harga[(int) $o->id] - (int) $o->shipping_cost - $batas)
                    : 0,
            ];
        })->values();
    }

    // ---------------------------------------------------------------- PRIVAT

    private function kueri(Store $toko, Carbon $awal, Carbon $akhir, ?string $status = null)
    {
        $app = (string) config('app.timezone');

        return Order::query()
            ->select(['id', 'uuid', 'checkout_group_id', 'number', 'status', 'paid_at', 'subtotal', 'shipping_cost', 'commission_amount'])
            ->where('store_id', $toko->id)
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$awal->copy()->setTimezone($app), $akhir->copy()->setTimezone($app)])
            ->when(filled($status), fn($q) => $q->where('status', $status));
    }

    private function stokMenipis(Store $toko, int $ambang)
    {
        return ProductVariant::query()
            ->where('is_active', true)
            ->where('stock', '<=', $ambang)
            ->whereHas('product', fn($p) => $p->where('store_id', $toko->id)->where('status', Product::STATUS_ACTIVE));
    }

    /** @throws ValidationException */
    private function tolak(string $field, string $pesan): never
    {
        throw ValidationException::withMessages([$field => [$pesan]]);
    }
}
