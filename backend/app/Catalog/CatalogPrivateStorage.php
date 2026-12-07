<?php

namespace App\Catalog;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class CatalogPrivateStorage
{
    public function store(string $purpose, PreparedCatalogFile $file): CatalogStorageLease
    {
        $key = $purpose.'/'.Str::random(48).'.'.$file->extension;
        $lease = $this->acquire($key);
        try {
            Storage::disk('catalog_private')->put($key, $file->contents);
            abort_unless(Storage::disk('catalog_private')->exists($key), 503);

            return $lease;
        } catch (\Throwable $exception) {
            try {
                $this->deleteIfUnreferenced($key);
            } finally {
                $lease->release();
            }
            throw $exception;
        }
    }

    public function deleteIfUnreferenced(string $key): bool
    {
        $evidence = DB::table('document_evidence')->where('storage_key', $key)->exists();
        $media = DB::table('sku_media')->where('storage_key', $key)->exists();
        if ($evidence || $media) {
            return false;
        }

        return Storage::disk('catalog_private')->delete($key);
    }

    public function recoverOrphans(): int
    {
        $removed = 0;
        foreach (['evidence', 'media'] as $folder) {
            foreach (Storage::disk('catalog_private')->allFiles($folder) as $key) {
                $lease = $this->acquire($key);
                try {
                    if ($this->deleteIfUnreferenced($key)) {
                        $removed++;
                    }
                } finally {
                    $lease->release();
                }
            }
        }

        return $removed;
    }

    public function release(CatalogStorageLease $lease): void
    {
        $lease->release();
    }

    private function acquire(string $key): CatalogStorageLease
    {
        $disk = Storage::disk('catalog_private');
        $lockPath = $disk->path('.locks/'.hash('sha256', $key).'.lock');
        File::ensureDirectoryExists(dirname($lockPath));
        $lock = fopen($lockPath, 'c');
        if (! is_resource($lock) || ! flock($lock, LOCK_EX)) {
            if (is_resource($lock)) {
                fclose($lock);
            }
            throw new RuntimeException('Catalog storage lock is unavailable.');
        }

        return new CatalogStorageLease($key, $lock);
    }
}
