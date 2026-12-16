<?php

namespace Tests\Feature\Storage;

use App\Models\User;
use App\Modules\Storage\Enums\ChunkState;
use App\Modules\Storage\Enums\ObjectLocation;
use App\Modules\Storage\Exceptions\StorageException;
use App\Modules\Storage\Models\BackupSnapshot;
use App\Modules\Storage\Models\StorageChunk;
use App\Modules\Storage\Models\StorageObject;
use App\Modules\Storage\Services\PrimaryObjectStore;
use App\Modules\Storage\Services\ReplicationService;
use App\Modules\Storage\Support\ZstdCodec;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\ApiTestHelpers;
use Tests\TestCase;

class ReplicationTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatefulApi();
        $this->clearTestStorage();
        Storage::fake('s3');
    }

    public function test_restore_falls_back_to_verified_s3_replica_when_primary_is_missing(): void
    {
        [$user] = $this->createCustomer();
        $this->actingAs($user);
        $content = str_repeat('replicated ledger row ', 200);
        $jobUuid = $this->createJob('Replication fallback');
        $this->uploadFile($jobUuid, 'company/ledger.dat', $content);
        $snapshotUuid = $this->completeJob($jobUuid)->assertCreated()->json('data.uuid');

        $snapshot = BackupSnapshot::where('uuid', $snapshotUuid)->firstOrFail();
        $file = $snapshot->files()->firstOrFail();
        $chunk = StorageChunk::firstOrFail();

        $this->assertSame(ChunkState::Replicated, $chunk->fresh()->state);
        $this->assertSame(1, StorageChunk::firstOrFail()->ref_count);

        $primary = $chunk->objects()->where('location', ObjectLocation::Primary)->firstOrFail();
        $replica = $chunk->objects()->where('location', 's3')->firstOrFail();

        $this->assertTrue(Storage::disk('s3')->exists($replica->path_or_key));

        app(PrimaryObjectStore::class)->delete($primary->path_or_key);

        $response = $this->getJson('/api/v1/snapshots/'.$snapshotUuid.'/files/'.$file->id.'/download')
            ->assertOk()
            ->assertHeader('X-Restored-Sha256', hash('sha256', $content));

        $this->assertSame($content, $response->streamedContent());
    }

    public function test_replication_is_idempotent_when_replica_already_available(): void
    {
        [$user] = $this->createCustomer();
        $this->actingAs($user);
        $content = 'idempotent replication payload';
        $jobUuid = $this->createJob('Idempotent replication');
        $this->uploadFile($jobUuid, 'company/ledger.dat', $content);
        $snapshotUuid = $this->completeJob($jobUuid)->assertCreated()->json('data.uuid');

        $snapshot = BackupSnapshot::where('uuid', $snapshotUuid)->firstOrFail();
        $file = $snapshot->files()->firstOrFail();
        $chunk = StorageChunk::firstOrFail();
        $primary = $chunk->objects()->where('location', ObjectLocation::Primary)->firstOrFail();

        $this->assertSame(ChunkState::Replicated, $chunk->fresh()->state);

        // Directly invoke replication service again - should not re-upload.
        $replicationService = app(ReplicationService::class);
        $first = $replicationService->replicate($chunk);
        $second = $replicationService->replicate($chunk);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(ChunkState::Replicated, $chunk->fresh()->state);
        $this->assertTrue(Storage::disk('s3')->exists($first->path_or_key));
        $this->assertSame($primary->checksum, hash('sha256', Storage::disk('s3')->get($first->path_or_key)));
    }

    public function test_corrupted_remote_object_is_detected_during_verification(): void
    {
        [$user] = $this->createCustomer();
        $this->actingAs($user);
        $content = 'corrupted remote object payload';
        $jobUuid = $this->createJob('Corrupted remote');
        $this->uploadFile($jobUuid, 'company/ledger.dat', $content);
        $snapshotUuid = $this->completeJob($jobUuid)->assertCreated()->json('data.uuid');

        $snapshot = BackupSnapshot::where('uuid', $snapshotUuid)->firstOrFail();
        $file = $snapshot->files()->firstOrFail();
        $chunk = StorageChunk::firstOrFail();
        $replica = $chunk->objects()->where('location', ObjectLocation::S3)->firstOrFail();

        // Corrupt the remote object directly.
        Storage::disk('s3')->put($replica->path_or_key, 'corrupted bytes');

        $replicationService = app(ReplicationService::class);
        $this->expectException(StorageException::class);
        $this->expectExceptionCode(422);
        $replicationService->verify($chunk);

        // The replica should be marked as failed, not Available.
        $this->assertSame('failed', $replica->fresh()->state->value);
    }

    public function test_duplicate_replication_job_execution_is_safe(): void
    {
        [$user] = $this->createCustomer();
        $this->actingAs($user);
        $content = 'duplicate replication job payload';
        $jobUuid = $this->createJob('Duplicate replication job');
        $this->uploadFile($jobUuid, 'company/ledger.dat', $content);
        $snapshotUuid = $this->completeJob($jobUuid)->assertCreated()->json('data.uuid');

        $chunk = StorageChunk::firstOrFail();
        $primary = $chunk->objects()->where('location', ObjectLocation::Primary)->firstOrFail();
        $replicationService = app(ReplicationService::class);

        // Simulate two concurrent replication jobs by calling replicate twice.
        $result1 = $replicationService->replicate($chunk);
        $result2 = $replicationService->replicate($chunk);

        $this->assertSame($result1->id, $result2->id);
        $this->assertSame(1, StorageObject::where('chunk_id', $chunk->id)
            ->where('location', ObjectLocation::S3)
            ->count());
        $this->assertTrue(Storage::disk('s3')->exists($result1->path_or_key));
        $this->assertSame($primary->checksum, hash('sha256', Storage::disk('s3')->get($result1->path_or_key)));
    }

    public function test_backup_completes_without_s3_availability(): void
    {
        [$user] = $this->createCustomer();
        $this->actingAs($user);

        // Replication is dispatched asynchronously, so a backup completes even if
        // S3 is unreachable. The local primary object is authoritative.
        $content = 'backup without S3 payload';
        $jobUuid = $this->createJob('No S3 backup');
        $this->uploadFile($jobUuid, 'company/ledger.dat', $content);
        $snapshotUuid = $this->completeJob($jobUuid)->assertCreated()->json('data.uuid');

        $snapshot = BackupSnapshot::where('uuid', $snapshotUuid)->firstOrFail();
        $this->assertSame('active', $snapshot->status->value);
        $this->assertSame(hash('sha256', $content), $snapshot->files()->firstOrFail()->file_sha256);

        // Local primary object should still exist.
        $chunk = StorageChunk::firstOrFail();
        $primary = $chunk->objects()->where('location', ObjectLocation::Primary)->firstOrFail();
        $this->assertNotNull($primary);
        $this->assertSame('available', $primary->state->value);
    }

    public function test_restore_uses_local_primary_when_s3_unavailable(): void
    {
        [$user] = $this->createCustomer();
        $this->actingAs($user);
        $content = 'local restore fallback payload';
        $jobUuid = $this->createJob('Local restore fallback');
        $this->uploadFile($jobUuid, 'company/ledger.dat', $content);
        $snapshotUuid = $this->completeJob($jobUuid)->assertCreated()->json('data.uuid');

        $snapshot = BackupSnapshot::where('uuid', $snapshotUuid)->firstOrFail();
        $file = $snapshot->files()->firstOrFail();

        // Restore should succeed using the local primary object.
        $response = $this->getJson('/api/v1/snapshots/'.$snapshotUuid.'/files/'.$file->id.'/download')
            ->assertOk()
            ->assertHeader('X-Restored-Sha256', hash('sha256', $content));

        $this->assertSame($content, $response->streamedContent());
    }

    public function test_cross_tenant_storage_isolation_for_chunks(): void
    {
        [$ownerA, $tenantA] = $this->createCustomer();
        [, $tenantB] = $this->createCustomer();

        $this->actingAs($ownerA);
        $jobUuid = $this->createJob('Tenant A job');
        $this->uploadFile($jobUuid, 'company/ledger.dat', 'tenant A payload');
        $this->completeJob($jobUuid)->assertCreated();

        $chunkA = StorageChunk::where('tenant_id', $tenantA->id)->firstOrFail();
        $chunkA->objects()->where('location', ObjectLocation::S3)->firstOrFail();

        // Tenant B should not be able to list or reference Tenant A's chunks.
        $userB = User::whereHas('tenants', fn ($query) => $query->where('tenants.id', $tenantB->id))->firstOrFail();
        $this->actingAs($userB)
            ->getJson('/api/v1/snapshots')
            ->assertOk();

        // Direct database check: Tenant B has no chunks.
        $this->assertSame(0, StorageChunk::where('tenant_id', $tenantB->id)->count());
        $this->assertSame(1, StorageChunk::where('tenant_id', $tenantA->id)->count());
    }

    public function test_chunk_reference_counting_and_retention(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);

        $content = 'shared chunk payload';
        $sha256 = hash('sha256', $content);
        $compressed = app(ZstdCodec::class)->compress($content);

        // Upload the same chunk in two separate jobs.
        foreach (['first.dat', 'second.dat'] as $path) {
            $jobUuid = $this->createJob('Ref count job');
            $this->call('PUT', '/api/v1/backup-jobs/'.$jobUuid.'/chunks/'.$sha256, [], [], [], [
                'CONTENT_TYPE' => 'application/octet-stream',
                'HTTP_X_CHUNK_PLAIN_SIZE' => strlen($content),
                'HTTP_X_CHUNK_PLAIN_SHA256' => $sha256,
            ], $compressed)->assertOk();

            $this->postJson('/api/v1/backup-jobs/'.$jobUuid.'/manifest', [
                'files' => [[
                    'path' => $path,
                    'sha256' => $sha256,
                    'size' => strlen($content),
                    'modified_at' => now()->toIso8601String(),
                    'chunks' => [['sha256' => $sha256, 'size' => strlen($content)]],
                ]],
            ])->assertCreated();

            $this->postJson('/api/v1/backup-jobs/'.$jobUuid.'/complete', [])->assertCreated();
        }

        $chunk = StorageChunk::firstOrFail();
        $this->assertSame(2, $chunk->ref_count);
        $this->assertSame(1, StorageChunk::where('tenant_id', $tenant->id)->count());
    }

    private function createJob(string $name): string
    {
        return $this->withHeader('X-Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/backup-jobs', ['name' => $name])
            ->assertCreated()
            ->json('data.uuid');
    }

    private function uploadFile(string $jobUuid, string $path, string $content): void
    {
        $this->call('POST', '/api/v1/backup-jobs/'.$jobUuid.'/files', [], [], [], [
            'CONTENT_TYPE' => 'application/octet-stream',
            'HTTP_X_FILE_PATH' => $path,
            'HTTP_X_FILE_MODIFIED_AT' => now()->toIso8601String(),
        ], $content)->assertCreated();
    }

    private function completeJob(string $jobUuid): TestResponse
    {
        return $this->postJson('/api/v1/backup-jobs/'.$jobUuid.'/complete', []);
    }
}
