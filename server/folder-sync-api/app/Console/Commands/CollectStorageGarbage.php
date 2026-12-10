<?php

namespace App\Console\Commands;

use App\Modules\Storage\Services\GarbageCollector;
use Illuminate\Console\Command;

class CollectStorageGarbage extends Command
{
    protected $signature = 'storage:collect-garbage {--dry-run}';

    protected $description = 'Collect unreferenced chunks after the configured grace period';

    public function handle(GarbageCollector $collector): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $collected = $collector->collect($dryRun);

        $this->table(
            ['Chunk ID', 'SHA-256'],
            array_map(fn (array $item): array => [$item['chunk_id'], $item['sha256']], $collected),
        );

        $this->info(sprintf('%s %d chunk(s).', $dryRun ? 'Would collect' : 'Collected', count($collected)));

        return self::SUCCESS;
    }
}
