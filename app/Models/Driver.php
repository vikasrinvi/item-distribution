<?php

namespace App\Models;

use App\Models\Concerns\HasLocalName;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class Driver extends Model
{
    use HasLocalName, LogsActivity;

    use Concerns\HasPhotos;

    protected $fillable = ['name_en', 'name_hi', 'mobile', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
