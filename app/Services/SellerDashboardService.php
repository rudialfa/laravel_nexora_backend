<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Dispute;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductQuestion;
use App\Models\ProductReview;
use App\Models\Store;
use App\Models\Withdrawal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Ringkasan dashboard seller: penjualan per jendela waktu, hal yang perlu ditindaklanjuti, dan dompet. */
class SellerDashboardService
{
    public function __construct(
        private readonly SellerReportService $laporan,
        private readonly FinanceService $finance,
    ) {}

    /** @return array<string, mixed> */
    public function summary(Store $toko): array
    {
        $tz       = $this->laporan->zona($toko);
        $kini     = now($tz);
        $akhirHari = $kini->copy()->endOfDay();
        $hariIni  = $kini->copy()->startOfDay();
        $kemarin  = $hariIni->copy()->subDay();
        $awal7    = $hariIni->copy()->subDays(6);
        $awalBulan = $kini->copy()->startOfMonth();

        $mulai = $awalBulan;

        foreach ([$kemarin, $awal7] as $kandidat) {
            if ($kandidat->lt($mulai)) {
                $mulai = $kandidat;
            }
        }

        $aktif = $this->laporan->pesananPerkaya($toko, $mulai, $akhirHari)
            ->filter(fn(array $r) => in_array($r['status'], SellerReportService::AKTIF, true));

        $jendela = fn(Carbon $dari, Carbon $sampai): array => $this->ringkas(
            $aktif->filter(fn(array $r) => $r['paid_at']->gte($dari) && $r['paid_at']->lte($sampai))
        );

        $perStatus = Order::query()->where('store_id', $toko->id)->whereNotNull('paid_at')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $produk    = Product::query()->where('store_id', $toko->id)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            'store'     => [
                'name'            => $toko->name,
                'slug'            => $toko->slug,
                'timezone'        => $tz,
                'is_open'         => (bool) $toko->is_open,
                'rating_avg'      => (float) $toko->rating_avg,
                'rating_count'    => (int) $toko->rating_count,
                'followers_count' => (int) $toko->followers_count,
            ],
            'sales'     => [
                'today'       => $jendela($hariIni, $akhirHari),
                'yesterday'   => $jendela($kemarin, $kemarin->copy()->endOfDay()),
                'last_7_days' => $jendela($awal7, $akhirHari),
                'this_month'  => $jendela($awalBulan, $akhirHari),
            ],
            'attention' => [
                'orders_to_process'          => (int) ($perStatus[Order::STATUS_PAID] ?? 0),
                'orders_to_pack'             => (int) ($perStatus[Order::STATUS_PROCESSING] ?? 0),
                'orders_to_ship'             => (int) ($perStatus[Order::STATUS_PACKED] ?? 0),
                'orders_in_delivery'         => (int) (($perStatus[Order::STATUS_SHIPPED] ?? 0) + ($perStatus[Order::STATUS_IN_TRANSIT] ?? 0)),
                'disputes_awaiting_response' => Dispute::query()->where('store_id', $toko->id)->whereIn('status', [Dispute::STATUS_OPEN, Dispute::STATUS_UNDER_REVIEW])->whereNull('seller_decision')->count(),
                'questions_unanswered'       => ProductQuestion::query()->where('status', 'published')->whereNull('answer')
                    ->whereHas('product', fn($p) => $p->withTrashed()->where('store_id', $toko->id))->count(),
                'reviews_unreplied'          => ProductReview::query()->where('status', ProductReview::STATUS_PUBLISHED)->whereNull('seller_reply')
                    ->whereHas('product', fn($p) => $p->withTrashed()->where('store_id', $toko->id))->count(),
                'unread_chats'               => (int) Conversation::query()->where('store_id', $toko->id)->sum('store_unread_count'),
                'low_stock_variants'         => $this->laporan->lowStockCount($toko),
                'pending_withdrawals'        => Withdrawal::query()->where('store_id', $toko->id)->where('status', Withdrawal::STATUS_PENDING)->count(),
            ],
            'wallet'    => $this->finance->summary($toko),
            'products'  => [
                'total'  => (int) $produk->sum(),
                'active' => (int) ($produk[Product::STATUS_ACTIVE] ?? 0),
                'draft'  => (int) ($produk['draft'] ?? 0),
            ],
            'generated_at' => $kini->toIso8601String(),
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $baris
     * @return array{orders: int, gross_sales: int, net_income: int}
     */
    private function ringkas(Collection $baris): array
    {
        return [
            'orders'      => $baris->count(),
            'gross_sales' => (int) $baris->sum('subtotal'),
            'net_income'  => (int) $baris->sum('net'),
        ];
    }
}
