<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class ItemRate extends Model
{
    use LogsActivity;

    protected $fillable = ['item_id', 'financial_year_id', 'rate'];

    protected $casts = ['rate' => 'float'];
}
