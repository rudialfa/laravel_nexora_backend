<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PpobPascaProduct extends Model
{
    protected $table = 'ppob_pasca_products';

    protected $guarded = [];

    protected $casts = [
        'admin_fee' => 'integer',
        'commission' => 'integer',
        'synced_at' => 'datetime',
    ];
}
