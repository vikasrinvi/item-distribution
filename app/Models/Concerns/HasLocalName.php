<?php

namespace App\Models\Concerns;

/** Gives a model a "name" in the language the user has switched to. */
trait HasLocalName
{
    public function getNameAttribute(): string
    {
        return app()->getLocale() === 'hi' && $this->name_hi ? $this->name_hi : (string) $this->name_en;
    }

    /** Everything a list can be searched by: both languages and what else is known. */
    public function seek(): string
    {
        return implode(' ', array_filter(array_map(fn ($k) => $this->attributes[$k] ?? '', ['name_en', 'name_hi', 'district', 'designation'])));
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }
}
