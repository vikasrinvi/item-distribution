<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The price of one item from a date to a date; without a last date it goes on. Written only by App\Services\Prices. */
class ItemPrice extends Model
{
    protected $guarded = [];

    protected $casts = ['rate' => 'float', 'from_date' => 'date:Y-m-d', 'to_date' => 'date:Y-m-d'];

    public function item()
    {
        return $this->belongsTo(Item::class);
    }
}
