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

                $chunk->forceFill(['state' => ChunkState::Deleting])->save();

                $primary = $chunk->objects()->where('location', ObjectLocation::Primary)->first();

                if ($primary !== null) {
                    $this->primary->delete($primary->path_or_key);
                    $primary->forceFill(['state' => ObjectState::Deleted])->save();
                }

                $this->replication->deleteReplica($chunk);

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
            }
        }

        return $collected;
    }
}
