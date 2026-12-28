<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IssueLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['issue_id', 'item_id', 'cartons', 'quantity'];

    protected $casts = ['cartons' => 'float', 'quantity' => 'float'];

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function issue()
    {
        return $this->belongsTo(Issue::class);
    }
}
