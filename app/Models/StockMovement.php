<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The stock ledger. Rows are only ever added: a cancelled or corrected entry gets a reversing row. */
class StockMovement extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['moved_on' => 'date:Y-m-d', 'quantity' => 'float', 'is_reversal' => 'boolean'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Stock movements cannot be edited.'));
        static::deleting(fn () => throw new \LogicException('Stock movements cannot be deleted.'));
    }

    public function item()
    {
        return $this->belongsTo(Item::class);
    }
}
