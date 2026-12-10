<?php

namespace Tests\Feature\Storage;

use App\Models\User;
use App\Modules\Billing\Models\StorageUsage;
use App\Modules\Storage\Enums\ChunkState;
use App\Modules\Storage\Enums\ObjectLocation;
use App\Modules\Storage\Models\BackupSnapshot;
use App\Modules\Storage\Models\StorageChunk;
use App\Modules\Storage\Models\StorageObject;
use App\Modules\Storage\Services\GarbageCollector;
use App\Modules\Storage\Services\PrimaryObjectStore;
use App\Modules\Storage\Support\ZstdCodec;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\ApiTestHelpers;
use Tests\TestCase;

class StorageEngineTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatefulApi();
        $this->clearTestStorage();
        Storage::fake('s3');
    }

    public function test_a_file_can_be_uploaded_committed_replicated_and_restored_byte_for_byte(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);

        $jobUuid = $this->createJob('Tally ledger export');
        $content = str_repeat('Tally ledger row 2026-12-13 with content defined boundaries. ', 400);
        $original = tempnam(sys_get_temp_dir(), 'original_');
        file_put_contents($original, $content);

        $this->uploadFile($jobUuid, 'company/ledger.dat', $content);
        $snapshotUuid = $this->completeJob($jobUuid)->json('data.uuid');

        $snapshot = BackupSnapshot::where('uuid', $snapshotUuid)->firstOrFail();
        $file = $snapshot->files()->firstOrFail();
        $chunk = StorageChunk::where('tenant_id', $tenant->id)->firstOrFail();
        $primary = $chunk->objects()->where('location', ObjectLocation::Primary)->firstOrFail();
        $replica = $chunk->objects()->where('location', 's3')->firstOrFail();

        $this->assertSame(hash('sha256', $content), $file->file_sha256);
        $this->assertSame(1, $snapshot->chunk_count);
        $this->assertSame(ChunkState::Replicated, $chunk->fresh()->state);
        $this->assertTrue(Storage::disk('s3')->exists($replica->path_or_key));
        $storedBytes = app(PrimaryObjectStore::class)->read($primary->path_or_key, $primary->checksum);
        $this->assertSame($primary->checksum, hash('sha256', $storedBytes));

        $response = $this->getJson('/api/v1/snapshots/'.$snapshotUuid.'/files/'.$file->id.'/download')
            ->assertOk()
            ->assertHeader('X-Restored-Sha256', hash('sha256', $content));

        $this->assertSame($content, $response->streamedContent());
        $this->assertSame(hash_file('sha256', $original), hash('sha256', $response->streamedContent()));

        unlink($original);
    }

    public function test_duplicate_content_is_stored_once_and_referenced_twice(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);

        $content = str_repeat('duplicate payload ', 500);

        foreach (['first.dat', 'second.dat'] as $path) {
            $jobUuid = $this->createJob('Snapshot '.$path);
            $this->uploadFile($jobUuid, $path, $content);
            $this->completeJob($jobUuid)->assertCreated();
        }

        $this->assertSame(1, StorageChunk::where('tenant_id', $tenant->id)->count());
        $this->assertSame(2, StorageChunk::firstOrFail()->ref_count);
        $this->assertSame(2, BackupSnapshot::count());
        $this->assertSame(2, StorageUsage::firstOrFail()->snapshot_count);
    }

    public function test_an_interrupted_upload_can_be_resumed_from_job_status(): void
    {
        [$user] = $this->createCustomer();
        $this->actingAs($user);

        $jobUuid = $this->createJob('Resumable job');
        $this->uploadFile($jobUuid, 'part-one.dat', 'first payload');

        $status = $this->getJson('/api/v1/backup-jobs/'.$jobUuid)->assertOk();
        $this->assertCount(1, $status->json('data.received_chunks'));

        $this->uploadFile($jobUuid, 'part-two.dat', 'second payload');
        $this->completeJob($jobUuid)->assertCreated();

        $this->assertSame(2, BackupSnapshot::firstOrFail()->file_count);
    }

    public function test_a_corrupted_chunk_checksum_is_rejected_without_storage(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);

        $jobUuid = $this->createJob('Checksum test');
        $plain = 'important tally data';
        $compressed = app(ZstdCodec::class)->compress($plain);
        $wrongHash = hash('sha256', 'different data');

        $this->call('PUT', '/api/v1/backup-jobs/'.$jobUuid.'/chunks/'.$wrongHash, [], [], [], [
            'CONTENT_TYPE' => 'application/octet-stream',
            'HTTP_X_CHUNK_PLAIN_SIZE' => strlen($plain),
        ], $compressed)
            ->assertUnprocessable()
            ->assertJsonPath('code', 'chunk_hash_mismatch');

        $this->assertDatabaseCount('storage_chunks', 0);
        $this->assertDatabaseHas('backup_events', ['event_type' => 'chunk.rejected']);
    }

    public function test_another_tenant_cannot_read_a_job_or_snapshot(): void
    {
        [$userA] = $this->createCustomer();
        [, $tenantB] = $this->createCustomer();

        $this->actingAs($userA);
        $jobUuid = $this->createJob('Private job');
        $this->uploadFile($jobUuid, 'private.dat', 'private payload');
        $snapshotUuid = $this->completeJob($jobUuid)->json('data.uuid');

        $userB = User::whereHas('tenants', fn ($query) => $query->where('tenants.id', $tenantB->id))->firstOrFail();
        $this->actingAs($userB)
            ->getJson('/api/v1/backup-jobs/'.$jobUuid)
            ->assertNotFound();
        $this->getJson('/api/v1/snapshots/'.$snapshotUuid)
            ->assertNotFound();
    }

    public function test_garbage_collection_never_collects_a_referenced_chunk(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);

        $jobUuid = $this->createJob('GC safety');
        $this->uploadFile($jobUuid, 'retained.dat', 'retained payload');
        $this->completeJob($jobUuid)->assertCreated();

        $referenced = StorageChunk::firstOrFail();

        $orphan = StorageChunk::create([
            'tenant_id' => $tenant->id,
            'sha256' => hash('sha256', 'orphan'),
            'plain_size' => 5,
            'stored_size' => 5,
            'compression' => 'zstd',
            'state' => ChunkState::Unreferenced,
            'ref_count' => 0,
        ]);
        $orphan->forceFill(['updated_at' => now()->subDays(30)])->saveQuietly();

        StorageObject::create([
            'tenant_id' => $tenant->id,
            'chunk_id' => $orphan->id,
            'location' => ObjectLocation::Primary,
            'path_or_key' => 'blobs/orphan.zst',
            'state' => 'available',
            'size_bytes' => 5,
            'checksum' => hash('sha256', 'orphan'),
        ]);

        $collector = app(GarbageCollector::class);
        $dryRun = $collector->collect(true);
        $this->assertContains($orphan->id, array_column($dryRun, 'chunk_id'));
        $this->assertNotContains($referenced->id, array_column($dryRun, 'chunk_id'));

        $collected = $collector->collect(false);
        $this->assertSame([$orphan->id], array_column($collected, 'chunk_id'));
        $this->assertSame(ChunkState::Replicated, $referenced->fresh()->state);
        $this->assertSame(ChunkState::Deleted, $orphan->fresh()->state);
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
