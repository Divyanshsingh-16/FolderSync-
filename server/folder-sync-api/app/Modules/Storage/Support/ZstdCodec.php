<?php

namespace App\Modules\Storage\Support;

use App\Modules\Storage\Exceptions\StorageException;

final class ZstdCodec
{
    public function __construct(private readonly int $level = 3) {}

    public function compress(string $plain): string
    {
        if (! function_exists('zstd_compress')) {
            throw new StorageException('Zstandard extension is not installed.', 'zstd_unavailable');
        }

        $compressed = zstd_compress($plain, $this->level);

        if ($compressed === false) {
            throw new StorageException('Zstandard compression failed.', 'compression_failed');
        }

        return $compressed;
    }

    public function decompress(string $compressed, int $expectedPlainSize, int $maxPlainSize): string
    {
        if (! function_exists('zstd_uncompress')) {
            throw new StorageException('Zstandard extension is not installed.', 'zstd_unavailable');
        }

        if (strlen($compressed) > $maxPlainSize) {
            throw new StorageException('Compressed payload exceeds the configured limit.', 'chunk_too_large');
        }

        $plain = zstd_uncompress($compressed);

        if ($plain === false || strlen($plain) > $maxPlainSize) {
            throw new StorageException('Decompression failed or produced too much data.', 'decompression_failed');
        }

        if (strlen($plain) !== $expectedPlainSize) {
            throw new StorageException('Decompressed size does not match the declared size.', 'chunk_size_mismatch');
        }

        return $plain;
    }
}
