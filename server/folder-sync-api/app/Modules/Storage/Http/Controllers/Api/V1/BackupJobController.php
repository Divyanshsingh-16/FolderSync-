<?php

namespace App\Modules\Storage\Http\Controllers\Api\V1;

use App\Modules\Devices\Models\Device;
use App\Modules\Folders\Support\RelativePath;
use App\Modules\Storage\Chunking\ChunkerFactory;
use App\Modules\Storage\Enums\BackupEventType;
use App\Modules\Storage\Enums\BackupJobStatus;
use App\Modules\Storage\Exceptions\StorageException;
use App\Modules\Storage\Http\Requests\ChunkCheckRequest;
use App\Modules\Storage\Http\Requests\StoreBackupJobRequest;
use App\Modules\Storage\Http\Requests\StoreBackupManifestRequest;
use App\Modules\Storage\Http\Resources\BackupJobResource;
use App\Modules\Storage\Http\Resources\BackupSnapshotResource;
use App\Modules\Storage\Models\BackupEvent;
use App\Modules\Storage\Models\BackupJob;
use App\Modules\Storage\Models\StorageChunk;
use App\Modules\Storage\Services\ChunkStore;
use App\Modules\Storage\Services\SnapshotService;
use App\Modules\Storage\Support\ZstdCodec;
use App\Modules\Tenancy\Services\ActiveTenantResolver;
use App\Support\Http\ProblemDetails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class BackupJobController
{
    public function __construct(
        private readonly ActiveTenantResolver $tenants,
        private readonly ChunkStore $chunks,
        private readonly ChunkerFactory $chunkers,
        private readonly SnapshotService $snapshots,
    ) {}

    public function store(StoreBackupJobRequest $request): JsonResponse
    {
        $key = $request->header('X-Idempotency-Key');

        if (! is_string($key) || $key === '') {
            return ProblemDetails::make($request, 422, 'validation_failed', 'Validation failed', 'An idempotency key is required.');
        }

        $tenant = $this->tenants->resolve($request->user());
        Gate::authorize('operateBackups', $tenant);
        $data = $request->validated();
        $fingerprint = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));

        $device = null;

        if (isset($data['device_id'])) {
            $device = Device::where('tenant_id', $tenant->id)->where('uuid', $data['device_id'])->first();

            if ($device === null) {
                return ProblemDetails::make($request, 404, 'not_found', 'Not found', 'The device does not belong to this workspace.');
            }
        }

        $existing = BackupJob::where('tenant_id', $tenant->id)->where('idempotency_key', $key)->first();

        if ($existing !== null) {
            if ($existing->request_fingerprint !== $fingerprint) {
                return ProblemDetails::make($request, 409, 'idempotency_conflict', 'Idempotency conflict');
            }

            return (new BackupJobResource($existing))->response()->setStatusCode(200);
        }

        $job = BackupJob::create([
            'tenant_id' => $tenant->id,
            'device_id' => $device?->id,
            'name' => $data['name'],
            'status' => BackupJobStatus::Open,
            'idempotency_key' => $key,
            'request_fingerprint' => $fingerprint,
            'file_count' => $data['expected_files'] ?? 0,
            'total_bytes' => $data['expected_bytes'] ?? 0,
            'expires_at' => now()->addMinutes((int) config('foldersync.storage.job_ttl_minutes')),
        ]);

        $this->event($job, BackupEventType::JobCreated, ['name' => $job->name]);

        return (new BackupJobResource($job))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $jobUuid): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        Gate::authorize('operateBackups', $tenant);
        $job = $this->findJob($tenant->id, $jobUuid)->load('events');

        return response()->json([
            'data' => new BackupJobResource($job),
            'limits' => [
                'max_chunk_bytes' => (int) config('foldersync.storage.max_chunk_bytes'),
                'max_manifest_bytes' => (int) config('foldersync.storage.max_manifest_bytes'),
                'check_batch_size' => 500,
            ],
        ]);
    }

    public function checkChunks(ChunkCheckRequest $request, string $jobUuid): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        Gate::authorize('operateBackups', $tenant);
        $job = $this->findJob($tenant->id, $jobUuid);
        $this->ensureOpen($job);

        $hashes = $request->validated('sha256');
        $present = StorageChunk::where('tenant_id', $tenant->id)
            ->whereIn('sha256', $hashes)
            ->pluck('sha256')
            ->all();

        return response()->json(['missing' => array_values(array_diff($hashes, $present))]);
    }

    public function uploadChunk(Request $request, string $jobUuid, string $sha256): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        Gate::authorize('operateBackups', $tenant);
        $job = $this->findJob($tenant->id, $jobUuid);
        $this->ensureOpen($job);

        $declared = $request->header('X-Chunk-Plain-Size');
        $plainSize = is_numeric($declared) ? (int) $declared : -1;
        $headerHash = $request->header('X-Chunk-Plain-Sha256');

        if ($headerHash !== null && ! hash_equals(strtolower((string) $headerHash), strtolower($sha256))) {
            return ProblemDetails::make($request, 422, 'chunk_hash_mismatch', 'Chunk hash mismatch');
        }

        $maxChunkBytes = (int) config('foldersync.storage.max_chunk_bytes');
        $declaredLength = $request->header('Content-Length');

        if (is_numeric($declaredLength) && (int) $declaredLength > $maxChunkBytes) {
            $this->event($job, BackupEventType::ChunkRejected, [
                'sha256' => $sha256,
                'error' => 'chunk_too_large',
            ]);

            return ProblemDetails::make($request, 413, 'file_too_large', 'Payload too large', 'The chunk exceeds the configured maximum size.');
        }

        $temporary = tempnam(sys_get_temp_dir(), 'chunk_');

        if ($temporary === false) {
            return ProblemDetails::make($request, 500, 'internal_error', 'Internal server error');
        }

        $input = $request->getContent(true);

        try {
            try {
                $fits = $this->copyBoundedBody($input, $temporary, $maxChunkBytes);
            } catch (StorageException $exception) {
                $this->event($job, BackupEventType::ChunkRejected, [
                    'sha256' => $sha256,
                    'error' => $exception->errorCode,
                ]);

                return ProblemDetails::make($request, $exception->getCode() ?: 422, $exception->errorCode, 'Chunk rejected', $exception->getMessage());
            }

            if (! $fits) {
                $this->event($job, BackupEventType::ChunkRejected, [
                    'sha256' => $sha256,
                    'error' => 'chunk_too_large',
                ]);

                return ProblemDetails::make($request, 413, 'file_too_large', 'Payload too large', 'The chunk exceeds the configured maximum size.');
            }

            $compressed = file_get_contents($temporary);

            if ($compressed === false) {
                throw new StorageException('Unable to read the staged chunk.', 'upload_read_error', 500);
            }

            $result = $this->chunks->store($tenant, strtolower($sha256), $plainSize, $compressed);
        } catch (StorageException $exception) {
            $this->event($job, BackupEventType::ChunkRejected, [
                'sha256' => $sha256,
                'error' => $exception->errorCode,
            ]);

            return ProblemDetails::make($request, $exception->getCode() ?: 422, $exception->errorCode, 'Chunk rejected', $exception->getMessage());
        } finally {
            if (is_resource($input)) {
                fclose($input);
            }

            unlink($temporary);
        }

        if ($job->status === BackupJobStatus::Open) {
            $job->forceFill(['status' => BackupJobStatus::Uploading])->save();
        }

        $this->event($job, $result['deduplicated'] ? BackupEventType::ChunkDeduplicated : BackupEventType::ChunkReceived, [
            'sha256' => $sha256,
            'chunk_id' => $result['chunk']->id,
        ]);

        return response()->json([
            'stored' => true,
            'deduplicated' => $result['deduplicated'],
            'sha256' => $sha256,
        ]);
    }

    public function uploadWholeFile(Request $request, string $jobUuid): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        Gate::authorize('operateBackups', $tenant);
        $job = $this->findJob($tenant->id, $jobUuid);
        $this->ensureOpen($job);

        $path = $request->header('X-File-Path');

        if (! RelativePath::isValid($path)) {
            return ProblemDetails::make($request, 422, 'validation_failed', 'Validation failed', 'A valid relative X-File-Path header is required.');
        }

        $maxFileBytes = (int) config('foldersync.storage.max_file_bytes');
        $declaredLength = $request->header('Content-Length');

        if (is_numeric($declaredLength) && (int) $declaredLength > $maxFileBytes) {
            return ProblemDetails::make($request, 413, 'file_too_large', 'Payload too large', 'The uploaded file exceeds the configured maximum size.');
        }

        $temporary = tempnam(sys_get_temp_dir(), 'upload_');

        if ($temporary === false) {
            return ProblemDetails::make($request, 500, 'internal_error', 'Internal server error');
        }

        $input = $request->getContent(true);

        try {
            try {
                $fits = $this->copyBoundedBody($input, $temporary, $maxFileBytes);
            } catch (StorageException $exception) {
                return ProblemDetails::make($request, $exception->getCode() ?: 422, $exception->errorCode, 'Upload failed', $exception->getMessage());
            }

            if (! $fits) {
                return ProblemDetails::make($request, 413, 'file_too_large', 'Payload too large', 'The uploaded file exceeds the configured maximum size.');
            }

            $references = [];
            $plainSize = filesize($temporary) ?: 0;

            foreach ($this->chunkers->make()->chunkFile($temporary) as $chunk) {
                $result = $this->chunks->store(
                    $tenant,
                    $chunk->sha256,
                    $chunk->plainSize(),
                    app(ZstdCodec::class)->compress($chunk->plain),
                );

                $references[] = [
                    'sha256' => $chunk->sha256,
                    'size' => $chunk->plainSize(),
                ];

                $this->event($job, BackupEventType::ChunkReceived, [
                    'sha256' => $chunk->sha256,
                    'chunk_id' => $result['chunk']->id,
                ]);
            }

            $entry = [
                'path' => $path,
                'entry_type' => 'file',
                'size' => $plainSize,
                'sha256' => hash_file('sha256', $temporary),
                'modified_at' => $request->header('X-File-Modified-At'),
                'chunks' => $references,
            ];

            $manifest = $job->manifest_json ?? ['version' => 1, 'files' => []];
            $manifest['files'] = array_values(array_filter(
                $manifest['files'],
                fn (array $item) => $item['path'] !== $path,
            ));
            $manifest['files'][] = $entry;

            $job->forceFill([
                'status' => BackupJobStatus::Uploading,
                'manifest_json' => $manifest,
                'file_count' => count($manifest['files']),
            ])->save();

            $this->event($job, BackupEventType::ManifestUpdated, ['path' => $path]);

            return response()->json(['file' => $entry], 201);
        } finally {
            if (is_resource($input)) {
                fclose($input);
            }

            unlink($temporary);
        }
    }

    /**
     * Streams the request body into the temporary file without buffering the
     * whole body in memory. At most $limit bytes are written; the first read
     * that crosses the limit aborts the copy before those bytes are written.
     *
     * @param  resource  $input
     */
    private function copyBoundedBody(mixed $input, string $temporary, int $limit): bool
    {
        $target = fopen($temporary, 'wb');

        if ($target === false) {
            throw new StorageException('Unable to open the temporary upload file.', 'storage_temp_error', 500);
        }

        $written = 0;

        try {
            while (! feof($input)) {
                $bytes = fread($input, 65536);

                if ($bytes === false) {
                    throw new StorageException('Unable to read the uploaded file.', 'upload_read_error', 500);
                }

                if ($bytes === '') {
                    break;
                }

                $written += strlen($bytes);

                if ($written > $limit) {
                    return false;
                }

                $result = fwrite($target, $bytes);

                if ($result === false || $result !== strlen($bytes)) {
                    throw new StorageException('Unable to write the temporary upload file.', 'storage_temp_error', 500);
                }
            }

            return true;
        } finally {
            fclose($target);
        }
    }

    public function uploadManifest(StoreBackupManifestRequest $request, string $jobUuid): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        Gate::authorize('operateBackups', $tenant);
        $job = $this->findJob($tenant->id, $jobUuid);
        $this->ensureOpen($job);

        $entries = $request->entries();
        $incomingPaths = array_column($entries, 'path');
        $manifest = $job->manifest_json ?? ['version' => 1, 'files' => []];
        $manifest['files'] = array_values(array_filter(
            $manifest['files'] ?? [],
            static fn (array $item): bool => ! in_array($item['path'], $incomingPaths, true),
        ));

        foreach ($entries as $entry) {
            $manifest['files'][] = $entry;
        }

        $job->forceFill([
            'status' => BackupJobStatus::Uploading,
            'manifest_json' => $manifest,
            'file_count' => count($manifest['files']),
        ])->save();

        $this->event($job, BackupEventType::ManifestUpdated, ['files' => count($entries)]);

        return response()->json(['files' => $entries], 201);
    }

    public function complete(Request $request, string $jobUuid): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        Gate::authorize('operateBackups', $tenant);
        $job = $this->findJob($tenant->id, $jobUuid);

        try {
            $snapshot = $this->snapshots->commit($job);
        } catch (StorageException $exception) {
            return ProblemDetails::make($request, $exception->getCode() ?: 422, $exception->errorCode, 'Snapshot commit failed', $exception->getMessage());
        }

        return (new BackupSnapshotResource($snapshot))->response()->setStatusCode(201);
    }

    private function findJob(int $tenantId, string $uuid): BackupJob
    {
        return BackupJob::where('tenant_id', $tenantId)->where('uuid', $uuid)->firstOrFail();
    }

    private function ensureOpen(BackupJob $job): void
    {
        abort_unless(
            in_array($job->status, [BackupJobStatus::Open, BackupJobStatus::Uploading], true),
            409,
            'The job is not open for uploads.',
        );
    }

    private function event(BackupJob $job, BackupEventType $type, array $payload): void
    {
        BackupEvent::create([
            'tenant_id' => $job->tenant_id,
            'backup_job_id' => $job->id,
            'event_type' => $type,
            'payload_json' => $payload,
        ]);
    }
}
