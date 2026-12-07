<?php

namespace App\Console\Commands;

use App\Catalog\CatalogPrivateStorage;
use App\Identity\AdminIdentity;
use Illuminate\Console\Command;

final class RecoverCatalogOrphans extends Command
{
    protected $signature = 'catalog:recover-orphans';

    protected $description = 'Remove unreferenced synthetic catalog upload files under a per-key lock.';

    public function handle(AdminIdentity $identity, CatalogPrivateStorage $storage): int
    {
        if (! app()->environment('testing') || ! config('admin_identity.enabled')) {
            $this->error('Catalog orphan recovery is restricted to the isolated synthetic test profile.');

            return self::FAILURE;
        }
        $identity->ensureSynthetic();
        $count = $storage->recoverOrphans();
        $this->info("Removed $count unreferenced catalog upload file(s).");

        return self::SUCCESS;
    }
}
