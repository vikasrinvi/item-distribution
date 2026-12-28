<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class UseLanguage
{
    public const LANGUAGES = ['en', 'hi'];

    public function handle(Request $request, Closure $next)
    {
        $l = $request->user()?->locale ?? $request->cookie('language');
        app()->setLocale(in_array($l, self::LANGUAGES, true) ? $l : config('app.locale'));

        return $next($request);
    }
}
