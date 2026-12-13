<?php

namespace App\Providers;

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
        // Nothing here: the closed admin surface logs where it answers, in the 503 catch-all in `routes/api.php`. A line
        // written at boot would fire once per process and say nothing about the requests that actually hit the panel.
    }
}
