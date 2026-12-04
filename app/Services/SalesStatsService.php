<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use Illuminate\Support\Facades\DB;

/** Jumlah terjual (products.sold_count): bertambah saat pesanan selesai, berkurang bila yang sudah selesai dikembalikan dananya. */
class SalesStatsService
{
    public function handleStatusChange(OrderStatusHistory $h): void
    {
        if ($h->to_status === Order::STATUS_COMPLETED) {
            $this->sesuaikan((int) $h->order_id, 1);
        } elseif ($h->to_status === Order::STATUS_REFUNDED && $h->from_status === Order::STATUS_COMPLETED) {
            $this->sesuaikan((int) $h->order_id, -1);
        }
    }

    private function sesuaikan(int $orderId, int $arah): void
    {
        $per = OrderItem::query()
            ->where('order_id', $orderId)
            ->selectRaw('product_id, sum(quantity) as total')
            ->groupBy('product_id')
            ->get();

        foreach ($per as $baris) {
            $n = max(0, (int) $baris->total);

            if ($n === 0) {
                continue;
            }

            $produk = DB::table('products')->where('id', $baris->product_id);

            if ($arah > 0) {
                $produk->increment('sold_count', $n);
            } else {
                // Tidak pernah di bawah nol, dan berlaku di MySQL maupun SQLite.
                $produk->update(['sold_count' => DB::raw("CASE WHEN sold_count > {$n} THEN sold_count - {$n} ELSE 0 END")]);
            }
        }
    }
}
