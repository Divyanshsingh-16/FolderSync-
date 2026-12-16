<?php

namespace Tests\Feature\Tally;

use App\Models\User;
use App\Modules\Storage\Enums\BackupEventType;
use App\Modules\Storage\Models\BackupEvent;
use App\Modules\Storage\Models\BackupJob;
use App\Modules\Storage\Models\BackupSnapshot;
use App\Modules\Tally\Models\TallyCompany;
use App\Modules\Tally\Models\TallyRestore;
use App\Modules\Tenancy\Enums\TenantRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\ApiTestHelpers;
use Tests\TestCase;

class RestoreWorkflowTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatefulApi();
        $this->clearTestStorage();
        Storage::fake('s3');
    }

    public function test_snapshot_files_include_chunk_references_for_reassembly(): void
    {
        [$user] = $this->createCustomer();
        $this->actingAs($user);
        $snapshotUuid = $this->createSnapshotWithFile('company/ledger.dat', 'ledger payload');

        $response = $this->getJson('/api/v1/snapshots/'.$snapshotUuid.'/files')->assertOk();

        $response->assertJsonPath('data.0.path', 'company/ledger.dat');
        $this->assertNotEmpty($response->json('data.0.chunks'));
        $this->assertSame(hash('sha256', 'ledger payload'), $response->json('data.0.file_sha256'));
    }

    public function test_restore_can_select_individual_files(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $snapshotUuid = $this->createSnapshotWithFile('company/ledger.dat', 'ledger payload');
        $snapshot = BackupSnapshot::where('uuid', $snapshotUuid)->firstOrFail();
        $fileId = $snapshot->files()->firstOrFail()->id;

        $this->postJson('/api/v1/tally/restores', [
            'snapshot_uuid' => $snapshotUuid,
            'mode' => 'alternate',
            'target_path' => 'C:\\Restore\\ledger',
            'file_ids' => [$fileId],
            'tally_closed_attested' => false,
            'warn_acknowledged' => true,
        ])->assertCreated()->assertJsonPath('data.file_ids.0', $fileId);

        $this->assertSame([$fileId], TallyRestore::where('tenant_id', $tenant->id)->firstOrFail()->file_ids_json);
    }

    public function test_restore_rejects_files_from_another_snapshot(): void
    {
        [$user] = $this->createCustomer();
        $this->actingAs($user);
        $snapshotUuid = $this->createSnapshotWithFile('company/ledger.dat', 'ledger payload');
        $otherUuid = $this->createSnapshotWithFile('company/other.dat', 'other payload');
        $otherFileId = BackupSnapshot::where('uuid', $otherUuid)->firstOrFail()->files()->firstOrFail()->id;

        $this->postJson('/api/v1/tally/restores', [
            'snapshot_uuid' => $snapshotUuid,
            'mode' => 'alternate',
            'target_path' => 'C:\\Restore',
            'file_ids' => [$otherFileId],
            'tally_closed_attested' => false,
            'warn_acknowledged' => true,
        ])->assertUnprocessable()->assertJsonPath('code', 'manifest_invalid');
    }

    public function test_original_restore_derives_the_source_path_from_tally_company(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $company = TallyCompany::factory()->create(['tenant_id' => $tenant->id]);
        $job = BackupJob::factory()->create([
            'tenant_id' => $tenant->id,
            'tally_company_id' => $company->id,
        ]);
        $snapshot = BackupSnapshot::factory()->create([
            'tenant_id' => $tenant->id,
            'backup_job_id' => $job->id,
            'tally_company_id' => $company->id,
        ]);

        $this->postJson('/api/v1/tally/restores', [
            'snapshot_uuid' => $snapshot->uuid,
            'mode' => 'original',
            'tally_closed_attested' => true,
            'warn_acknowledged' => true,
        ])->assertCreated()
            ->assertJsonPath('data.source_path', $company->data_path)
            ->assertJsonPath('data.target_path', $company->data_path);
    }

    public function test_restore_status_tracks_begin_complete_and_failure(): void
    {
        [$user] = $this->createCustomer();
        $this->actingAs($user);
        $restoreUuid = $this->createRestore();

        $this->postJson('/api/v1/tally/restores/'.$restoreUuid.'/begin', [])
            ->assertOk()->assertJsonPath('data.status', 'preparing');

        $this->postJson('/api/v1/tally/restores/'.$restoreUuid.'/complete', [
            'verification_result' => 'passed',
            'restored_files' => 1,
        ])->assertOk()->assertJsonPath('data.status', 'completed');

        $this->postJson('/api/v1/tally/restores/'.$restoreUuid.'/fail', ['error_code' => 'chunk_corrupt'])
            ->assertStatus(409);
    }

    public function test_duplicate_begin_returns_409(): void
    {
        [$user] = $this->createCustomer();
        $this->actingAs($user);
        $restoreUuid = $this->createRestore();

        $this->postJson('/api/v1/tally/restores/'.$restoreUuid.'/begin', [])
            ->assertOk()->assertJsonPath('data.status', 'preparing');
        $this->postJson('/api/v1/tally/restores/'.$restoreUuid.'/begin', [])
            ->assertStatus(409);
    }

    public function test_duplicate_complete_returns_409(): void
    {
        [$user] = $this->createCustomer();
        $this->actingAs($user);
        $restoreUuid = $this->createRestore();

        $this->postJson('/api/v1/tally/restores/'.$restoreUuid.'/complete', [
            'verification_result' => 'passed',
            'restored_files' => 1,
        ])->assertOk()->assertJsonPath('data.status', 'completed');
        $this->postJson('/api/v1/tally/restores/'.$restoreUuid.'/complete', [
            'verification_result' => 'passed',
            'restored_files' => 1,
        ])->assertStatus(409);
    }

    public function test_duplicate_fail_returns_409(): void
    {
        [$user] = $this->createCustomer();
        $this->actingAs($user);
        $restoreUuid = $this->createRestore();

        $this->postJson('/api/v1/tally/restores/'.$restoreUuid.'/fail', ['error_code' => 'chunk_corrupt'])
            ->assertOk()->assertJsonPath('data.status', 'failed');
        $this->postJson('/api/v1/tally/restores/'.$restoreUuid.'/fail', ['error_code' => 'chunk_corrupt'])
            ->assertStatus(409);
    }

    public function test_complete_after_fail_returns_409(): void
    {
        [$user] = $this->createCustomer();
        $this->actingAs($user);
        $restoreUuid = $this->createRestore();

        $this->postJson('/api/v1/tally/restores/'.$restoreUuid.'/fail', ['error_code' => 'chunk_corrupt'])
            ->assertOk()->assertJsonPath('data.status', 'failed');
        $this->postJson('/api/v1/tally/restores/'.$restoreUuid.'/complete', [
            'verification_result' => 'passed',
            'restored_files' => 1,
        ])->assertStatus(409);
    }

    public function test_fail_after_complete_returns_409(): void
    {
        [$user] = $this->createCustomer();
        $this->actingAs($user);
        $restoreUuid = $this->createRestore();

        $this->postJson('/api/v1/tally/restores/'.$restoreUuid.'/complete', [
            'verification_result' => 'passed',
            'restored_files' => 1,
        ])->assertOk()->assertJsonPath('data.status', 'completed');
        $this->postJson('/api/v1/tally/restores/'.$restoreUuid.'/fail', ['error_code' => 'chunk_corrupt'])
            ->assertStatus(409);
    }

    public function test_restored_files_is_persisted_and_returned(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $restoreUuid = $this->createRestore();

        $this->postJson('/api/v1/tally/restores/'.$restoreUuid.'/complete', [
            'verification_result' => 'passed',
            'restored_files' => 3,
        ])->assertOk()->assertJsonPath('data.restored_files', 3);

        $this->assertSame(3, TallyRestore::where('tenant_id', $tenant->id)
            ->where('uuid', $restoreUuid)
            ->value('restored_files'));
    }

    public function test_duplicate_transition_does_not_create_duplicate_events(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $restoreUuid = $this->createRestore();

        $this->postJson('/api/v1/tally/restores/'.$restoreUuid.'/complete', [
            'verification_result' => 'passed',
            'restored_files' => 2,
        ])->assertOk();
        $this->postJson('/api/v1/tally/restores/'.$restoreUuid.'/complete', [
            'verification_result' => 'passed',
            'restored_files' => 2,
        ])->assertStatus(409);

        $restore = TallyRestore::where('uuid', $restoreUuid)->firstOrFail();

        $this->assertSame(1, BackupEvent::where('tenant_id', $tenant->id)
            ->where('backup_snapshot_id', $restore->backup_snapshot_id)
            ->where('event_type', BackupEventType::SnapshotRestore)
            ->count());
    }

    public function test_viewer_cannot_manage_a_restore(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $restoreUuid = $this->createRestore();
        $user->membershipFor($tenant)->forceFill(['role' => TenantRole::Viewer])->save();

        $this->postJson('/api/v1/tally/restores/'.$restoreUuid.'/begin', [])->assertForbidden();
        $this->postJson('/api/v1/tally/restores/'.$restoreUuid.'/complete', ['verification_result' => 'passed'])->assertForbidden();
    }

    public function test_another_tenant_cannot_view_a_restore(): void
    {
        [$user, $tenant] = $this->createCustomer();
        [, $tenantB] = $this->createCustomer();
        $this->actingAs($user);
        $restoreUuid = $this->createRestore();

        $outsider = User::whereHas('tenants', fn ($query) => $query->where('tenants.id', $tenantB->id))->firstOrFail();

        $this->actingAs($outsider)
            ->getJson('/api/v1/tally/restores/'.$restoreUuid)
            ->assertNotFound();
    }

    public function test_another_tenant_cannot_begin_a_restore(): void
    {
        [$user, $tenant] = $this->createCustomer();
        [, $tenantB] = $this->createCustomer();
        $this->actingAs($user);
        $restoreUuid = $this->createRestore();

        $outsider = User::whereHas('tenants', fn ($query) => $query->where('tenants.id', $tenantB->id))->firstOrFail();

        $this->actingAs($outsider)
            ->postJson('/api/v1/tally/restores/'.$restoreUuid.'/begin', [])
            ->assertNotFound();
    }

    public function test_another_tenant_cannot_complete_a_restore(): void
    {
        [$user, $tenant] = $this->createCustomer();
        [, $tenantB] = $this->createCustomer();
        $this->actingAs($user);
        $restoreUuid = $this->createRestore();

        $outsider = User::whereHas('tenants', fn ($query) => $query->where('tenants.id', $tenantB->id))->firstOrFail();

        $this->actingAs($outsider)
            ->postJson('/api/v1/tally/restores/'.$restoreUuid.'/complete', [
                'verification_result' => 'passed',
                'restored_files' => 1,
            ])
            ->assertNotFound();
    }

    public function test_another_tenant_cannot_fail_a_restore(): void
    {
        [$user, $tenant] = $this->createCustomer();
        [, $tenantB] = $this->createCustomer();
        $this->actingAs($user);
        $restoreUuid = $this->createRestore();

        $outsider = User::whereHas('tenants', fn ($query) => $query->where('tenants.id', $tenantB->id))->firstOrFail();

        $this->actingAs($outsider)
            ->postJson('/api/v1/tally/restores/'.$restoreUuid.'/fail', ['error_code' => 'chunk_corrupt'])
            ->assertNotFound();
    }

    public function test_another_tenant_cannot_issue_download_token(): void
    {
        [$user, $tenant] = $this->createCustomer();
        [, $tenantB] = $this->createCustomer();
        $this->actingAs($user);
        $snapshotUuid = $this->createSnapshotWithFile('company/ledger.dat', 'ledger payload');
        $restoreUuid = $this->postJson('/api/v1/tally/restores', [
            'snapshot_uuid' => $snapshotUuid,
            'mode' => 'alternate',
            'target_path' => 'D:\\Restore\\Ledger',
            'tally_closed_attested' => true,
            'warn_acknowledged' => true,
        ])->assertCreated()->json('data.uuid');

        $outsider = User::whereHas('tenants', fn ($query) => $query->where('tenants.id', $tenantB->id))->firstOrFail();

        $this->actingAs($outsider)
            ->postJson('/api/v1/tally/restores/'.$restoreUuid.'/download-tokens', [
                'file_id' => 1,
            ])
            ->assertNotFound();
    }

    public function test_restore_rejects_file_ids_from_another_tenant(): void
    {
        [$user, $tenant] = $this->createCustomer();
        [, $tenantB] = $this->createCustomer();
        $this->actingAs($user);
        $snapshotUuid = $this->createSnapshotWithFile('company/ledger.dat', 'ledger payload');

        $otherSnapshotUuid = $this->createSnapshotWithFile('company/other.dat', 'other payload');
        $otherFileId = BackupSnapshot::where('uuid', $otherSnapshotUuid)->firstOrFail()
            ->files()->firstOrFail()->id;

        $this->postJson('/api/v1/tally/restores', [
            'snapshot_uuid' => $snapshotUuid,
            'mode' => 'alternate',
            'target_path' => 'C:\\Restore',
            'file_ids' => [$otherFileId],
            'tally_closed_attested' => false,
            'warn_acknowledged' => true,
        ])->assertUnprocessable()->assertJsonPath('code', 'manifest_invalid');
    }

    public function test_restore_rejects_device_id_from_another_tenant(): void
    {
        [$user, $tenant] = $this->createCustomer();
        [, $tenantB] = $this->createCustomer();
        $this->actingAs($user);
        $snapshotUuid = $this->createSnapshotWithFile('company/ledger.dat', 'ledger payload');

        $deviceB = $this->createDeviceFor($tenantB, $user);

        $this->postJson('/api/v1/tally/restores', [
            'snapshot_uuid' => $snapshotUuid,
            'mode' => 'alternate',
            'target_path' => 'C:\\Restore',
            'device_id' => $deviceB->uuid,
            'tally_closed_attested' => false,
            'warn_acknowledged' => true,
        ])->assertStatus(404)->assertJsonPath('code', 'not_found');
    }

    private function createSnapshotWithFile(string $path, string $content): string
    {
        $jobUuid = $this->withHeader('X-Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/backup-jobs', ['name' => 'Restore fixture'])
            ->assertCreated()->json('data.uuid');

        $this->call('POST', '/api/v1/backup-jobs/'.$jobUuid.'/files', [], [], [], [
            'CONTENT_TYPE' => 'application/octet-stream',
            'HTTP_X_FILE_PATH' => $path,
            'HTTP_X_FILE_MODIFIED_AT' => now()->toIso8601String(),
        ], $content)->assertCreated();

        return $this->postJson('/api/v1/backup-jobs/'.$jobUuid.'/complete', [])
            ->assertCreated()->json('data.uuid');
    }

    private function createRestore(): string
    {
        $snapshotUuid = $this->createSnapshotWithFile('company/ledger.dat', 'ledger payload');

        return $this->postJson('/api/v1/tally/restores', [
            'snapshot_uuid' => $snapshotUuid,
            'mode' => 'alternate',
            'target_path' => 'C:\\Restore',
            'tally_closed_attested' => false,
            'warn_acknowledged' => true,
        ])->assertCreated()->json('data.uuid');
    }
}
