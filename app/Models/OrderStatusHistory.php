<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderStatusHistory extends Model
{
    /** Riwayat tidak pernah diubah, jadi tidak ada updated_at. */
    const UPDATED_AT = null;

    /** Setiap perubahan status pesanan juga menggerakkan dompet toko (dana ditahan, dicairkan, atau dibalik). */
    protected static function booted(): void
    {
        static::created(function (OrderStatusHistory $riwayat) {
            app(\App\Services\FinanceService::class)->handleStatusChange($riwayat);

            try {
                app(\App\Services\SalesStatsService::class)->handleStatusChange($riwayat);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Statistik penjualan gagal', ['kelas' => class_basename($e)]);
            }

            try {
                app(\App\Services\NotificationService::class)->orderStatusChanged($riwayat);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Notifikasi pesanan gagal', ['kelas' => class_basename($e)]);
            }
        });
    }

    protected $fillable = [
        'order_id',
        'from_status',
        'to_status',
        'actor_type',
        'user_id',
        'note',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
