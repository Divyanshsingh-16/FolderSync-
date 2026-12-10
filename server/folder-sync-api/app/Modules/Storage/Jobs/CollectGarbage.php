<?php

namespace App\Modules\Storage\Jobs;

use App\Modules\Storage\Services\GarbageCollector;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class CollectGarbage implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly bool $dryRun = false) {}

    public function uniqueId(): string
    {
        return 'collect-garbage';
    }

    public function handle(GarbageCollector $collector): void
    {
        $collector->collect($this->dryRun);
    }
}
