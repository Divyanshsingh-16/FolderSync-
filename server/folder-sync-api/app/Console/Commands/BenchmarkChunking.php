<?php

namespace App\Console\Commands;

use App\Modules\Storage\Chunking\ChunkerFactory;
use Illuminate\Console\Command;

class BenchmarkChunking extends Command
{
    protected $signature = 'storage:benchmark-chunking {path} {--strategy=both}';

    protected $description = 'Compare fixed-size and content-defined chunking on a representative file or directory';

    public function handle(ChunkerFactory $factory): int
    {
        $path = (string) $this->argument('path');

        if (! is_file($path)) {
            $this->error('The path must be a single readable file.');

            return self::FAILURE;
        }

        $strategies = $this->option('strategy') === 'both'
            ? ['fixed', 'cdc']
            : [(string) $this->option('strategy')];

        $rows = [];

        foreach ($strategies as $strategy) {
            $total = 0;
            $unique = [];

            foreach ($factory->make($strategy)->chunkFile($path) as $chunk) {
                $total++;
                $unique[$chunk->sha256] = true;
            }

            $rows[] = [
                $strategy,
                $total,
                count($unique),
                $total > 0 ? round(100 * (1 - count($unique) / $total), 2).'%' : '0%',
            ];
        }

        $this->table(['Strategy', 'Chunks', 'Unique chunks', 'In-file dedupe'], $rows);
        $this->line('Run this against representative Tally data before changing chunk sizes.');

        return self::SUCCESS;
    }
}
