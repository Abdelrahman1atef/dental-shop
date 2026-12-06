<?php

namespace App\Identity\Customer;

use Illuminate\Support\ServiceProvider;

final class CustomerIdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CustomerFirebaseAuth::class, function (): CustomerFirebaseAuth {
            return new KreaitCustomerFirebaseAuth(
                (string) config('customer_identity.project_id', ''),
                config('customer_identity.credentials'),
            );
        });
    }
}
