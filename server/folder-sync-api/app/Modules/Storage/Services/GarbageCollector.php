<?php

namespace App\Modules\Storage\Services;

use App\Modules\Storage\Enums\BackupEventType;
use App\Modules\Storage\Enums\ChunkState;
use App\Modules\Storage\Enums\ObjectLocation;
use App\Modules\Storage\Enums\ObjectState;
use App\Modules\Storage\Models\BackupEvent;
use App\Modules\Storage\Models\SnapshotChunk;
use App\Modules\Storage\Models\StorageChunk;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class GarbageCollector
{
    public function __construct(
        private readonly PrimaryObjectStore $primary,
        private readonly ReplicationService $replication,
    ) {}

    /**
     * @return array<int, array{chunk_id: int, sha256: string}>
     */
    public function collect(bool $dryRun = false, ?int $limit = null): array
    {
        $limit ??= (int) config('foldersync.storage.gc_batch_size');
        $cutoff = now()->subDays((int) config('foldersync.storage.gc_grace_days'));

        $candidates = StorageChunk::where('state', ChunkState::Unreferenced)
            ->where('ref_count', 0)
            ->where('updated_at', '<', $cutoff)
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $collected = [];

        foreach ($candidates as $candidate) {
            $result = DB::transaction(function () use ($candidate, $dryRun): ?array {
                /** @var StorageChunk $chunk */
                $chunk = StorageChunk::where('id', $candidate->id)->lockForUpdate()->firstOrFail();

                if ($chunk->ref_count > 0 || $chunk->state !== ChunkState::Unreferenced) {
                    return null;
                }

                if (SnapshotChunk::where('chunk_id', $chunk->id)->exists()) {
                    return null;
                }

                if ($dryRun) {
                    return ['chunk_id' => $chunk->id, 'sha256' => $chunk->sha256];
                }

                // Mark all state as Deleting/Deleted inside the transaction first.
                // Filesystem operations happen after the transaction commits so that
                // a rollback never leaves disk/S3 state out of sync with the database.
                $chunk->forceFill(['state' => ChunkState::Deleting])->save();

                $chunk->objects()->where('location', ObjectLocation::Primary)
                    ->update(['state' => ObjectState::Deleted]);

                $chunk->objects()->where('location', ObjectLocation::S3)
                    ->update(['state' => ObjectState::Deleted]);

                $chunk->forceFill(['state' => ChunkState::Deleted])->save();

                BackupEvent::create([
                    'tenant_id' => $chunk->tenant_id,
                    'event_type' => BackupEventType::ChunkCollected,
                    'payload_json' => ['chunk_id' => $chunk->id, 'sha256' => $chunk->sha256],
                ]);

                return ['chunk_id' => $chunk->id, 'sha256' => $chunk->sha256];
            });

            if ($result !== null) {
                $collected[] = $result;

                // Filesystem cleanup happens outside the transaction. If these fail,
                // the database already reflects the desired state and a future GC run
                // or operator intervention can clean up orphaned objects.
                $chunk = StorageChunk::find($result['chunk_id']);
                if ($chunk !== null) {
                    $primary = $chunk->objects()->where('location', ObjectLocation::Primary)->first();
                    if ($primary !== null) {
                        try {
                            $this->primary->delete($primary->path_or_key);
                        } catch (\Throwable $exception) {
                            Log::warning('GC primary delete failed', [
                                'chunk_id' => $chunk->id,
                                'path' => $primary->path_or_key,
                                'error' => $exception->getMessage(),
                            ]);
                        }
                    }

                    try {
                        $this->replication->deleteReplica($chunk);
                    } catch (\Throwable $exception) {
                        Log::warning('GC replica delete failed', [
                            'chunk_id' => $chunk->id,
                            'error' => $exception->getMessage(),
                        ]);
                    }
                }
            }
        }

        return $collected;
    }
}
