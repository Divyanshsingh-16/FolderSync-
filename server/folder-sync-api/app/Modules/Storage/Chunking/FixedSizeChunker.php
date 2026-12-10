<?php

namespace App\Modules\Storage\Chunking;

use Generator;
use RuntimeException;

final class FixedSizeChunker implements Chunker
{
    public function __construct(private readonly int $chunkSize) {}

    public function chunkFile(string $path): Generator
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException('Unable to open the source file for chunking.');
        }

        try {
            while (! feof($handle)) {
                $plain = fread($handle, $this->chunkSize);

                if ($plain === false) {
                    throw new RuntimeException('Unable to read the source file.');
                }

                if ($plain === '') {
                    break;
                }

                yield new ChunkData(hash('sha256', $plain), $plain);
            }
        } finally {
            fclose($handle);
        }
    }
}
