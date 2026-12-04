<?php

namespace App\Services;

use App\Models\CheckoutGroup;
use App\Models\Order;
use App\Models\Refund;
use App\Models\User;
use App\Support\ReportRange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Laporan platform: GMV, pendapatan komisi dan biaya layanan, pengguna baru, pesanan per status. */
class PlatformReportService
{
    private const SEMUA_STATUS = [
        Order::STATUS_PENDING_PAYMENT,
        Order::STATUS_PAID,
        Order::STATUS_PROCESSING,
        Order::STATUS_PACKED,
        Order::STATUS_SHIPPED,
        Order::STATUS_IN_TRANSIT,
        Order::STATUS_DELIVERED,
        Order::STATUS_COMPLETED,
        Order::STATUS_CANCELLED,
        Order::STATUS_REFUNDED,
    ];

    private const BATAL = [Order::STATUS_CANCELLED, Order::STATUS_REFUNDED];

    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function platform(array $filter): array
    {
        $zona  = ReportRange::zona();
        $basis = (string) config('app.timezone');
        $per   = ($filter['group_by'] ?? 'day') === 'month' ? 'month' : 'day';
        $maks  = (int) config('reports.max_rows', 20000);

        $akhirLokal = ! empty($filter['to'])
            ? Carbon::createFromFormat('!Y-m-d', $filter['to'], $zona)
            : Carbon::now($zona)->startOfDay();

        $awalLokal = ! empty($filter['from'])
            ? Carbon::createFromFormat('!Y-m-d', $filter['from'], $zona)
            : $akhirLokal->copy()->subDays(29);

        if ($awalLokal->gt($akhirLokal)) {
            $this->tolak('to', 'Tanggal akhir tidak boleh sebelum tanggal awal.');
        }

        $maksHari = (int) config('reports.max_days', 366);

        if ((int) $awalLokal->diffInDays($akhirLokal) + 1 > $maksHari) {
            $this->tolak('to', "Rentang laporan paling lama {$maksHari} hari.");
        }

        $mulai = $awalLokal->copy()->startOfDay()->setTimezone($basis);
        $akhir = $akhirLokal->copy()->endOfDay()->setTimezone($basis);

        $format = $per === 'month' ? 'Y-m' : 'Y-m-d';
        $kunci  = fn($waktu) => $waktu->copy()->timezone($zona)->format($format);

        // Kerangka deret waktu: setiap hari atau bulan di rentang ada, walau kosong.
        $kosong = ['orders' => 0, 'gmv' => 0, 'commission' => 0, 'service_fee' => 0, 'new_users' => 0];
        $seri   = [];

        if ($per === 'day') {
            for ($d = $awalLokal->copy(); $d->lte($akhirLokal); $d->addDay()) {
                $seri[$d->format('Y-m-d')] = $kosong;
            }
        } else {
            for ($d = $awalLokal->copy()->startOfMonth(); $d->lte($akhirLokal); $d->addMonth()) {
                $seri[$d->format('Y-m')] = $kosong;
            }
        }

        // Pesanan yang dibayar pada rentang ini.
        $dibayar = $this->ambil(
            Order::query()->whereBetween('paid_at', [$mulai, $akhir])->orderBy('id'),
            ['id', 'status', 'grand_total', 'paid_at'],
            $maks
        );

        $aktif = $dibayar->filter(fn($o) => ! in_array($o->status, self::BATAL, true));
        $batal = $dibayar->filter(fn($o) => in_array($o->status, self::BATAL, true));

        foreach ($aktif as $o) {
            $k = $kunci($o->paid_at);

            if (isset($seri[$k])) {
                $seri[$k]['orders']++;
                $seri[$k]['gmv'] += (int) $o->grand_total;
            }
        }

        // Komisi diakui saat pesanan selesai.
        $selesai = $this->ambil(
            Order::query()->where('status', Order::STATUS_COMPLETED)->whereBetween('completed_at', [$mulai, $akhir])->orderBy('id'),
            ['id', 'commission_amount', 'completed_at'],
            $maks
        );

        foreach ($selesai as $o) {
            $k = $kunci($o->completed_at);

            if (isset($seri[$k])) {
                $seri[$k]['commission'] += (int) $o->commission_amount;
            }
        }

        // Biaya layanan: checkout yang dibayar dan masih punya pesanan aktif.
        $grup = $this->ambil(
            CheckoutGroup::query()
                ->whereBetween('paid_at', [$mulai, $akhir])
                ->whereExists(fn($s) => $s->select(DB::raw(1))
                    ->from('orders')
                    ->whereColumn('orders.checkout_group_id', 'checkout_groups.id')
                    ->whereNotIn('orders.status', self::BATAL))
                ->orderBy('id'),
            ['id', 'service_fee', 'paid_at'],
            $maks
        );

        foreach ($grup as $g) {
            $k = $kunci($g->paid_at);

            if (isset($seri[$k])) {
                $seri[$k]['service_fee'] += (int) $g->service_fee;
            }
        }

        // Pengguna baru.
        $pengguna = $this->ambil(
            User::query()->whereBetween('created_at', [$mulai, $akhir])->orderBy('id'),
            ['id', 'created_at'],
            $maks
        );

        foreach ($pengguna as $u) {
            $k = $kunci($u->created_at);

            if (isset($seri[$k])) {
                $seri[$k]['new_users']++;
            }
        }

        // Pesanan dibuat pada rentang ini, per status.
        $hitung = Order::query()
            ->whereBetween('created_at', [$mulai, $akhir])
            ->selectRaw('status, COUNT(*) AS jumlah')
            ->groupBy('status')
            ->pluck('jumlah', 'status');

        $perStatus = [];

        foreach (self::SEMUA_STATUS as $status) {
            $perStatus[$status] = (int) ($hitung[$status] ?? 0);
        }

        $refund = Refund::query()
            ->where('status', Refund::STATUS_PENDING)
            ->selectRaw('COUNT(*) AS jumlah, COALESCE(SUM(amount), 0) AS nilai')
            ->first();

        $jumlahDibayar = $aktif->count();
        $gmv           = (int) $aktif->sum('grand_total');
        $komisi        = (int) $selesai->sum('commission_amount');
        $biayaLayanan  = (int) $grup->sum('service_fee');

        $deret = [];

        foreach ($seri as $periode => $nilai) {
            $deret[] = ['period' => $periode] + $nilai;
        }

        return [
            'range'            => [
                'from'     => $awalLokal->format('Y-m-d'),
                'to'       => $akhirLokal->format('Y-m-d'),
                'group_by' => $per,
                'timezone' => $zona,
            ],
            'totals'           => [
                'orders_paid'             => $jumlahDibayar,
                'gmv'                     => $gmv,
                'average_order_value'     => $jumlahDibayar > 0 ? (int) round($gmv / $jumlahDibayar) : 0,
                'cancelled_after_payment' => [
                    'orders' => $batal->count(),
                    'amount' => (int) $batal->sum('grand_total'),
                ],
                'orders_completed'        => $selesai->count(),
                'commission'              => $komisi,
                'service_fee'             => $biayaLayanan,
                'platform_revenue'        => $komisi + $biayaLayanan,
                'new_users'               => $pengguna->count(),
            ],
            'orders_by_status' => $perStatus,
            'series'           => $deret,
            'backlog'          => [
                'refunds_pending' => [
                    'count'  => (int) ($refund->jumlah ?? 0),
                    'amount' => (int) ($refund->nilai ?? 0),
                ],
            ],
            'notes'            => [
                'gmv'              => 'Total grand_total pesanan yang dibayar pada rentang ini dan belum batal atau refund.',
                'commission'       => 'Komisi dari pesanan yang selesai pada rentang ini.',
                'service_fee'      => 'Biaya layanan dari checkout yang dibayar pada rentang ini dan masih punya pesanan aktif.',
                'orders_by_status' => 'Pesanan yang dibuat pada rentang ini, dikelompokkan menurut status saat ini.',
                'new_users'        => 'Semua akun baru, termasuk penjual dan admin.',
            ],
        ];
    }

    /** @throws ValidationException */
    private function ambil(Builder $query, array $kolom, int $maks): Collection
    {
        $baris = $query->limit($maks + 1)->get($kolom);

        if ($baris->count() > $maks) {
            $this->tolak('from', 'Data pada rentang ini terlalu banyak untuk dihitung. Persempit rentang tanggal.');
        }

        return $baris;
    }

    private function tolak(string $field, string $pesan): never
    {
        throw ValidationException::withMessages([$field => [$pesan]]);
    }
}
