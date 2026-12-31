<?php

namespace App\Models;

use App\Models\Concerns\HasLocalName;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class Destination extends Model
{
    use HasLocalName, LogsActivity;

    use Concerns\HasPhotos;

    public const TYPES = ['office', 'town', 'temple', 'institution', 'other'];

    protected $table = 'destinations';

    protected $fillable = ['name_en', 'name_hi', 'type', 'district', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
