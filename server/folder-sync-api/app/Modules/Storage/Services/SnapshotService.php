<?php

namespace App\Modules\Storage\Services;

use App\Modules\Billing\Models\StorageUsage;
use App\Modules\Billing\Services\PlanCatalog;
use App\Modules\Storage\Enums\BackupEventType;
use App\Modules\Storage\Enums\BackupJobStatus;
use App\Modules\Storage\Enums\BackupSnapshotStatus;
use App\Modules\Storage\Enums\ChunkState;
use App\Modules\Storage\Enums\ObjectLocation;
use App\Modules\Storage\Enums\ObjectState;
use App\Modules\Storage\Exceptions\StorageException;
use App\Modules\Storage\Jobs\ReplicateChunk;
use App\Modules\Storage\Models\BackupEvent;
use App\Modules\Storage\Models\BackupFile;
use App\Modules\Storage\Models\BackupJob;
use App\Modules\Storage\Models\BackupSnapshot;
use App\Modules\Storage\Models\SnapshotChunk;
use App\Modules\Storage\Models\StorageChunk;
use App\Modules\Storage\Support\ZstdCodec;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;

final class SnapshotService
{
    public function __construct(
        private readonly PrimaryObjectStore $primary,
        private readonly ZstdCodec $codec,
        private readonly PlanCatalog $plans,
    ) {}

