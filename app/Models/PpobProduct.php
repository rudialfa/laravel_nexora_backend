<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class PpobProduct extends Model
{
    protected $guarded = [];

    protected $casts = [
        'base_price' => 'integer',
        'price' => 'integer',
        'is_visible' => 'boolean',
        'raw_response' => 'array',
        'synced_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            $model->uuid ??= (string) Str::uuid();
        });
    }

    /** Hanya produk aktif, tampil, sudah punya harga jual, dan harga jual di atas modal. */
    public function scopeSellable(Builder $query): Builder
    {
        return $query->where('status', 'active')
            ->where('is_visible', true)
            ->whereNotNull('price')
            ->whereColumn('price', '>', 'base_price');
    }
}