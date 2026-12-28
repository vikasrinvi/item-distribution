<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ImportBatch extends Model
{
    protected $guarded = [];

    protected $casts = ['options' => 'array', 'confirmed_at' => 'datetime'];

    public function rows()
    {
        return $this->hasMany(ImportRow::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