    public function commit(BackupJob $job): BackupSnapshot
    {
        abort_unless($job->status === BackupJobStatus::Uploading || $job->status === BackupJobStatus::Open, 409, 'The job cannot be committed.');

        $manifest = $job->manifest_json;

        if (! is_array($manifest) || ! isset($manifest['files']) || ! is_array($manifest['files'])) {
            throw new StorageException('The job has no valid manifest.', 'manifest_invalid');
        }

        $tenant = $job->tenant()->firstOrFail();
        $files = [];
        $references = [];
        $newBytes = 0;

        foreach ($manifest['files'] as $entry) {
            $validated = $this->validateEntry($entry);
            $files[] = $validated;

            foreach ($validated['chunks'] as $reference) {
                $chunk = StorageChunk::where('tenant_id', $tenant->id)
                    ->where('sha256', $reference['sha256'])
                    ->first();

                if ($chunk === null) {
                    throw new StorageException('Manifest references a missing chunk.', 'manifest_invalid');
                }

                $primary = $chunk->objects()->where('location', ObjectLocation::Primary)->first();

                if ($primary === null || $primary->state !== ObjectState::Available) {
                    throw new StorageException('Manifest references an unavailable chunk.', 'manifest_invalid');
                }

                $plain = $this->codec->decompress(
                    $this->primary->read($primary->path_or_key, $primary->checksum),
                    $chunk->plain_size,
                    (int) config('foldersync.storage.max_chunk_bytes'),
                );

                if (! hash_equals($chunk->sha256, hash('sha256', $plain))) {
                    throw new StorageException('A referenced chunk failed verification.', 'chunk_corrupt');
                }

                if (! isset($references[$chunk->id])) {
                    $references[$chunk->id] = [
                        'chunk' => $chunk,
                        'size' => $chunk->stored_size,
                        'new' => $chunk->ref_count === 0,
                    ];

                    if ($chunk->ref_count === 0) {
                        $newBytes += $chunk->stored_size;
                    }
                }
            }
        }

        $quota = $this->quotaFor($tenant);
        $usage = StorageUsage::firstOrNew(['tenant_id' => $tenant->id], [
            'used_bytes' => 0,
            'snapshot_count' => 0,
            'chunk_count' => 0,
        ]);

        if ($usage->used_bytes + $newBytes > $quota) {
            throw new StorageException('The backup would exceed the tenant storage quota.', 'storage_quota_exceeded');
        }

        $manifestBytes = json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $compressedManifest = $this->codec->compress($manifestBytes);
        $manifestHash = hash('sha256', $compressedManifest);
        $relativePath = sprintf(
            'manifests/%s/%s/%s/%s.json.zst',
            substr($tenant->uuid, 0, 2),
            substr($manifestHash, 0, 2),
            substr($manifestHash, 2, 2),
            $manifestHash,
        );

        $stored = $this->primary->writeRaw($relativePath, $compressedManifest);

        $result = DB::transaction(function () use ($job, $tenant, $files, $references, $manifestHash, $stored, $newBytes, $usage): BackupSnapshot {
            $lockedJob = BackupJob::where('id', $job->id)->lockForUpdate()->firstOrFail();
            abort_unless(
                $lockedJob->status === BackupJobStatus::Uploading || $lockedJob->status === BackupJobStatus::Open,
                409,
                'The job was already committed.',
            );

            $snapshot = BackupSnapshot::create([
                'tenant_id' => $tenant->id,
                'backup_job_id' => $lockedJob->id,
                'manifest_sha256' => $manifestHash,
                'manifest_path' => $stored['path'],
                'manifest_size_bytes' => $stored['size'],
                'total_bytes' => array_sum(array_column($files, 'size')),
                'stored_bytes' => array_sum(array_column($references, 'size')),
                'file_count' => count($files),
                'chunk_count' => count($references),
                'status' => BackupSnapshotStatus::Active,
                'tally_company_id' => $lockedJob->tally_company_id,
                'capture_method' => $lockedJob->capture_method,
                'consistency_note' => $this->consistencyNote($lockedJob),
                'tally_version' => $lockedJob->tallyCompany?->tally_version,
            ]);

            foreach ($files as $entry) {
                BackupFile::create([
                    'tenant_id' => $tenant->id,
                    'snapshot_id' => $snapshot->id,
                    'path' => $entry['path'],
                    'entry_type' => $entry['entry_type'],
                    'size_bytes' => $entry['size'],
                    'modified_at' => $entry['modified_at'] ?? null,
                    'file_sha256' => $entry['sha256'],
                    'chunk_count' => count($entry['chunks']),
                    'chunks_json' => $entry['chunks'],
                ]);
            }

            foreach ($references as $reference) {
                /** @var StorageChunk $chunk */
                $chunk = $reference['chunk'];
                SnapshotChunk::create([
                    'tenant_id' => $tenant->id,
                    'snapshot_id' => $snapshot->id,
                    'chunk_id' => $chunk->id,
                    'plain_size' => $chunk->plain_size,
                ]);

                StorageChunk::where('id', $chunk->id)->increment('ref_count');

                if ($reference['new']) {
                    StorageChunk::where('id', $chunk->id)->update(['state' => ChunkState::Stored]);
                }
            }

            $usage->used_bytes += $newBytes;
            $usage->snapshot_count += 1;
            $usage->chunk_count += count(array_filter($references, fn (array $reference) => $reference['new']));
            $usage->computed_at = now();
            $usage->save();

            $lockedJob->forceFill([
                'status' => BackupJobStatus::Completed,
                'manifest_sha256' => $manifestHash,
                'completed_at' => now(),
            ])->save();

            BackupEvent::create([
                'tenant_id' => $tenant->id,
                'backup_job_id' => $lockedJob->id,
                'backup_snapshot_id' => $snapshot->id,
                'event_type' => BackupEventType::SnapshotCommitted,
                'payload_json' => ['file_count' => count($files), 'chunk_count' => count($references)],
            ]);

            return $snapshot;
        });

        if (config('foldersync.storage.replicate_after_commit')) {
            foreach ($references as $reference) {
                ReplicateChunk::dispatch($reference['chunk']->id);
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private function validateEntry(array $entry): array
    {
        $path = $entry['path'] ?? null;

        if (! is_string($path) || $path === '' || str_contains($path, '\\') || str_starts_with($path, '/') || preg_match('/(^|\/)\.\.(\/|$)/', $path)) {
            throw new StorageException('Manifest contains an invalid path.', 'manifest_invalid');
        }

        $type = $entry['entry_type'] ?? 'file';

        if (! in_array($type, ['file', 'directory', 'symlink'], true)) {
            throw new StorageException('Manifest contains an invalid entry type.', 'manifest_invalid');
        }

        $chunks = $entry['chunks'] ?? [];

        if (! is_array($chunks)) {
            throw new StorageException('Manifest entry chunks must be an array.', 'manifest_invalid');
        }

        $normalized = [];

        foreach ($chunks as $chunk) {
            if (! is_array($chunk) || ! isset($chunk['sha256'], $chunk['size'])) {
                throw new StorageException('Manifest chunk reference is invalid.', 'manifest_invalid');
            }

            if (! preg_match('/^[a-f0-9]{64}$/', $chunk['sha256'])) {
                throw new StorageException('Manifest chunk hash is invalid.', 'manifest_invalid');
            }

            $normalized[] = [
                'sha256' => $chunk['sha256'],
                'size' => (int) $chunk['size'],
            ];
        }

        $size = (int) ($entry['size'] ?? 0);
        $sha256 = $entry['sha256'] ?? null;

        if ($type === 'file') {
            if ($size !== array_sum(array_column($normalized, 'size'))) {
                throw new StorageException('Manifest file size does not match its chunks.', 'manifest_invalid');
            }

            if (! is_string($sha256) || ! preg_match('/^[a-f0-9]{64}$/', $sha256)) {
                throw new StorageException('Manifest file hash is invalid.', 'manifest_invalid');
            }

            $context = hash_init('sha256');

            foreach ($normalized as $reference) {
                $chunk = StorageChunk::where('sha256', $reference['sha256'])->first();

                if ($chunk === null) {
                    throw new StorageException('Manifest references a missing chunk.', 'manifest_invalid');
                }

                $primary = $chunk->objects()->where('location', ObjectLocation::Primary)->first();

                if ($primary === null) {
                    throw new StorageException('Manifest references an unavailable chunk.', 'manifest_invalid');
                }

                hash_update(
                    $context,
                    $this->codec->decompress(
                        $this->primary->read($primary->path_or_key, $primary->checksum),
                        $chunk->plain_size,
                        (int) config('foldersync.storage.max_chunk_bytes'),
                    ),
                );
            }

            if (! hash_equals($sha256, hash_final($context))) {
                throw new StorageException('Manifest file hash does not match its chunks.', 'manifest_invalid');
            }
        }

        return [
            'path' => $path,
            'entry_type' => $type,
            'size' => $size,
            'sha256' => $sha256,
            'modified_at' => $entry['modified_at'] ?? null,
            'chunks' => $normalized,
        ];
    }

    private function consistencyNote(BackupJob $job): ?string
    {
        $method = $job->capture_method;

        if (! is_string($method)) {
            return null;
        }

        $enum = \App\Modules\Tally\Enums\CaptureMethod::tryFrom($method);

        if ($enum === null) {
            return null;
        }

        if ($job->activity_detected && $enum === \App\Modules\Tally\Enums\CaptureMethod::Vss) {
            return 'Point-in-time VSS image; activity was detected during capture. Application consistency not proven.';
        }

        return $enum->consistencyNote();
    }

    private function quotaFor(Tenant $tenant): int
    {
        $subscription = $tenant->subscription()->with('plan')->first();

        return $subscription?->plan->storage_bytes ?? app(PlanCatalog::class)->default()->storage_bytes;
    }
}
