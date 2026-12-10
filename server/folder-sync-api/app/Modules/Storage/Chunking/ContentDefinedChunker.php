<?php

namespace App\Modules\Storage\Chunking;

use Generator;
use RuntimeException;

/**
 * FastCDC-style content-defined chunker with a deterministic gear table.
 * Boundaries depend on content, so inserting bytes in the middle of a file
 * only changes chunks near the insertion point.
 */
final class ContentDefinedChunker implements Chunker
{
    private const BLOCK_SIZE = 65536;

    private const MASK64 = 0x7fffffffffffffff;

    /** @var array<int, int>|null */
    private static ?array $gear = null;

    public function __construct(
        private readonly int $minSize,
        private readonly int $averageSize,
        private readonly int $maxSize,
    ) {}

    public function chunkFile(string $path): Generator
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException('Unable to open the source file for chunking.');
        }

        $mask = max(1, $this->averageSize - 1);
        $buffer = '';
        $bufferStart = 0;
        $anchor = 0;
        $hash = 0;

        try {
            while (! feof($handle)) {
                $block = fread($handle, self::BLOCK_SIZE);

                if ($block === false) {
                    throw new RuntimeException('Unable to read the source file.');
                }

                $buffer .= $block;
                $scan = 0;

                while ($scan < strlen($buffer)) {
                    $hash = ((($hash << 1) & self::MASK64) ^ self::gear()[ord($buffer[$scan])]) & self::MASK64;
                    $absolute = $bufferStart + $scan;
                    $size = $absolute - $anchor + 1;

                    if ($size >= $this->minSize && (($hash & $mask) === 0 || $size >= $this->maxSize)) {
                        $plain = substr($buffer, 0, $scan + 1);
                        yield new ChunkData(hash('sha256', $plain), $plain);

                        $buffer = substr($buffer, $scan + 1);
                        $bufferStart = $absolute + 1;
                        $anchor = $bufferStart;
                        $hash = 0;
                        $scan = 0;

                        continue;
                    }

                    $scan++;
                }
            }

            if ($buffer !== '') {
                yield new ChunkData(hash('sha256', $buffer), $buffer);
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return array<int, int>
     */
    private static function gear(): array
    {
        if (self::$gear === null) {
            $table = [];

            for ($byte = 0; $byte < 256; $byte++) {
                $digest = hash('sha256', (string) $byte, true);
                $unpacked = unpack('P', $digest);
                $table[$byte] = ($unpacked[1] & self::MASK64) ?: 1;
            }

            self::$gear = $table;
        }

        return self::$gear;
    }
}
