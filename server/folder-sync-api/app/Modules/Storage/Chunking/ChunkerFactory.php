<?php

namespace App\Modules\Storage\Chunking;

use InvalidArgumentException;

final class ChunkerFactory
{
    public function make(?string $strategy = null): Chunker
    {
        return match ($strategy ?? config('foldersync.chunking.strategy')) {
            'fixed' => new FixedSizeChunker((int) config('foldersync.chunking.fixed_size')),
            'cdc' => new ContentDefinedChunker(
                (int) config('foldersync.chunking.cdc.min_size'),
                (int) config('foldersync.chunking.cdc.average_size'),
                (int) config('foldersync.chunking.cdc.max_size'),
            ),
            default => throw new InvalidArgumentException('Unknown chunking strategy.'),
        };
    }
}
