<?php

namespace App\Models;

use App\Models\Concerns\HasLocalName;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

/** name_en holds the vehicle number. */
class Vehicle extends Model
{
    use HasLocalName, LogsActivity;

    use Concerns\HasPhotos;

    protected $fillable = ['name_en', 'name_hi', 'details', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
