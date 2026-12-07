<?php

namespace App\Catalog;

use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

final class FailClosedCatalogScanner implements CatalogScanner
{
    public function assertClean(string $mimeType, string $contents): void
    {
        throw new ServiceUnavailableHttpException(null, 'Catalog evidence scanning is unavailable.');
    }
}
