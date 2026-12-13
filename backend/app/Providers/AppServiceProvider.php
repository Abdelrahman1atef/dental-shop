<?php

namespace App\Providers;

use Illuminate\Support\Facades\Log;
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
        // An unconfigured admin identity closes the admin surface and nothing else. It must never take the storefront
        // down: the shop has to keep selling while the panel is being set up, so this logs at error level and the
        // catch-all route in `routes/api.php` answers /admin with a 503 that says what is missing.
        if (! config('admin_identity.enabled')) {
            Log::error('Admin identity is not configured: the admin surface is closed and /admin answers 503.');
        }
    }
}
