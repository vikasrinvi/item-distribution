<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    /** Switched off during bulk imports, which write one summary entry instead. */
    public static bool $enabled = true;

    protected $table = 'activity_log';

    protected $guarded = [];

    protected $casts = ['changes' => 'array', 'created_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function record(string $action, ?Model $on = null, array $changes = []): void
    {
        if (! self::$enabled) {
            return;
        }
        self::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'record_type' => $on ? class_basename($on) : null,
            'record_id' => $on?->getKey(),
            'changes' => $changes ?: null,
        ]);
    }
}
