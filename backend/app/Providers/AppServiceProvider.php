<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use RuntimeException;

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
        // Fail closed at boot rather than silently at request time. The admin routes are registered only when admin
        // identity is configured; without that flag outside the test runner the owner's panel would answer 404 to every
        // screen with nothing anywhere saying why, which is the failure this line turns into a refusal to start.
        if (! $this->app->environment('testing') && ! config('admin_identity.enabled')) {
            throw new RuntimeException('Admin identity is not configured: the admin surface would not be reachable.');
        }
    }
}
