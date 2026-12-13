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

        // The local sign-in's own port, and only while that sign-in is enabled. It is
        // not on the verifier interface because that interface is the production
        // boundary: a dev-only operation there would follow every double of it around.
        if (config('customer_identity.dev_login') === true) {
            $this->app->singleton(DevSignIn::class, static fn (): DevSignIn => new EmulatorDevSignIn);
        }
    }
}
