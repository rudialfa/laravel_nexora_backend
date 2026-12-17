<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PpobOrder extends Model
{
    use HasUuids;

    public const STATUS_PENDING_PAYMENT = 'pending_payment';
    public const STATUS_PAID            = 'paid';
    public const STATUS_PROCESSING      = 'processing';
    public const STATUS_SUCCESS         = 'success';
    public const STATUS_FAILED          = 'failed';
    public const STATUS_EXPIRED         = 'expired';
    public const STATUS_CANCELLED       = 'cancelled';

    public const REFUND_NONE      = 'none';
    public const REFUND_PENDING   = 'pending';
    public const REFUND_COMPLETED = 'completed';
    public const REFUND_FAILED    = 'failed';

    /** Semua kolom diisi server lewat forceFill, tidak ada yang dari input pengguna. */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'base_price'         => 'integer',
            'price'              => 'integer',
            'service_fee'        => 'integer',
            'gross_amount'       => 'integer',
            'refund_amount'      => 'integer',
            'payment_details'    => 'array',
            'iak_response'       => 'array',
            'bill_detail'        => 'array',
            'payment_expires_at' => 'datetime',
            'paid_at'            => 'datetime',
            'topup_attempted_at' => 'datetime',
            'last_checked_at'    => 'datetime',
            'completed_at'       => 'datetime',
            'refunded_at'        => 'datetime',
        ];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(PpobProduct::class, 'ppob_product_id');
    }
}