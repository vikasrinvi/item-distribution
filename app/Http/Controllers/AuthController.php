<?php

namespace App\Http\Controllers;

use App\Http\Middleware\UseLanguage;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends Controller
{
    public function show(Request $request)
    {
        $workers = User::whereHas('role', fn ($q) => $q->where('home', 'worker'))->where('is_active', true)->orderBy('name')->get();

        return view('auth.login', ['workers' => $workers, 'office' => $request->boolean('office') || $workers->isEmpty() || $request->old('username')]);
    }

    public function login(Request $request)
    {
        $data = $request->validate(['worker' => 'required_without:username|nullable|integer', 'username' => 'required_without:worker|nullable|string|max:50', 'password' => 'required|string|max:200']);
        $user = isset($data['worker']) ? User::whereHas('role', fn ($q) => $q->where('home', 'worker'))->find($data['worker']) : User::where('username', $data['username'])->first();
        // One limit per account and one per computer, so guessing across accounts is slowed too.
        $keys = ['login:'.($user?->id ?? mb_strtolower($data['username'] ?? '')) => 5, 'login-ip:'.$request->ip() => 30];
        foreach ($keys as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return back()->withInput($request->except('password'))->with('error', __('Too many wrong tries. Wait :seconds seconds.', ['seconds' => RateLimiter::availableIn($key)]));
            }
        }
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            foreach ($keys as $key => $max) {
                RateLimiter::hit($key, 300);
            }

            return back()->withInput($request->except('password'))->with('error', isset($data['worker']) ? __('Wrong PIN. Try again.') : __('Wrong username or password.'));
        }
        if (! $user->is_active) {
            return back()->with('error', __('This account is switched off. Ask the admin.'));
        }
        RateLimiter::clear(array_key_first($keys));
        Auth::login($user);
        $request->session()->regenerate();
        ActivityLog::record('signed in', $user);

        return redirect()->intended(route('home'));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function language(Request $request, string $language)
    {
        abort_unless(in_array($language, UseLanguage::LANGUAGES, true), 404);
        $request->user()?->forceFill(['locale' => $language])->saveQuietly();

        return back()->withCookie(cookie()->forever('language', $language));
    }

    public function editPassword()
    {
        return view('auth.password');
    }

    public function updatePassword(Request $request)
    {
        $user = $request->user();
        $request->validate(['current' => 'required|current_password', 'password' => $user->isWorker() ? 'required|digits:6|confirmed|different:current' : 'required|string|min:8|confirmed|different:current']);
        $user->update(['password' => $request->input('password'), 'must_change_password' => false]);

        return redirect()->route('home')->with('done', __('Password changed.'));
    }
}
