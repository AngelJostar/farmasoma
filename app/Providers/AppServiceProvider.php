<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('supply-receipt-pin', fn (Request $request) => [
            Limit::perMinute(5)->by('token:'.hash('sha256', (string) $request->route('token'))),
            Limit::perMinute(20)->by('ip:'.$request->ip()),
        ]);
    }
}
