<?php

namespace App\Modules\Storage\Services;

use App\Modules\Storage\Enums\BackupEventType;
use App\Modules\Storage\Enums\ChunkState;
use App\Modules\Storage\Enums\ObjectLocation;
use App\Modules\Storage\Enums\ObjectState;
use App\Modules\Storage\Exceptions\StorageException;
use App\Modules\Storage\Models\BackupEvent;
use App\Modules\Storage\Models\StorageChunk;
use App\Modules\Storage\Models\StorageObject;
use Illuminate\Support\Facades\Storage;

final class ReplicationService
{
    public function __construct(private readonly PrimaryObjectStore $primary) {}

    public function replicate(StorageChunk $chunk): StorageObject
    {
        $primaryObject = $chunk->objects()->where('location', ObjectLocation::Primary)->firstOrFail();

        if ($primaryObject->state !== ObjectState::Available) {
            throw new StorageException('Primary object is not available for replication.', 'primary_unavailable');
        }

        // Idempotent: if an S3 replica already exists in Available state,
        // verify it and return it without re-uploading.
        $existingReplica = $chunk->objects()->where('location', ObjectLocation::S3)->first();
        if ($existingReplica !== null && $existingReplica->state === ObjectState::Available) {
            $this->verify($chunk);

            StorageChunk::where('id', $chunk->id)
                ->where('state', ChunkState::Stored)
                ->update(['state' => ChunkState::Replicated]);

            return $existingReplica->fresh();
        }

        $bytes = $this->primary->read($primaryObject->path_or_key, $primaryObject->checksum);
        $disk = (string) config('foldersync.storage.s3_disk');
        $key = $this->key($chunk);

        try {
            $diskInstance = Storage::disk($disk);
            $diskInstance->put($key, $bytes);

            if (! $diskInstance->exists($key)) {
                throw new StorageException('S3 object was not created.', 'replica_missing');
            }

            $stored = $diskInstance->get($key);

            if (! hash_equals($primaryObject->checksum, hash('sha256', $stored))) {
                throw new StorageException('S3 replica checksum does not match.', 'replica_checksum_mismatch');
            }

            if (strlen($stored) !== $primaryObject->size_bytes) {
                throw new StorageException('S3 replica size does not match.', 'replica_size_mismatch');
            }
        } catch (\Throwable $exception) {
            $this->markFailed($chunk, $exception->getMessage());

            if ($exception instanceof StorageException) {
                throw $exception;
            }

            throw new StorageException('S3 replication failed: '.$exception->getMessage(), 'replication_failed');
        }

        $object = StorageObject::updateOrCreate(
            ['chunk_id' => $chunk->id, 'location' => ObjectLocation::S3],
            [
                'tenant_id' => $chunk->tenant_id,
                'path_or_key' => $key,
                'state' => ObjectState::Available,
                'size_bytes' => $primaryObject->size_bytes,
                'checksum' => $primaryObject->checksum,
                'last_verified_at' => now(),
            ],
        );

        StorageChunk::where('id', $chunk->id)
            ->where('state', ChunkState::Stored)
            ->update(['state' => ChunkState::Replicated]);

        BackupEvent::create([
            'tenant_id' => $chunk->tenant_id,
            'event_type' => BackupEventType::ReplicaAvailable,
            'payload_json' => ['chunk_id' => $chunk->id, 'key' => $key],
        ]);

        return $object;
    }

    public function verify(StorageChunk $chunk): bool
    {
        $replica = $chunk->objects()->where('location', ObjectLocation::S3)->firstOrFail();
        $disk = Storage::disk((string) config('foldersync.storage.s3_disk'));

        if (! $disk->exists($replica->path_or_key)) {
            throw new StorageException('S3 replica is missing.', 'replica_missing');
        }

        $bytes = $disk->get($replica->path_or_key);

        if (! hash_equals($replica->checksum, hash('sha256', $bytes))) {
            $replica->forceFill(['state' => ObjectState::Failed, 'last_verified_at' => now()])->save();

            throw new StorageException('S3 replica failed verification.', 'replica_checksum_mismatch');
        }

        $replica->forceFill(['last_verified_at' => now(), 'state' => ObjectState::Available])->save();

        return true;
    }

    public function deleteReplica(StorageChunk $chunk): void
    {
        $replica = $chunk->objects()->where('location', ObjectLocation::S3)->first();

        if ($replica === null) {
            return;
        }

        Storage::disk((string) config('foldersync.storage.s3_disk'))->delete($replica->path_or_key);
        $replica->forceFill(['state' => ObjectState::Deleted])->save();
    }

    public function key(StorageChunk $chunk): string
    {
        $tenant = $chunk->tenant()->firstOrFail();

        return sprintf(
            'tenants/%s/chunks/%s/%s/%s.zst',
            $tenant->uuid,
            substr($chunk->sha256, 0, 2),
            substr($chunk->sha256, 2, 2),
            $chunk->sha256,
        );
    }

    private function markFailed(StorageChunk $chunk, string $message): void
    {
        StorageObject::updateOrCreate(
            ['chunk_id' => $chunk->id, 'location' => ObjectLocation::S3],
            [
                'tenant_id' => $chunk->tenant_id,
                'path_or_key' => $this->key($chunk),
                'state' => ObjectState::Failed,
            ],
        );

        BackupEvent::create([
            'tenant_id' => $chunk->tenant_id,
            'event_type' => BackupEventType::ReplicaFailed,
            'payload_json' => ['chunk_id' => $chunk->id, 'message' => mb_substr($message, 0, 500)],
        ]);
    }
}
