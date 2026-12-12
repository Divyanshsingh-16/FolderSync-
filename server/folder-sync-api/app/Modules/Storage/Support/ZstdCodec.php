<?php

namespace App\Modules\Storage\Support;

use App\Modules\Storage\Exceptions\StorageException;

final class ZstdCodec
{
    private const STREAM_WRAPPER = 'compress.zstd';

    private const READ_CHUNK_BYTES = 65536;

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
        if (! in_array(self::STREAM_WRAPPER, stream_get_wrappers(), true)) {
            throw new StorageException('Zstandard stream wrapper is not available.', 'zstd_unavailable');
        }

        if (strlen($compressed) > $maxPlainSize) {
            throw new StorageException('Compressed payload exceeds the configured limit.', 'chunk_too_large');
        }

        $temporary = tempnam(sys_get_temp_dir(), 'zstd_');

        if ($temporary === false) {
            throw new StorageException('Unable to create a temporary decompression file.', 'decompression_failed');
        }

        $stream = null;

        try {
            $written = file_put_contents($temporary, $compressed);

            if ($written === false || $written !== strlen($compressed)) {
                throw new StorageException('Unable to write the compressed payload.', 'decompression_failed');
            }

            $stream = @fopen(self::STREAM_WRAPPER.'://'.$temporary, 'rb');

            if ($stream === false) {
                throw new StorageException('Unable to open the compressed payload.', 'decompression_failed');
            }

            $plain = '';
            $total = 0;

            // The wrapper uses fixed ZSTD_DStreamInSize/ZSTD_DStreamOutSize buffers
            // (verified in ext-zstd 0.19.1 source) and fread() copies at most the
            // requested number of bytes. Output is therefore produced incrementally
            // instead of materialising the whole frame inside the extension.
            while (true) {
                $chunk = @fread($stream, self::READ_CHUNK_BYTES);

                if ($chunk === false) {
                    throw new StorageException('Decompression failed while reading the compressed payload.', 'decompression_failed');
                }

                if ($chunk === '') {
                    break;
                }

                $length = strlen($chunk);

                if ($total + $length > $maxPlainSize) {
                    throw new StorageException('Decompressed output exceeds the configured limit.', 'chunk_too_large');
                }

                $plain .= $chunk;
                $total += $length;
            }

            if ($total !== $expectedPlainSize) {
                throw new StorageException('Decompressed size does not match the declared size.', 'chunk_size_mismatch');
            }

            return $plain;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }

            @unlink($temporary);
        }
    }
}
