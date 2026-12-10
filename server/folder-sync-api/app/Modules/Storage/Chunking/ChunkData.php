<?php

namespace App\Modules\Storage\Chunking;

readonly class ChunkData
{
    public function __construct(
        public string $sha256,
        public string $plain,
    ) {}

    public function plainSize(): int
    {
        return strlen($this->plain);
    }
}
