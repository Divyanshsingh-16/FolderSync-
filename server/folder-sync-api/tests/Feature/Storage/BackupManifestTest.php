<?php

namespace Tests\Feature\Storage;

use App\Modules\Storage\Models\BackupSnapshot;
use App\Modules\Storage\Models\StorageChunk;
use App\Modules\Storage\Support\ZstdCodec;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\ApiTestHelpers;
use Tests\TestCase;

class BackupManifestTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatefulApi();
        $this->clearTestStorage();
        Storage::fake('s3');
    }

    public function test_chunk_uploaded_from_a_client_manifest_can_be_committed(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $jobUuid = $this->createJob();
        $plain = 'ledger data from the desktop agent';
        $sha256 = hash('sha256', $plain);
        $compressed = app(ZstdCodec::class)->compress($plain);

        $this->call('PUT', '/api/v1/backup-jobs/'.$jobUuid.'/chunks/'.$sha256, [], [], [], [
            'CONTENT_TYPE' => 'application/octet-stream',
            'HTTP_X_CHUNK_PLAIN_SIZE' => strlen($plain),
            'HTTP_X_CHUNK_PLAIN_SHA256' => $sha256,
        ], $compressed)->assertOk()->assertJsonPath('stored', true);

        $this->postJson('/api/v1/backup-jobs/'.$jobUuid.'/manifest', [
            'files' => [[
                'path' => 'company/ledger.dat',
                'sha256' => $sha256,
                'size' => strlen($plain),
                'modified_at' => now()->toIso8601String(),
                'chunks' => [['sha256' => $sha256, 'size' => strlen($plain)]],
            ]],
        ])->assertCreated()->assertJsonPath('files.0.path', 'company/ledger.dat');

        $snapshotUuid = $this->postJson('/api/v1/backup-jobs/'.$jobUuid.'/complete', [])
            ->assertCreated()->json('data.uuid');

        $snapshot = BackupSnapshot::where('uuid', $snapshotUuid)->firstOrFail();
        $this->assertSame($sha256, $snapshot->files()->firstOrFail()->file_sha256);
        $this->assertSame(1, StorageChunk::where('tenant_id', $tenant->id)->count());
    }

    public function test_manifest_rejects_a_path_outside_the_workspace(): void
    {
        [$user] = $this->createCustomer();
        $this->actingAs($user);
        $jobUuid = $this->createJob();
        $plain = 'ledger data';
        $sha256 = hash('sha256', $plain);

        $this->postJson('/api/v1/backup-jobs/'.$jobUuid.'/manifest', [
            'files' => [[
                'path' => '../escape.dat',
                'sha256' => $sha256,
                'size' => strlen($plain),
                'chunks' => [['sha256' => $sha256, 'size' => strlen($plain)]],
            ]],
        ])->assertUnprocessable()->assertJsonPath('code', 'validation_failed');
    }

    private function createJob(): string
    {
        return $this->withHeader('X-Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/backup-jobs', ['name' => 'Client manifest'])
            ->assertCreated()
            ->json('data.uuid');
    }
}
