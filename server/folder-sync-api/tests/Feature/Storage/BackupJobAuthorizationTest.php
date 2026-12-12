<?php

namespace Tests\Feature\Storage;

use App\Modules\Storage\Support\ZstdCodec;
use App\Modules\Tenancy\Enums\TenantRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\ApiTestHelpers;
use Tests\TestCase;

class BackupJobAuthorizationTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatefulApi();
        $this->clearTestStorage();
        Storage::fake('s3');
    }

    public function test_viewer_cannot_create_a_backup_job(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $user->membershipFor($tenant)->forceFill(['role' => TenantRole::Viewer])->save();

        $this->actingAs($user)
            ->withHeader('X-Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/backup-jobs', ['name' => 'Viewer job'])
            ->assertForbidden();
    }

    public function test_viewer_cannot_use_existing_backup_job_operations(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $jobUuid = $this->createJob();
        $user->membershipFor($tenant)->forceFill(['role' => TenantRole::Viewer])->save();
        $plain = 'viewer must not upload';
        $hash = hash('sha256', $plain);

        $this->actingAs($user)->getJson('/api/v1/backup-jobs/'.$jobUuid)->assertForbidden();
        $this->actingAs($user)->postJson('/api/v1/backup-jobs/'.$jobUuid.'/chunks/check', [
            'sha256' => [$hash],
        ])->assertForbidden();
        $this->actingAs($user)->call('PUT', '/api/v1/backup-jobs/'.$jobUuid.'/chunks/'.$hash, [], [], [], [
            'CONTENT_TYPE' => 'application/octet-stream',
            'HTTP_X_CHUNK_PLAIN_SIZE' => strlen($plain),
        ], app(ZstdCodec::class)->compress($plain))->assertForbidden();
        $this->actingAs($user)->call('POST', '/api/v1/backup-jobs/'.$jobUuid.'/files', [], [], [], [
            'CONTENT_TYPE' => 'application/octet-stream',
            'HTTP_X_FILE_PATH' => 'viewer.dat',
        ], $plain)->assertForbidden();
        $this->actingAs($user)->postJson('/api/v1/backup-jobs/'.$jobUuid.'/complete', [])->assertForbidden();
    }

    public function test_owner_can_complete_a_backup_workflow(): void
    {
        [$user] = $this->createCustomer();
        $this->actingAs($user);

        $jobUuid = $this->createJob();
        $this->call('POST', '/api/v1/backup-jobs/'.$jobUuid.'/files', [], [], [], [
            'CONTENT_TYPE' => 'application/octet-stream',
            'HTTP_X_FILE_PATH' => 'company/ledger.dat',
        ], 'owner payload')->assertCreated();

        $this->postJson('/api/v1/backup-jobs/'.$jobUuid.'/complete', [])->assertCreated();
    }

    public function test_device_token_with_backup_write_can_create_and_upload_a_chunk(): void
    {
        [$user] = $this->createCustomer();
        $registered = $this->registerDevice($this->bootstrapToken($user->email, 'password'));
        $plain = 'device token payload';
        $hash = hash('sha256', $plain);

        $response = $this->withToken($registered['token'])
            ->withHeader('X-Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/backup-jobs', ['name' => 'Device job'])
            ->assertCreated();
        $jobUuid = $response->json('data.uuid');

        $this->withToken($registered['token'])
            ->call('PUT', '/api/v1/backup-jobs/'.$jobUuid.'/chunks/'.$hash, [], [], [], [
                'CONTENT_TYPE' => 'application/octet-stream',
                'HTTP_X_CHUNK_PLAIN_SIZE' => strlen($plain),
            ], app(ZstdCodec::class)->compress($plain))
            ->assertOk();
    }

    public function test_bootstrap_token_cannot_perform_backup_writes(): void
    {
        [$user] = $this->createCustomer();
        $bootstrapToken = $this->bootstrapToken($user->email, 'password');

        $this->withToken($bootstrapToken)
            ->withHeader('X-Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/backup-jobs', ['name' => 'Bootstrap job'])
            ->assertForbidden();
    }

    public function test_another_tenant_cannot_access_a_backup_job(): void
    {
        [$owner] = $this->createCustomer();
        $this->actingAs($owner);
        $jobUuid = $this->createJob();

        [$outsider] = $this->createCustomer();
        $this->actingAs($outsider)
            ->getJson('/api/v1/backup-jobs/'.$jobUuid)->assertNotFound();

        $this->actingAs($outsider)
            ->postJson('/api/v1/backup-jobs/'.$jobUuid.'/complete', [])->assertNotFound();

        $this->actingAs($outsider)
            ->postJson('/api/v1/backup-jobs/'.$jobUuid.'/chunks/check', ['sha256' => [hash('sha256', 'x')]])
            ->assertNotFound();
    }

    private function createJob(): string
    {
        return $this->withHeader('X-Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/backup-jobs', ['name' => 'Authorization job'])
            ->assertCreated()
            ->json('data.uuid');
    }
}
