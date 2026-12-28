<?php

namespace App\Models\Concerns;

/** Gives a model a "name" in the language the user has switched to. */
trait HasLocalName
{
    public function getNameAttribute(): string
    {
        return app()->getLocale() === 'hi' && $this->name_hi ? $this->name_hi : (string) $this->name_en;
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }
}
