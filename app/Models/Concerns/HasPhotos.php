<?php

namespace App\Models\Concerns;

use App\Models\Photo;

trait HasPhotos
{
    public function photos()
    {
        return $this->hasMany(Photo::class, 'owner_id')->where('owner_type', Photo::typeOf($this))->orderBy('id');
    }
}
