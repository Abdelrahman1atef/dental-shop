<?php

use App\Catalog\PreviewCatalog;
use App\Identity\AdminIdentity;
use App\Identity\IdentityRetention;
use App\Orders\ExpiredHoldRelease;
use App\Picking\PreviewPick;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('identity:bootstrap-owner {--username=} {--name=} {--unattended}', function (AdminIdentity $identity): int {
    // The guard is in AdminIdentity::bootstrap(), not here: it is the one place that decides, so this command and any
    // other caller cannot disagree about who may be provisioned where. What this command owns is asking the operator
    // and showing what is about to be written.
    if ($this->option('unattended')) {
        // The sibling of reset-owner's unattended path, and it carries the same guard: a generated password is never
        // printed and never needed, because the only sign-in that would accept it is the one-click local route, which
        // exists only under the test runner. Without this the flag would create an owner on a deployment that nobody
        // can sign in as and no command could repair - bootstrap refuses a second owner, reset-owner refuses off-test,
        // and bootstrap-preview-staff provisions staff rather than the owner. So the flag is reachable exactly where
        // the one-click sign-in is, and nowhere else.
        $identity->ensureSynthetic();
        $username = (string) ($this->option('username') ?: 'preview.owner');
        $name = (string) ($this->option('name') ?: 'Preview Owner');
        try {
            $identity->bootstrap($username, $name, $identity->secret());
        } catch (RuntimeException $refusal) {
            // The guard's own sentence, so an unattended caller learns why rather than a generic failure with the
            // cause swallowed - the same reason the interactive path below does it.
            $this->error($refusal->getMessage());

            return 1;
        } catch (Throwable) {
            $this->error('Owner provisioning failed. No new owner was committed.');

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
    // Said before anything is written: the owner's name, the role it receives, and the surface it unlocks.
    $this->line('About to create the owner account '.$username.' ('.$name.') on database '
        .DB::getDatabaseName().' with the owner role and the admin surface it carries.');
    $this->line('No other account is changed. The password is not echoed back.');
    try {
        $identity->bootstrap((string) $username, (string) $name, $password);
    } catch (RuntimeException $refusal) {
        // The guard's own sentence, so an operator learns why rather than a generic failure with the cause swallowed.
        $this->error($refusal->getMessage());

        return 1;
    } catch (Throwable) {
        $this->error('Owner provisioning failed. No new owner was committed.');

        return 1;
    }
    $this->info('The named owner was provisioned. MFA enrollment is required.');

    return 0;
})->purpose('Provision the first owner: the isolated test database under the test runner, the configured database on a deployment');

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
    // The footer's address is the owner's own field, and an empty one is left out of the page. The
    // preview fills it only when it is empty, so the footer is shown the way he will see it once he
    // types his, and so a preview that already has one is never overwritten with demo text.
    DB::table('storefront_content')->where('footer_address', '')
        ->update(['footer_address' => '12 شارع الجمهورية، المنصورة']);
    $this->info($created['skus'] === 0 && $created['categories'] === 0 && $created['images'] === 0
        && $created['stock_rows'] === 0
        ? 'The preview catalogue is already seeded; nothing was added.'
        : sprintf('Seeded %d categor(ies), %d SKUs, %d placeholder image(s) and %d stock row(s) (%d SKUs already present).',
            $created['categories'], $created['skus'], $created['images'], $created['stock_rows'], $created['existing']));

    return 0;
})->purpose('Seed the synthetic preview catalogue so a signed-in owner sees a shop');

Artisan::command('picking:seed-preview', function (PreviewPick $pick): int {
    // The same guard as the catalogue seed, and the reason the capture job can run this at all: it writes a demo
    // order, and it refuses anywhere but the isolated synthetic database.
    try {
        $result = $pick->seed();
    } catch (Throwable $error) {
        $this->error($error->getMessage().' Nothing was committed.');

        return 1;
    }
    $this->info($result['created']
        ? sprintf('Seeded a confirmed order (#%s) with its holds and pick #%s.', $result['order_id'], $result['pick_id'])
        : sprintf('The preview pick is already seeded: order #%s, pick #%s.', $result['order_id'],
            $result['pick_id'] ?? 'none'));

    return 0;
})->purpose('Seed one confirmed order with its holds and a started pick, so the picking screen has a pick to show');

Artisan::command('orders:release-expired-holds', function (ExpiredHoldRelease $release): int {
    // The three conditions are in ExpiredHoldRelease, and they are the reason this is not a clock: a claim waiting for
    // the owner's word holds the stock, and only a hold that actually released writes HOLD_EXPIRED.
    $result = $release->run();
    $this->info(sprintf('Released %d expired hold(s); %d order(s) still holding for a payment or a claim.',
        $result['released'], $result['held']));

    return 0;
})->purpose('Let a stock hold lapse when its window has passed and nothing is paid or claimed');

Artisan::command('identity:purge-expired', function (IdentityRetention $retention): void {
    $retention->purge();
})->purpose('Purge eligible identity test data while honoring holds');

// The sweep is a minute's work every minute, and it is scheduled here rather than offered as an admin button: nobody
// decides to release a hold, the clock and the payment state do.
// Five minutes, not the default 1440: a dead run should cost five minutes of holds, not a day of them.
Schedule::command('orders:release-expired-holds')->everyMinute()->withoutOverlapping(5);
