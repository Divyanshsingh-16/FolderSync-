<?php

namespace App\Modules\Storage\Jobs;

use App\Modules\Storage\Enums\ChunkState;
use App\Modules\Storage\Exceptions\StorageException;
use App\Modules\Storage\Models\StorageChunk;
use App\Modules\Storage\Services\ReplicationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class ReplicateChunk implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries;

    /** @var array<int, int> */
    public array $backoff;

    public function __construct(public readonly int $chunkId)
    {
        $this->tries = (int) config('foldersync.storage.replication.tries');
        $this->backoff = (array) config('foldersync.storage.replication.backoff_seconds', []);
    }

    public function uniqueId(): string
    {
        return 'replicate-chunk-'.$this->chunkId;
    }

    public function handle(ReplicationService $replication): void
    {
        $chunk = StorageChunk::find($this->chunkId);

        if ($chunk === null || in_array($chunk->state, [ChunkState::Deleted, ChunkState::Deleting], true)) {
            return;
        }

        try {
            $replication->replicate($chunk);
        } catch (StorageException $exception) {
            if ($exception->errorCode === 'primary_unavailable') {
                $this->release(60);
            }

            throw $exception;
        }
    }

    public function failed(?\Throwable $exception): void
    {
        report($exception);
    }
}
