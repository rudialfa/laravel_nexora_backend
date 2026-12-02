<?php

namespace App\Support;

use App\Models\Dispute;
use App\Models\ProductQuestion;
use App\Models\ProductReview;
use App\Models\Refund;
use App\Models\StoreReview;
use App\Models\Withdrawal;
use App\Services\NotificationService;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Pengait model yang memicu notifikasi. Setiap pengait dibungkus: kegagalan notifikasi tidak menggagalkan penyimpanan. */
final class NotificationHooks
{
    public static function register(): void
    {
        Dispute::created(fn(Dispute $d) => self::aman(fn(NotificationService $n) => $n->disputeCreated($d)));
        Dispute::updated(fn(Dispute $d) => self::aman(fn(NotificationService $n) => $n->disputeUpdated($d)));

        Refund::updated(fn(Refund $r) => self::aman(fn(NotificationService $n) => $n->refundUpdated($r)));
        Withdrawal::updated(fn(Withdrawal $w) => self::aman(fn(NotificationService $n) => $n->withdrawalUpdated($w)));

        ProductReview::created(fn(ProductReview $r) => self::aman(fn(NotificationService $n) => $n->reviewCreated($r)));
        ProductReview::updated(fn(ProductReview $r) => self::aman(fn(NotificationService $n) => $n->reviewUpdated($r)));
        StoreReview::created(fn(StoreReview $r) => self::aman(fn(NotificationService $n) => $n->storeReviewCreated($r)));

        ProductQuestion::created(fn(ProductQuestion $q) => self::aman(fn(NotificationService $n) => $n->questionCreated($q)));
        ProductQuestion::updated(fn(ProductQuestion $q) => self::aman(fn(NotificationService $n) => $n->questionUpdated($q)));
    }

    private static function aman(callable $aksi): void
    {
        try {
            $aksi(app(NotificationService::class));
        } catch (Throwable $e) {
            Log::warning('Notifikasi gagal', ['kelas' => class_basename($e)]);
        }
    }
}
