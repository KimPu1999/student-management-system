<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request): Limit {
            $email = strtolower((string) $request->input('email'));
            return Limit::perMinute(10)->by($email . '|' . $request->ip());
        });
        RateLimiter::for('public-contact', fn (Request $request): Limit => Limit::perMinute(5)->by($request->ip()));
    }
}
