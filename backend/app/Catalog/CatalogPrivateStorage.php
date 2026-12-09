<?php

namespace App\Catalog;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class CatalogPrivateStorage
{
    public function bindProfile(): void
    {
        $this->assertBoundRoot();
    }

    public function store(string $purpose, PreparedCatalogFile $file): CatalogStorageLease
    {
        $this->assertBoundRoot();
        $key = $purpose.'/'.Str::random(48).'.'.$file->extension;
        $lease = $this->acquire($key);
        try {
            if (! Storage::disk('catalog_private')->put($key, $file->contents)
                || ! Storage::disk('catalog_private')->exists($key)
                || Storage::disk('catalog_private')->size($key) !== strlen($file->contents)) {
                throw new RuntimeException('Catalog object write was incomplete.');
            }

            return $lease;
        } catch (\Throwable $exception) {
            $lease->release();
            try {
                $this->deleteIfUnreferenced($key);
            } finally {
                // The failed durable write no longer owns a lease.
            }
            throw $exception;
        }
    }

    public function openRead(string $key, int $maximumBytes): array
    {
        $this->assertOwnedKey($key);
        $disk = Storage::disk('catalog_private');
        try {
            $stream = $disk->readStream($key);
        } catch (\Throwable) {
            abort(503);
        }
        abort_unless(is_resource($stream), 503);
        $contents = '';
        try {
            while (! feof($stream)) {
                $chunk = fread($stream, min(65536, $maximumBytes + 1 - strlen($contents)));
                if ($chunk === false || $chunk === '') {
                    break;
                }
                $contents .= $chunk;
                abort_if(strlen($contents) > $maximumBytes, 503);
            }
        } finally {
            fclose($stream);
        }
        try {
            abort_unless($contents !== '' && $disk->size($key) === strlen($contents), 503);
        } catch (\Throwable) {
            abort(503);
        }

        return [$contents, hash('sha256', $contents)];
    }

    public function deleteIfUnreferenced(string $key): bool
    {
        $this->assertOwnedKey($key);
        $lease = $this->acquire($key);
        try {
            $evidence = DB::table('document_evidence')->where('storage_key', $key)->exists();
            $media = DB::table('sku_media')->where('storage_key', $key)->exists();
            if ($evidence || $media) {
                return false;
            }

            return Storage::disk('catalog_private')->delete($key);
        } finally {
            $lease->release();
        }
    }

    public function recoverOrphans(): int
    {
        $this->assertBoundRoot();
        $removed = 0;
        foreach (['evidence', 'media'] as $folder) {
            foreach (Storage::disk('catalog_private')->files($folder) as $key) {
                if (! preg_match('~^(evidence|media)/[A-Za-z0-9]{48}\\.(pdf|jpg|png)$~D', $key)) {
                    continue;
                }
                $removed += $this->deleteIfUnreferenced($key) ? 1 : 0;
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
        $this->assertOwnedKey($key);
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

    private function assertOwnedKey(string $key): void
    {
        $this->assertBoundRoot();
        abort_unless(preg_match('~^(evidence|media)/[A-Za-z0-9]{48}\\.(pdf|jpg|png)$~D', $key) === 1, 503);
    }

    private function assertBoundRoot(): void
    {
        $disk = Storage::disk('catalog_private');
        $root = $disk->path('');
        File::ensureDirectoryExists($root);
        $profile = (string) config('catalog_evidence.storage_profile', 'application');
        $database = DB::connection()->getDatabaseName();
        $connection = config('database.connections.'.DB::getDefaultConnection());
        $binding = hash('sha256', implode('|', [$profile, $connection['host'] ?? '', $connection['port'] ?? '', $database,
            $connection['username'] ?? '', DB::getDriverName()]));
        $marker = $root.DIRECTORY_SEPARATOR.'.catalog-profile';
        if (is_file($marker)) {
            abort_unless(hash_equals(trim((string) file_get_contents($marker)), $binding), 503);

            return;
        }
        $entries = array_diff(scandir($root) ?: [], ['.', '..']);
        abort_unless($entries === [], 503);
        $temporary = $marker.'.'.Str::random(16).'.tmp';
        if (file_put_contents($temporary, $binding, LOCK_EX) === false || ! rename($temporary, $marker)) {
            @unlink($temporary);
            throw new RuntimeException('Catalog storage profile could not be bound.');
        }
    }
}
