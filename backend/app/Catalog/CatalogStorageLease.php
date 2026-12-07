<?php

namespace App\Catalog;

final class CatalogStorageLease
{
    /** @param resource $lock */
    public function __construct(public readonly string $key, private $lock) {}

    public function release(): void
    {
        if (is_resource($this->lock)) {
            flock($this->lock, LOCK_UN);
            fclose($this->lock);
        }
        $this->lock = null;
    }
}
