<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreStaff extends Model
{
    /** Izin yang boleh diberikan pemilik kepada staf. */
    public const PERMISSIONS = ['products.manage', 'orders.manage', 'chat.reply', 'vouchers.manage', 'reports.view'];

    protected $table = 'store_staff';

    protected $fillable = [
        'store_id',
        'user_id',
        'permissions',
        'status',
        'invited_by',
    ];

    protected function casts(): array
    {
        return [
            'permissions' => 'array',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}
