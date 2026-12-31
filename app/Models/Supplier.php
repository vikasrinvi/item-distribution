<?php

namespace App\Models;

use App\Models\Concerns\HasLocalName;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    use HasLocalName, LogsActivity;

    use Concerns\HasPhotos;

    protected $table = 'suppliers';

    protected $fillable = ['name_en', 'name_hi', 'contact', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
