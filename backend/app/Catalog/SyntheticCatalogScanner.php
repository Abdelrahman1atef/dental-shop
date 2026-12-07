<?php

namespace App\Catalog;

use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

final class SyntheticCatalogScanner implements CatalogScanner
{
    public function assertClean(string $mimeType, string $contents): void
    {
        abort_unless(app()->environment('testing') && config('catalog_evidence.synthetic_scanner_enabled') === true, 503);

        match (config('catalog_evidence.synthetic_scanner_outcome')) {
            'clean' => null,
            'rejected' => throw ValidationException::withMessages(['file' => [__('api.VALIDATION_ERROR')]]),
            default => throw new ServiceUnavailableHttpException(null, 'Synthetic scanner fixture is unavailable.'),
        };
    }
}
