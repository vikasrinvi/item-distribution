<?php

namespace App\Models;

use App\Models\Concerns\HasLocalName;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class Item extends Model
{
    use HasLocalName, LogsActivity;

    /** Only the items the user may see. */
    public function scopeVisibleTo($q, ?User $u)
    {
        $ids = $u?->itemIds();

        return $ids === null ? $q : $q->whereIn('items.id', $ids);
    }

    public const UNITS = ['piece', 'sqft'];

    protected $fillable = ['code', 'category_id', 'name_en', 'name_hi', 'unit', 'pack_size', 'mrp', 'is_stock_tracked', 'minimum_stock', 'sort_order', 'is_active'];

    protected $casts = ['is_stock_tracked' => 'boolean', 'is_active' => 'boolean', 'mrp' => 'float', 'minimum_stock' => 'float'];

    public function category()
    {
        return $this->belongsTo(ItemCategory::class, 'category_id');
    }

    public function departments()
    {
        return $this->belongsToMany(Department::class);
    }

    public function prices()
    {
        return $this->hasMany(ItemPrice::class)->orderBy('from_date');
    }

    public function movements()
    {
        return $this->hasMany(StockMovement::class);
    }
}
