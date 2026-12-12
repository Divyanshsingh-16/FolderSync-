<?php

namespace Tests\Feature\Storage;

use App\Modules\Storage\Enums\BackupJobStatus;
use App\Modules\Storage\Models\BackupJob;
use App\Modules\Storage\Models\StorageChunk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApiTestHelpers;
use Tests\TestCase;

class WholeFileUploadLimitTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatefulApi();
        $this->clearTestStorage();
        Storage::fake('s3');
    }

    public function test_upload_within_configured_limit_is_committed_to_manifest_and_chunks(): void
    {
        config()->set('foldersync.storage.max_file_bytes', 1024);
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);

        $jobUuid = $this->createJob();
        $content = str_repeat('ledger row 2026;', 30);
        $before = $this->temporaryUploads();

        $this->upload($jobUuid, $content)
            ->assertCreated()
            ->assertJsonPath('file.path', 'company/ledger.dat')
            ->assertJsonPath('file.size', strlen($content))
            ->assertJsonPath('file.sha256', hash('sha256', $content));

        $job = BackupJob::where('uuid', $jobUuid)->firstOrFail();
        $this->assertSame(BackupJobStatus::Uploading, $job->status);
        $this->assertCount(1, $job->manifest_json['files']);
        $this->assertSame(strlen($content), $job->manifest_json['files'][0]['size']);
        $this->assertDatabaseHas('storage_chunks', [
            'tenant_id' => $tenant->id,
            'sha256' => hash('sha256', $content),
            'plain_size' => strlen($content),
        ]);
        $this->assertDatabaseHas('backup_events', [
            'backup_job_id' => $job->id,
            'event_type' => 'chunk.received',
        ]);
        $this->assertDatabaseHas('backup_events', [
            'backup_job_id' => $job->id,
            'event_type' => 'manifest.updated',
        ]);
        $this->assertSame([], array_values(array_diff($this->temporaryUploads(), $before)));
    }

    public function test_upload_above_configured_limit_returns_413_without_persisting_data(): void
    {
        config()->set('foldersync.storage.max_file_bytes', 32);
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);

        $jobUuid = $this->createJob();
        $before = $this->temporaryUploads();

        $this->upload($jobUuid, str_repeat('x', 64), ['CONTENT_LENGTH' => 10])
            ->assertStatus(413)
            ->assertJsonPath('code', 'file_too_large');

        $job = BackupJob::where('uuid', $jobUuid)->firstOrFail();
        $this->assertNull($job->manifest_json);
        $this->assertSame(BackupJobStatus::Open, $job->status);
        $this->assertSame(0, StorageChunk::where('tenant_id', $tenant->id)->count());
        $this->assertDatabaseMissing('backup_events', [
            'backup_job_id' => $job->id,
            'event_type' => 'chunk.received',
        ]);
        $this->assertDatabaseMissing('backup_events', [
            'backup_job_id' => $job->id,
            'event_type' => 'manifest.updated',
        ]);
        $this->assertSame([], array_values(array_diff($this->temporaryUploads(), $before)));
    }

    public function test_body_at_the_exact_file_limit_is_accepted(): void
    {
        config()->set('foldersync.storage.max_file_bytes', 48);
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);

        $jobUuid = $this->createJob();
        $content = str_repeat('A', 48);

        $this->upload($jobUuid, $content, ['CONTENT_LENGTH' => 48])
            ->assertCreated()
            ->assertJsonPath('file.size', 48);

        $this->assertSame(1, StorageChunk::where('tenant_id', $tenant->id)->count());
    }

    public function test_one_byte_over_the_file_limit_is_rejected_without_partial_state(): void
    {
        config()->set('foldersync.storage.max_file_bytes', 48);
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);

        $jobUuid = $this->createJob();
        $before = $this->temporaryUploads();

        $this->upload($jobUuid, str_repeat('A', 49), ['CONTENT_LENGTH' => 48])
            ->assertStatus(413)
            ->assertJsonPath('code', 'file_too_large');

        $job = BackupJob::where('uuid', $jobUuid)->firstOrFail();
        $this->assertNull($job->manifest_json);
        $this->assertSame(BackupJobStatus::Open, $job->status);
        $this->assertSame(0, StorageChunk::where('tenant_id', $tenant->id)->count());
        $this->assertSame([], array_values(array_diff($this->temporaryUploads(), $before)));
    }

    #[DataProvider('invalidPaths')]
    public function test_rejects_an_unsafe_x_file_path(string $path): void
    {
        config()->set('foldersync.storage.max_file_bytes', 1024);
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);

        $jobUuid = $this->createJob();

        $this->upload($jobUuid, 'payload', ['HTTP_X_FILE_PATH' => $path])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed');

        $this->assertSame(0, StorageChunk::where('tenant_id', $tenant->id)->count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidPaths(): array
    {
        return [
            'parent traversal' => ['../escape.dat'],
            'embedded traversal' => ['company/../escape.dat'],
            'empty segment' => ['company//escape.dat'],
            'backslash' => ['C:\\Data\\escape.dat'],
            'absolute' => ['/escape.dat'],
        ];
    }

    public function test_oversized_content_length_returns_413_before_creating_a_temp_file(): void
    {
        config()->set('foldersync.storage.max_file_bytes', 32);
        [$user] = $this->createCustomer();
        $this->actingAs($user);

        $jobUuid = $this->createJob();
        $before = $this->temporaryUploads();

        $this->upload($jobUuid, 'tiny body', ['CONTENT_LENGTH' => 33])
            ->assertStatus(413)
            ->assertJsonPath('code', 'file_too_large');

        $this->assertSame([], array_values(array_diff($this->temporaryUploads(), $before)));
        $this->assertSame(0, StorageChunk::count());
    }

    public function test_temporary_file_is_removed_when_chunking_fails(): void
    {
        [$user] = $this->createCustomer();
        $this->actingAs($user);

        config()->set('foldersync.chunking.strategy', 'unsupported');
        $jobUuid = $this->createJob();
        $before = $this->temporaryUploads();

        $this->upload($jobUuid, 'payload that cannot be chunked')->assertStatus(500);

        $this->assertSame([], array_values(array_diff($this->temporaryUploads(), $before)));
        $this->assertSame(0, StorageChunk::count());
    }

    private function createJob(): string
    {
        return $this->withHeader('X-Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/backup-jobs', ['name' => 'Whole file limit'])
            ->assertCreated()
            ->json('data.uuid');
    }

    /**
     * @param  array<string, mixed>  $server
     */
    private function upload(string $jobUuid, string $content, array $server = []): TestResponse
    {
        return $this->call('POST', '/api/v1/backup-jobs/'.$jobUuid.'/files', [], [], [], array_merge([
            'CONTENT_TYPE' => 'application/octet-stream',
            'HTTP_X_FILE_PATH' => 'company/ledger.dat',
            'HTTP_X_FILE_MODIFIED_AT' => now()->toIso8601String(),
        ], $server), $content);
    }

    /**
     * @return array<int, string>
     */
    private function temporaryUploads(): array
    {
        return glob(sys_get_temp_dir().DIRECTORY_SEPARATOR.'upload_*') ?: [];
    }
}
