<?php

namespace App\Providers;

use App\Support\Fmt;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Paginator::defaultView('partials.pages');
        Blade::directive('qty', fn ($e) => "<?php echo e(\\App\\Support\\Fmt::qty($e)); ?>");
        Blade::directive('money', fn ($e) => "<?php echo e(\\App\\Support\\Fmt::money($e)); ?>");
        Blade::directive('day', fn ($e) => "<?php echo e(\\App\\Support\\Fmt::date($e)); ?>");
    }
}
