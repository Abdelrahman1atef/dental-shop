<?php

use App\Catalog\PreviewCatalog;
use App\Identity\AdminIdentity;
use App\Identity\IdentityRetention;
use Illuminate\Support\Facades\Artisan;

Artisan::command('identity:bootstrap-owner {--username=} {--name=} {--unattended}', function (AdminIdentity $identity): int {
    $identity->ensureSynthetic();
    if ($this->option('unattended')) {
        // The sibling of reset-owner's unattended path, for a fresh synthetic database
        // with no owner to replace: a CI job or the launcher can provision the first
        // owner without a terminal. The generated password is never printed and never
        // needed, because the local sign-in takes no password; a password login stays
        // unavailable for this owner until somebody sets one.
        $username = (string) ($this->option('username') ?: 'preview.owner');
        $name = (string) ($this->option('name') ?: 'Preview Owner');
        try {
            $identity->bootstrap($username, $name, $identity->secret());
        } catch (Throwable $exception) {
            $this->error('Owner provisioning failed. No new owner was committed: '.$exception->getMessage());

            return 1;
        }
        $this->info('The owner is provisioned. Sign in as '.$username.' with the one-click local sign-in.');

        return 0;
    }
    if (! $this->input->isInteractive()) {
        $this->error('Owner provisioning requires an interactive terminal, or --unattended.');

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

Artisan::command('identity:reset-owner {--username=} {--name=} {--unattended}', function (AdminIdentity $identity): int {
    $identity->ensureSynthetic();
    if ($this->option('unattended')) {
        // The launcher's -ResetOwner path: same command, same guard, no terminal.
        // The generated password is never printed and never needed, because the
        // local sign-in takes no password; a password login stays unavailable
        // for this owner until somebody sets one.
        $username = (string) ($this->option('username') ?: 'preview.owner');
        $name = (string) ($this->option('name') ?: 'Preview Owner');
        try {
            $identity->resetOwner($username, $name, $identity->secret());
        } catch (Throwable $exception) {
            $this->error('Owner reset failed. Nothing was changed: '.$exception->getMessage());

            return 1;
        }
        $this->info('The seeded owner is disabled. Sign in as '.$username.' with the one-click local sign-in.');

        return 0;
    }
    if (! $this->input->isInteractive()) {
        $this->error('Owner reset requires an interactive terminal, or --unattended from the local launcher.');

        return 1;
    }
    $this->warn('This disables the seeded owner and creates a new one. Sessions are revoked and MFA is re-enrolled.');
    $username = $this->ask('New owner username');
    $name = $this->ask('New owner display name');
    $password = $this->secret('New owner password', false);
    $confirmation = $this->secret('Confirm new owner password', false);
    if (! is_string($password) || ! is_string($confirmation) || ! hash_equals($password, $confirmation)) {
        $this->error('Password confirmation failed.');

        return 1;
    }
    try {
        $identity->resetOwner((string) $username, (string) $name, $password);
    } catch (Throwable $exception) {
        $this->error('Owner reset failed. Nothing was changed: '.$exception->getMessage());

        return 1;
    }
    $this->info('The seeded owner is disabled and the new owner is active. MFA enrollment is required at next sign-in.');

    return 0;
})->purpose('Replace the seeded owner with a new one, keeping the old account for its history');

Artisan::command('identity:bootstrap-preview-staff {--check}', function (AdminIdentity $identity): int {
    $identity->ensureSynthetic();
    $missing = $identity->previewStaffMissing();
    if ($this->option('check')) {
        if ($missing === []) {
            $this->info('Preview staff accounts already exist.');

            return 0;
        }
        $this->info('Missing preview staff accounts: '.implode(', ', $missing).'.');

        return 2;
    }
    if (! $this->input->isInteractive()) {
        $this->error('Preview staff provisioning requires an interactive terminal.');

        return 1;
    }
    $password = $this->secret('Preview staff password', false);
    $confirmation = $this->secret('Confirm preview staff password', false);
    if (! is_string($password) || ! is_string($confirmation) || ! hash_equals($password, $confirmation)) {
        $this->error('Password confirmation failed.');

        return 1;
    }
    try {
        $created = $identity->bootstrapPreviewStaff($password);
    } catch (Throwable) {
        $this->error('Preview staff provisioning failed. Nothing was committed.');

        return 1;
    }
    $this->info($created === []
        ? 'Preview staff accounts already exist; no password was changed.'
        : 'Provisioned preview staff: '.implode(', ', $created).'.');
    $this->info('The owner account is refused on every F06 operation; use a staff account for the count workspace.');

    return 0;
})->purpose('Provision the two synthetic preview staff accounts used by the count workspace');

Artisan::command('catalog:seed-preview', function (PreviewCatalog $catalog): int {
    // The same guard as every other preview tool: this writes demo rows, and it
    // has no business running anywhere but the isolated synthetic database.
    app(AdminIdentity::class)->ensureSynthetic();
    $created = $catalog->seed();
    $this->info($created['skus'] === 0 && $created['categories'] === 0 && $created['images'] === 0
        ? 'The preview catalogue is already seeded; nothing was added.'
        : sprintf('Seeded %d categor(ies), %d SKUs and %d placeholder image(s) (%d SKUs already present).',
            $created['categories'], $created['skus'], $created['images'], $created['existing']));

    return 0;
})->purpose('Seed the synthetic preview catalogue so a signed-in owner sees a shop');

Artisan::command('identity:purge-expired', function (IdentityRetention $retention): void {
    $retention->purge();
})->purpose('Purge eligible identity test data while honoring holds');
