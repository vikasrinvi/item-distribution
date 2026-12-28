<?php

namespace App\Models\Concerns;

use App\Models\ActivityLog;
use Illuminate\Support\Arr;

/** Writes every create and change to the activity log. */
trait LogsActivity
{
    public static bool $logging = true;

    protected static function bootLogsActivity(): void
    {
        $hide = ['password', 'remember_token', 'created_at', 'updated_at'];

        static::created(fn ($m) => ActivityLog::record('created', $m, ['new' => Arr::except($m->getAttributes(), $hide)]));
        static::updated(function ($m) use ($hide) {
            $new = Arr::except($m->getChanges(), $hide);
            if (array_key_exists('password', $m->getChanges())) {
                $new['password'] = '(changed)';
            }
            if ($new) {
                ActivityLog::record('updated', $m, ['old' => Arr::only($m->getOriginal(), array_diff(array_keys($new), ['password'])), 'new' => $new]);
            }
        });
    }
}
