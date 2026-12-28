<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Signs out switched-off accounts and makes new office users choose their own password. */
class AccountReady
{
    public function handle(Request $request, Closure $next)
    {
        $u = $request->user();
        if (! $u->is_active) {
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login')->with('error', __('This account is switched off. Ask the admin.'));
        }
        if ($u->must_change_password && ! $request->routeIs('password.*', 'logout', 'language')) {
            return redirect()->route('password.edit');
        }

        return $next($request);
    }
}
