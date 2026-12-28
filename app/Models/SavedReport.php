<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SavedReport extends Model
{
    protected $fillable = ['user_id', 'name', 'is_shared', 'config'];

    protected $casts = ['config' => 'array', 'is_shared' => 'boolean'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function scopeVisibleTo($q, User $u)
    {
        return $q->where(fn ($q) => $q->where('user_id', $u->id)->orWhere('is_shared', true));
    }
}
