<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Who changed which price, and what it was before. */
class ItemPriceLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['old_rate' => 'float', 'new_rate' => 'float', 'old_from' => 'date:Y-m-d', 'old_to' => 'date:Y-m-d', 'new_from' => 'date:Y-m-d', 'new_to' => 'date:Y-m-d', 'created_at' => 'datetime'];

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
