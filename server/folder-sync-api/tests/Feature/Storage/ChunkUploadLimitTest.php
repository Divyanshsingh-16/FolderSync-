<?php

namespace Tests\Feature\Storage;

use App\Modules\Storage\Models\BackupJob;
use App\Modules\Storage\Models\StorageChunk;
use App\Modules\Storage\Support\ZstdCodec;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\ApiTestHelpers;
use Tests\TestCase;

class ChunkUploadLimitTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatefulApi();
        $this->clearTestStorage();
    }

    public function test_valid_chunk_upload_succeeds_and_stores_the_chunk(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);

        $jobUuid = $this->createJob();
        $plain = str_repeat('ledger row ', 8);
        $hash = hash('sha256', $plain);

        $this->uploadChunk($jobUuid, $hash, $plain)
            ->assertOk()
            ->assertJsonPath('stored', true)
            ->assertJsonPath('sha256', $hash);

        $this->assertSame(1, StorageChunk::where('tenant_id', $tenant->id)->count());
    }

    public function test_chunk_at_the_exact_maximum_size_succeeds(): void
    {
        config()->set('foldersync.storage.max_chunk_bytes', 64);
        [$user] = $this->createCustomer();
        $this->actingAs($user);

        $jobUuid = $this->createJob();
        $plain = str_repeat('A', 64);
        $hash = hash('sha256', $plain);

        $this->uploadChunk($jobUuid, $hash, $plain)->assertOk()->assertJsonPath('stored', true);

        $this->assertSame(1, StorageChunk::count());
    }

    public function test_oversized_chunk_returns_413_without_persisting_data(): void
    {
        config()->set('foldersync.storage.max_chunk_bytes', 16);
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);

        $jobUuid = $this->createJob();
        $plain = random_bytes(32);
        $hash = hash('sha256', $plain);

        $this->uploadChunk($jobUuid, $hash, $plain)
            ->assertStatus(413)
            ->assertJsonPath('code', 'file_too_large');

        $this->assertSame(0, StorageChunk::where('tenant_id', $tenant->id)->count());
        $this->assertDatabaseHas('backup_events', [
            'backup_job_id' => $this->jobId($jobUuid),
            'event_type' => 'chunk.rejected',
        ]);
    }

    public function test_misleading_content_length_cannot_bypass_the_chunk_limit(): void
    {
        config()->set('foldersync.storage.max_chunk_bytes', 16);
        [$user] = $this->createCustomer();
        $this->actingAs($user);

        $jobUuid = $this->createJob();
        $plain = random_bytes(32);
        $compressed = app(ZstdCodec::class)->compress($plain);
        $hash = hash('sha256', $plain);

        $this->call('PUT', '/api/v1/backup-jobs/'.$jobUuid.'/chunks/'.$hash, [], [], [], [
            'CONTENT_TYPE' => 'application/octet-stream',
            'CONTENT_LENGTH' => 1,
            'HTTP_X_CHUNK_PLAIN_SIZE' => strlen($plain),
            'HTTP_X_CHUNK_PLAIN_SHA256' => $hash,
        ], $compressed)->assertStatus(413)->assertJsonPath('code', 'file_too_large');

        $this->assertSame(0, StorageChunk::count());
    }

    public function test_empty_and_invalid_bodies_are_rejected_without_persisting_data(): void
    {
        [$user] = $this->createCustomer();
        $this->actingAs($user);

        $jobUuid = $this->createJob();
        $hash = hash('sha256', 'ledger data');

        $this->call('PUT', '/api/v1/backup-jobs/'.$jobUuid.'/chunks/'.$hash, [], [], [], [
            'CONTENT_TYPE' => 'application/octet-stream',
            'HTTP_X_CHUNK_PLAIN_SIZE' => 11,
        ], '')->assertUnprocessable()->assertJsonPath('code', 'chunk_size_mismatch');

        $this->call('PUT', '/api/v1/backup-jobs/'.$jobUuid.'/chunks/'.$hash, [], [], [], [
            'CONTENT_TYPE' => 'application/octet-stream',
            'HTTP_X_CHUNK_PLAIN_SIZE' => 11,
        ], 'not a zstd frame')->assertUnprocessable()->assertJsonPath('code', 'decompression_failed');

        $this->assertSame(0, StorageChunk::count());
    }

    public function test_temporary_file_is_removed_after_an_oversized_chunk(): void
    {
        config()->set('foldersync.storage.max_chunk_bytes', 16);
        [$user] = $this->createCustomer();
        $this->actingAs($user);

        $jobUuid = $this->createJob();
        $plain = random_bytes(32);
        $before = $this->temporaryChunks();

        $this->uploadChunk($jobUuid, hash('sha256', $plain), $plain)->assertStatus(413);

        $this->assertSame([], array_values(array_diff($this->temporaryChunks(), $before)));
    }

    private function createJob(): string
    {
        return $this->withHeader('X-Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/backup-jobs', ['name' => 'Chunk limit'])
            ->assertCreated()
            ->json('data.uuid');
    }

    private function jobId(string $uuid): int
    {
        return (int) BackupJob::where('uuid', $uuid)->value('id');
    }

    private function uploadChunk(string $jobUuid, string $hash, string $plain): TestResponse
    {
        return $this->call('PUT', '/api/v1/backup-jobs/'.$jobUuid.'/chunks/'.$hash, [], [], [], [
            'CONTENT_TYPE' => 'application/octet-stream',
            'HTTP_X_CHUNK_PLAIN_SIZE' => strlen($plain),
            'HTTP_X_CHUNK_PLAIN_SHA256' => $hash,
        ], app(ZstdCodec::class)->compress($plain));
    }

    /**
     * @return array<int, string>
     */
    private function temporaryChunks(): array
    {
        return glob(sys_get_temp_dir().DIRECTORY_SEPARATOR.'chunk_*') ?: [];
    }
}
