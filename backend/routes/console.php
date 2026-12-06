<?php

use App\Identity\AdminIdentity;
use App\Identity\IdentityRetention;
use Illuminate\Support\Facades\Artisan;

Artisan::command('identity:bootstrap-owner', function (AdminIdentity $identity): int {
    $identity->ensureSynthetic();
    if (! $this->input->isInteractive()) {
        $this->error('Owner provisioning requires an interactive terminal.');

        return 1;
    }

    $username = $this->ask('Owner username');
    $name = $this->ask('Owner display name');
    $password = $this->secret('Owner password', false);
    $confirmation = $this->secret('Confirm owner password', false);
    if (! is_string($password) || ! is_string($confirmation) || ! hash_equals($password, $confirmation)) {
        $this->error('Password confirmation failed.');

        return 1;
    }
    try {
        $identity->bootstrap((string) $username, (string) $name, $password);
    } catch (Throwable) {
        $this->error('Owner provisioning failed. No new owner was committed.');

        return 1;
    }
    $this->info('The named owner was provisioned. MFA enrollment is required.');

    return 0;
})->purpose('Provision the first owner in the isolated synthetic identity environment');

Artisan::command('identity:purge-expired', function (IdentityRetention $retention): void {
    $retention->purge();
})->purpose('Purge eligible identity test data while honoring holds');
