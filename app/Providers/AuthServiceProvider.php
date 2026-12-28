<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        foreach (Permissions::all() as $p) {
            Gate::define($p, fn (User $u) => $u->allows($p));
        }
    }
}
