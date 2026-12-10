<?php

namespace App\Modules\Storage\Services;

use App\Modules\Storage\Enums\BackupEventType;
use App\Modules\Storage\Enums\ObjectLocation;
use App\Modules\Storage\Enums\ObjectState;
use App\Modules\Storage\Exceptions\StorageException;
use App\Modules\Storage\Models\BackupEvent;
use App\Modules\Storage\Models\BackupFile;
use App\Modules\Storage\Models\BackupSnapshot;
use App\Modules\Storage\Models\StorageChunk;
use App\Modules\Storage\Support\ZstdCodec;
use Illuminate\Support\Facades\Storage;

final class RestoreService
{
    public function __construct(
        private readonly PrimaryObjectStore $primary,
        private readonly ZstdCodec $codec,
    ) {}

    /**
     * Reconstructs a file into a temporary path and verifies its whole-file hash.
     *
     * @return array{path: string, sha256: string, size: int}
     */
    public function restoreFile(BackupSnapshot $snapshot, BackupFile $file): array
    {
        abort_unless($file->snapshot_id === $snapshot->id, 404);

        $tenant = $snapshot->tenant()->firstOrFail();
        $temporary = tempnam(sys_get_temp_dir(), 'restore_');

        if ($temporary === false) {
            throw new StorageException('Unable to create the restore staging file.', 'restore_staging_error');
        }

        $context = hash_init('sha256');
        $written = 0;
        $handle = fopen($temporary, 'wb');

        if ($handle === false) {
            unlink($temporary);
            throw new StorageException('Unable to open the restore staging file.', 'restore_staging_error');
        }

        try {
            foreach ($file->chunks_json ?? [] as $reference) {
                $chunk = StorageChunk::where('tenant_id', $tenant->id)
                    ->where('sha256', $reference['sha256'])
                    ->firstOrFail();

                $plain = $this->codec->decompress(
                    $this->readCompressed($chunk),
                    $chunk->plain_size,
                    (int) config('foldersync.storage.max_chunk_bytes'),
                );

                if (! hash_equals($chunk->sha256, hash('sha256', $plain))) {
                    throw new StorageException('Restored chunk failed checksum verification.', 'chunk_corrupt');
                }

                fwrite($handle, $plain);
                hash_update($context, $plain);
                $written += strlen($plain);
            }
        } finally {
            fclose($handle);
        }

        $sha256 = hash_final($context);

        if ($file->file_sha256 !== null && ! hash_equals($file->file_sha256, $sha256)) {
            unlink($temporary);
            throw new StorageException('Restored file failed whole-file verification.', 'restore_verification_failed');
        }

        if ($written !== $file->size_bytes) {
            unlink($temporary);
            throw new StorageException('Restored file size does not match the manifest.', 'restore_verification_failed');
        }

        BackupEvent::create([
            'tenant_id' => $tenant->id,
            'backup_snapshot_id' => $snapshot->id,
            'event_type' => BackupEventType::SnapshotRestore,
            'payload_json' => ['file_id' => $file->id, 'path' => $file->path],
        ]);

        return ['path' => $temporary, 'sha256' => $sha256, 'size' => $written];
    }

    public function compressedChunk(BackupSnapshot $snapshot, string $sha256): string
    {
        $tenant = $snapshot->tenant()->firstOrFail();
        $chunk = StorageChunk::where('tenant_id', $tenant->id)->where('sha256', $sha256)->firstOrFail();

        return $this->readCompressed($chunk);
    }

    private function readCompressed(StorageChunk $chunk): string
    {
        $primary = $chunk->objects()->where('location', ObjectLocation::Primary)->first();

        if ($primary !== null && $primary->state === ObjectState::Available) {
            try {
                return $this->primary->read($primary->path_or_key, $primary->checksum);
            } catch (StorageException $exception) {
                if ($exception->errorCode !== 'chunk_corrupt' && $exception->errorCode !== 'chunk_missing') {
                    throw $exception;
                }
            }
        }

        $replica = $chunk->objects()->where('location', ObjectLocation::S3)->first();

        if ($replica === null || $replica->state !== ObjectState::Available) {
            throw new StorageException('No verified copy of the chunk is available.', 'chunk_unavailable');
        }

        $bytes = Storage::disk((string) config('foldersync.storage.s3_disk'))->get($replica->path_or_key);

        if (! hash_equals($replica->checksum, hash('sha256', $bytes))) {
            throw new StorageException('S3 replica failed checksum verification.', 'chunk_corrupt');
        }

        return $bytes;
    }
}
