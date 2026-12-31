<?php

namespace App\Models;

use App\Models\Concerns\HasLocalName;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class ItemCategory extends Model
{
    use HasLocalName, LogsActivity;

    use Concerns\HasPhotos;

    public function items()
    {
        return $this->hasMany(Item::class, 'category_id');
    }

    protected $table = 'item_categories';

    protected $fillable = ['name_en', 'name_hi', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
