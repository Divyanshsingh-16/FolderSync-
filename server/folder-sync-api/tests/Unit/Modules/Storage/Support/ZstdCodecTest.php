<?php

namespace Tests\Unit\Modules\Storage\Support;

use App\Modules\Storage\Exceptions\StorageException;
use App\Modules\Storage\Support\ZstdCodec;
use PHPUnit\Framework\TestCase;

class ZstdCodecTest extends TestCase
{
    public function test_decompresses_a_valid_payload(): void
    {
        $codec = new ZstdCodec;
        $plain = str_repeat('ledger row 2026; ', 40);
        $compressed = $codec->compress($plain);

        $this->assertSame($plain, $codec->decompress($compressed, strlen($plain), 1024));
    }

    public function test_accepts_output_at_the_exact_maximum_size(): void
    {
        $codec = new ZstdCodec;
        $plain = str_repeat('A', 1000);
        $compressed = $codec->compress($plain);

        $this->assertSame($plain, $codec->decompress($compressed, 1000, 1000));
    }

    public function test_rejects_output_above_the_maximum_size(): void
    {
        $codec = new ZstdCodec;
        $compressed = $codec->compress(str_repeat('A', 200));

        try {
            $codec->decompress($compressed, 200, 100);
        } catch (StorageException $exception) {
            $this->assertSame('chunk_too_large', $exception->errorCode);
            $this->assertSame('Decompressed output exceeds the configured limit.', $exception->getMessage());

            return;
        }

        $this->fail('Decompression above the configured limit was not rejected.');
    }

    public function test_rejects_an_expected_size_mismatch(): void
    {
        $codec = new ZstdCodec;
        $plain = str_repeat('A', 100);
        $compressed = $codec->compress($plain);

        try {
            $codec->decompress($compressed, 99, 1000);
        } catch (StorageException $exception) {
            $this->assertSame('chunk_size_mismatch', $exception->errorCode);

            return;
        }

        $this->fail('A declared size mismatch was not rejected.');
    }

    public function test_rejects_invalid_compressed_input(): void
    {
        $codec = new ZstdCodec;

        try {
            $codec->decompress('not a zstd frame at all', 100, 1000);
        } catch (StorageException $exception) {
            $this->assertSame('decompression_failed', $exception->errorCode);

            return;
        }

        $this->fail('An invalid frame was not rejected.');
    }

    public function test_rejects_truncated_compressed_input(): void
    {
        $codec = new ZstdCodec;
        $compressed = $codec->compress(str_repeat('A', 1000));
        $truncated = substr($compressed, 0, intdiv(strlen($compressed), 2));

        try {
            $codec->decompress($truncated, 1000, 2000);
        } catch (StorageException $exception) {
            $this->assertSame('chunk_size_mismatch', $exception->errorCode);

            return;
        }

        $this->fail('A truncated frame was not rejected.');
    }

    public function test_removes_temporary_file_after_a_failed_decompression(): void
    {
        $codec = new ZstdCodec;
        $compressed = $codec->compress(str_repeat('A', 200));
        $before = glob(sys_get_temp_dir().DIRECTORY_SEPARATOR.'zstd_*') ?: [];

        try {
            $codec->decompress($compressed, 200, 100);
        } catch (StorageException) {
            // Expected: output exceeds the limit.
        }

        $this->assertSame([], array_values(array_diff(glob(sys_get_temp_dir().DIRECTORY_SEPARATOR.'zstd_*') ?: [], $before)));
    }
}
