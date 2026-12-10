<?php

namespace App\Modules\Storage\Chunking;

use Generator;

interface Chunker
{
    /**
     * @return Generator<int, ChunkData>
     */
    public function chunkFile(string $path): Generator;
}
