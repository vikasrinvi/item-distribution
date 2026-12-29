<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReceiptLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['receipt_id', 'item_id', 'cartons', 'quantity', 'remark'];

    protected $casts = ['cartons' => 'float', 'quantity' => 'float'];

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function receipt()
    {
        return $this->belongsTo(Receipt::class);
    }
}
