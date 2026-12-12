<?php

namespace Tests\Feature\Storage;

use App\Modules\Storage\Models\BackupJob;
use App\Modules\Storage\Models\BackupSnapshot;
use App\Modules\Tenancy\Enums\TenantRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ApiTestHelpers;
use Tests\TestCase;

class StorageAuthorizationTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatefulApi();
    }

    public function test_viewer_cannot_read_snapshot_contents_or_job_metadata(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $snapshot = BackupSnapshot::factory()->create(['tenant_id' => $tenant->id]);
        $job = BackupJob::factory()->create(['tenant_id' => $tenant->id]);
        $user->membershipFor($tenant)->forceFill(['role' => TenantRole::Viewer])->save();

        $this->actingAs($user)
            ->getJson('/api/v1/snapshots/'.$snapshot->uuid.'/files')->assertForbidden();

        $this->actingAs($user)
            ->getJson('/api/v1/snapshots/'.$snapshot->uuid.'/files/1/download')->assertForbidden();

        $this->actingAs($user)
            ->getJson('/api/v1/snapshots/'.$snapshot->uuid.'/chunks/'.str_repeat('a', 64))->assertForbidden();

        $this->actingAs($user)
            ->getJson('/api/v1/backup-jobs/'.$job->uuid)->assertForbidden();
    }

    public function test_bootstrap_token_cannot_read_snapshot_contents_or_job_metadata(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $snapshot = BackupSnapshot::factory()->create(['tenant_id' => $tenant->id]);
        $job = BackupJob::factory()->create(['tenant_id' => $tenant->id]);
        $bootstrapToken = $this->bootstrapToken($user->email, 'password');

        $this->withToken($bootstrapToken)
            ->getJson('/api/v1/snapshots/'.$snapshot->uuid.'/files')->assertForbidden();

        $this->withToken($bootstrapToken)
            ->getJson('/api/v1/snapshots/'.$snapshot->uuid.'/files/1/download')->assertForbidden();

        $this->withToken($bootstrapToken)
            ->getJson('/api/v1/backup-jobs/'.$job->uuid)->assertForbidden();
    }

    public function test_registered_device_token_can_read_snapshot_file_listing(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $snapshot = BackupSnapshot::factory()->create(['tenant_id' => $tenant->id]);
        $registered = $this->registerDevice($this->bootstrapToken($user->email, 'password'));

        $this->withToken($registered['token'])
            ->getJson('/api/v1/snapshots/'.$snapshot->uuid.'/files')->assertOk();
    }
}
