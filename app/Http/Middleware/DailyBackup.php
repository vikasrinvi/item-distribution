<?php

namespace App\Http\Middleware;

use App\Services\BackupService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** The first page opened each day makes the day's backup, after the page is sent. No Windows task is needed. */
class DailyBackup
{
    public function handle(Request $request, Closure $next)
    {
        return $next($request);
    }

    public function terminate(Request $request, $response): void
    {
        if (app()->runningUnitTests() || ! $request->user() || ! Cache::add('backup-'.now()->toDateString(), 1, now()->addHour())) {
            return;
        }
        $backups = app(BackupService::class);
        if (! $backups->madeToday()) {
            try {
                Cache::forever('backup-warning', $backups->make('daily')['warning']);
            } catch (\Throwable $e) {
                Cache::forever('backup-warning', ['The backup failed. Tell the person who looks after this computer.', []]);
                report($e);
            }
        }
    }
}
