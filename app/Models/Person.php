<?php

namespace App\Models;

use App\Models\Concerns\HasLocalName;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class Person extends Model
{
    use HasLocalName, LogsActivity;

    use Concerns\HasPhotos;

    protected $table = 'people';

    protected $fillable = ['name_en', 'name_hi', 'mobile', 'designation', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
