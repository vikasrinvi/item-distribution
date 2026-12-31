<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class StockCorrection extends Model
{
    use LogsActivity;

    use Concerns\HasPhotos;

    protected $fillable = ['item_id', 'corrected_on', 'system_quantity', 'counted_quantity', 'quantity', 'reason', 'status', 'created_by', 'approved_by'];

    protected $casts = ['corrected_on' => 'date:Y-m-d', 'system_quantity' => 'float', 'counted_quantity' => 'float', 'quantity' => 'float'];

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
