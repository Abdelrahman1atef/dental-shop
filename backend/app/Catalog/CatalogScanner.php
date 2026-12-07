<?php

namespace App\Catalog;

interface CatalogScanner
{
    /** Throws when scanning is unavailable or the file is rejected. */
    public function assertClean(string $mimeType, string $contents): void;
}
