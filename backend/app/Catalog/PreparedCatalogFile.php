<?php

namespace App\Catalog;

final readonly class PreparedCatalogFile
{
    public function __construct(
        public string $contents,
        public string $sha256,
        public string $mimeType,
        public string $extension,
        public string $byteSize,
        public ?string $originalName,
    ) {}
}
