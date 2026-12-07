<?php

namespace App\Catalog;

use Illuminate\Support\ServiceProvider;

final class CatalogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CatalogScanner::class, function (): CatalogScanner {
            if (app()->environment('testing') && config('catalog_evidence.synthetic_scanner_enabled') === true) {
                return new SyntheticCatalogScanner;
            }

            return new FailClosedCatalogScanner;
        });
    }
}
