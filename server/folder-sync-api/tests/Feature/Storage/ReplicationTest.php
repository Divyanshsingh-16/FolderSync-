<?php

namespace Tests\Feature\Storage;

use App\Modules\Storage\Enums\ChunkState;
use App\Modules\Storage\Enums\ObjectLocation;
use App\Modules\Storage\Models\BackupSnapshot;
use App\Modules\Storage\Models\StorageChunk;
use App\Modules\Storage\Services\PrimaryObjectStore;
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
