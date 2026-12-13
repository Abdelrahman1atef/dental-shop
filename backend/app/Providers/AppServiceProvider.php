<?php

namespace App\Providers;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    private static bool $warnedAboutClosedSurface = false;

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
        // Once per process: an unconfigured panel is a supported state, so this is one line in the log at start-up, not
        // one per request for as long as the deployment stays that way.
        if (! config('admin_identity.enabled') && ! self::$warnedAboutClosedSurface) {
            self::$warnedAboutClosedSurface = true;
            Log::error('Admin identity is not configured: the admin surface is closed and /admin answers 503.');
        }
    }
}
