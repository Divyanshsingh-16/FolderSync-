<?php

namespace Tests\Feature\Storage;

use App\Models\User;
use App\Modules\Storage\Models\BackupFile;
use App\Modules\Storage\Models\BackupSnapshot;
use App\Modules\Tenancy\Enums\TenantRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ApiTestHelpers;
use Tests\TestCase;

class SnapshotTenantAuthorizationTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatefulApi();
        $this->clearTestStorage();
    }

    public function test_viewer_can_read_snapshot_metadata_but_not_contents(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $snapshot = BackupSnapshot::factory()->create(['tenant_id' => $tenant->id]);
        $user->membershipFor($tenant)->forceFill(['role' => TenantRole::Viewer])->save();

        $this->actingAs($user)->getJson('/api/v1/snapshots')->assertOk();
        $this->actingAs($user)->getJson('/api/v1/snapshots/'.$snapshot->uuid)->assertOk();
        $this->actingAs($user)->getJson('/api/v1/snapshots/'.$snapshot->uuid.'/files')->assertForbidden();
    }

    public function test_another_tenant_cannot_read_files_chunks_or_downloads(): void
    {
        [$owner, $tenantA] = $this->createCustomer();
        $snapshot = BackupSnapshot::factory()->create(['tenant_id' => $tenantA->id]);
        $file = $this->fileFor($tenantA->id, $snapshot->id);
        [, $tenantB] = $this->createCustomer();
        $outsider = User::whereHas('tenants', fn ($query) => $query->where('tenants.id', $tenantB->id))->firstOrFail();

        $this->actingAs($outsider)->getJson('/api/v1/snapshots/'.$snapshot->uuid.'/files')->assertNotFound();
        $this->actingAs($outsider)->getJson('/api/v1/snapshots/'.$snapshot->uuid.'/chunks/'.str_repeat('a', 64))->assertNotFound();
        $this->actingAs($outsider)->getJson('/api/v1/snapshots/'.$snapshot->uuid.'/files/'.$file->id.'/download')->assertNotFound();
    }

    public function test_download_rejects_a_file_id_from_another_snapshot_or_tenant(): void
    {
        [$owner, $tenantA] = $this->createCustomer();
        $this->actingAs($owner);
        $snapshotA = BackupSnapshot::factory()->create(['tenant_id' => $tenantA->id]);
        $fileA = $this->fileFor($tenantA->id, $snapshotA->id);

        [$outsider, $tenantB] = $this->createCustomer();
        $this->actingAs($outsider);
        $snapshotB = BackupSnapshot::factory()->create(['tenant_id' => $tenantB->id]);
        $fileB = $this->fileFor($tenantB->id, $snapshotB->id);

        $this->getJson('/api/v1/snapshots/'.$snapshotA->uuid.'/files/'.$fileB->id.'/download')->assertNotFound();
        $this->getJson('/api/v1/snapshots/'.$snapshotB->uuid.'/files/'.$fileA->id.'/download')->assertNotFound();
    }

    public function test_device_token_without_restore_read_cannot_access_snapshot_data(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $snapshot = BackupSnapshot::factory()->create(['tenant_id' => $tenant->id]);
        $file = $this->fileFor($tenant->id, $snapshot->id);
        $token = $user->createToken('write-only', ['backup:write'])->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/snapshots/'.$snapshot->uuid.'/files')->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/snapshots/'.$snapshot->uuid.'/chunks/'.str_repeat('a', 64))->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/snapshots/'.$snapshot->uuid.'/files/'.$file->id.'/download')->assertForbidden();
    }

    private function fileFor(int $tenantId, int $snapshotId): BackupFile
    {
        return BackupFile::factory()->create([
            'tenant_id' => $tenantId,
            'snapshot_id' => $snapshotId,
            'path' => 'ledger.dat',
            'size_bytes' => 0,
            'file_sha256' => hash('sha256', ''),
            'chunks_json' => [],
        ]);
    }
}
