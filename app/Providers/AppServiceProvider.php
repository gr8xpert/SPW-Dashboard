<?php

namespace App\Providers;

use App\Services\CreditService;
use App\Services\ImpersonationService;
use App\Services\TenantService;
use App\Services\WidgetSubscriptionService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TenantService::class);
        $this->app->singleton(WidgetSubscriptionService::class);
        $this->app->singleton(CreditService::class);
        $this->app->singleton(ImpersonationService::class);
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();

        if (config('app.env') === 'production') {
            URL::forceScheme('https');
        }

        // Widget public endpoints are called by the shared smartpropertywidget.com
        // proxy server (single IP serving all clients). Throttling per-IP burns
        // the budget across clients and causes spurious 429s — key on the domain
        // query param (which identifies the actual client) and fall back to IP
        // only when no domain is provided.
        RateLimiter::for('widget-public', function (Request $request) {
            $domain = $request->query('domain');
            $key = is_string($domain) && $domain !== '' ? strtolower($domain) : $request->ip();
            return Limit::perMinute(300)->by($key);
        });
    }
}
