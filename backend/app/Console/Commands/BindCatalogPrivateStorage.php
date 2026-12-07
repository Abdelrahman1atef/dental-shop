<?php

namespace App\Console\Commands;

use App\Catalog\CatalogPrivateStorage;
use Illuminate\Console\Command;

final class BindCatalogPrivateStorage extends Command
{
    protected $signature = 'catalog:bind-private-storage';

    protected $description = 'Bind the private catalog root to its configured database profile.';

    public function handle(CatalogPrivateStorage $storage): int
    {
        abort_unless(app()->environment('testing'), 1);
        $storage->bindProfile();
        $this->info('Private catalog storage profile verified.');

        return self::SUCCESS;
    }
}
