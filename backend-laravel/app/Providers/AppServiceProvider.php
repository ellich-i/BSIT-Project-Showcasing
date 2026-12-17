<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Week 11 / 16: a lazy-loaded relationship (N+1) throws an error while
        // we develop, so the mistake cannot hide. Production only slows down.
        Model::preventLazyLoading(! $this->app->isProduction());

        // Week 12: named rate limiters. A blocked client gets 429.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)
            ->by($request->user('sanctum')?->id ?: $request->ip()));

        RateLimiter::for('register', fn (Request $request) => Limit::perMinutes(15, 20)->by($request->ip()));

        RateLimiter::for('account', fn (Request $request) => Limit::perMinutes(15, 10)
            ->by($request->user('sanctum')?->id ?: $request->ip()));
    }
}
