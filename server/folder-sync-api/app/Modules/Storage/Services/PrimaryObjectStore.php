<?php

namespace App\Modules\Storage\Services;

use App\Modules\Storage\Exceptions\StorageException;

final class PrimaryObjectStore
{
    public function relativePath(string $tenantUuid, string $sha256): string
    {
        $shard = substr($tenantUuid, 0, 2);

        return sprintf(
            'blobs/%s/%s/%s/%s.zst',
            $shard,
            substr($sha256, 0, 2),
            substr($sha256, 2, 2),
            $sha256,
        );
    }

    /**
     * @return array{path: string, checksum: string, size: int}
     */
    public function write(string $tenantUuid, string $sha256, string $compressed): array
    {
        $relative = $this->relativePath($tenantUuid, $sha256);
        $target = $this->root().DIRECTORY_SEPARATOR.$relative;
        $directory = dirname($target);

        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new StorageException('Unable to create the storage directory.', 'storage_directory_error');
        }

        if (file_exists($target)) {
            return [
                'path' => $relative,
                'checksum' => hash('sha256', (string) file_get_contents($target)),
                'size' => filesize($target) ?: 0,
            ];
        }

        $temporary = tempnam($directory, 'upload_');

        if ($temporary === false) {
            throw new StorageException('Unable to create a temporary upload file.', 'storage_temp_error');
        }

        try {
            $handle = fopen($temporary, 'wb');

            if ($handle === false) {
                throw new StorageException('Unable to open the temporary upload file.', 'storage_temp_error');
            }

            fwrite($handle, $compressed);
            fflush($handle);
            fclose($handle);

            if (! file_exists($target) && ! rename($temporary, $target)) {
                throw new StorageException('Unable to store the chunk object.', 'storage_write_error');
            }
        } finally {
            if (file_exists($temporary)) {
                unlink($temporary);
            }
        }

        return [
            'path' => $relative,
            'checksum' => hash('sha256', $compressed),
            'size' => strlen($compressed),
        ];
    }

    public function read(string $relativePath, ?string $expectedChecksum = null): string
    {
        $absolute = $this->root().DIRECTORY_SEPARATOR.ltrim($relativePath, DIRECTORY_SEPARATOR);

        if (! file_exists($absolute)) {
            throw new StorageException('The primary object is missing.', 'chunk_missing');
        }

        $bytes = (string) file_get_contents($absolute);
        $checksum = hash('sha256', $bytes);

        if ($expectedChecksum !== null && ! hash_equals($expectedChecksum, $checksum)) {
            throw new StorageException('The stored object failed checksum verification.', 'chunk_corrupt');
        }

        return $bytes;
    }

    /**
     * @return array{path: string, checksum: string, size: int}
     */
    public function writeRaw(string $relativePath, string $bytes): array
    {
        $target = $this->root().DIRECTORY_SEPARATOR.ltrim($relativePath, DIRECTORY_SEPARATOR);
        $directory = dirname($target);

        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new StorageException('Unable to create the storage directory.', 'storage_directory_error');
        }

        if (file_exists($target)) {
            return [
                'path' => ltrim($relativePath, DIRECTORY_SEPARATOR),
                'checksum' => hash('sha256', (string) file_get_contents($target)),
                'size' => filesize($target) ?: 0,
            ];
        }

        $temporary = tempnam($directory, 'object_');

        if ($temporary === false) {
            throw new StorageException('Unable to create a temporary object file.', 'storage_temp_error');
        }

        try {
            $handle = fopen($temporary, 'wb');

            if ($handle === false) {
                throw new StorageException('Unable to open the temporary object file.', 'storage_temp_error');
            }

            fwrite($handle, $bytes);
            fflush($handle);
            fclose($handle);

            if (! file_exists($target) && ! rename($temporary, $target)) {
                throw new StorageException('Unable to store the object.', 'storage_write_error');
            }
        } finally {
            if (file_exists($temporary)) {
                unlink($temporary);
            }
        }

        return [
            'path' => ltrim($relativePath, DIRECTORY_SEPARATOR),
            'checksum' => hash('sha256', $bytes),
            'size' => strlen($bytes),
        ];
    }

    public function readRaw(string $relativePath): string
    {
        $absolute = $this->root().DIRECTORY_SEPARATOR.ltrim($relativePath, DIRECTORY_SEPARATOR);

        if (! file_exists($absolute)) {
            throw new StorageException('The requested object is missing.', 'object_missing');
        }

        return (string) file_get_contents($absolute);
    }

    public function delete(string $relativePath): void
    {
        $absolute = $this->root().DIRECTORY_SEPARATOR.ltrim($relativePath, DIRECTORY_SEPARATOR);

        if (file_exists($absolute)) {
            unlink($absolute);
        }
    }

    private function root(): string
    {
        return rtrim((string) config('foldersync.storage.primary_path'), DIRECTORY_SEPARATOR);
    }
}
