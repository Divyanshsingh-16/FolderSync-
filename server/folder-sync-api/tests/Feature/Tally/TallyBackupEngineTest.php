<?php

namespace Tests\Feature\Tally;

use App\Models\User;
use App\Modules\Storage\Enums\BackupSnapshotStatus;
use App\Modules\Storage\Enums\ChunkState;
use App\Modules\Storage\Models\BackupJob;
use App\Modules\Storage\Models\BackupSnapshot;
use App\Modules\Storage\Models\StorageChunk;
use App\Modules\Tally\Models\BackupSchedule;
use App\Modules\Tally\Models\RetentionPolicy;
use App\Modules\Tally\Models\TallyCompany;
use App\Modules\Tally\Services\RetentionService;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ApiTestHelpers;
use Tests\TestCase;

class TallyBackupEngineTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatefulApi();
        $this->clearTestStorage();
        Storage::fake('s3');
    }

    public function test_manual_backup_persists_tally_provenance(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $company = $this->companyFor($tenant, $user);

        $response = $this->postJson('/api/v1/tally/companies/'.$company->uuid.'/backups', [
            'capture_method' => 'strict_closed',
            'tally_closed_attested' => true,
            'activity_detected' => false,
        ])->assertCreated();

        $job = BackupJob::where('uuid', $response->json('data.uuid'))->firstOrFail();

        $this->assertSame('tally', $job->source_type);
        $this->assertSame('strict_closed', $job->capture_method);
        $this->assertTrue($job->tally_closed_attested);
        $this->assertSame($company->id, $job->tally_company_id);
    }

    public function test_tally_company_creation_respects_plan_backup_set_limit(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $tenant->subscription()->firstOrFail()->plan()->firstOrFail()->update(['max_backup_sets' => 1]);
        $device = $this->createDeviceFor($tenant, $user);
        $payload = [
            'name' => 'Acme Traders',
            'data_path' => 'C:\\Tally\\Acme',
            'device_id' => $device->uuid,
        ];

        $this->postJson('/api/v1/tally/companies', $payload)->assertCreated();
        $this->postJson('/api/v1/tally/companies', array_merge($payload, ['name' => 'Second Traders']))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'backup_set_limit_reached');

        $this->assertSame(1, TallyCompany::where('tenant_id', $tenant->id)->count());
    }

    public function test_strict_mode_without_closed_attestation_returns_422(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $company = $this->companyFor($tenant, $user);

        $this->postJson('/api/v1/tally/companies/'.$company->uuid.'/backups', [
            'capture_method' => 'strict_closed',
            'tally_closed_attested' => false,
            'activity_detected' => false,
        ])->assertUnprocessable()->assertJsonPath('code', 'tally.running_strict_mode_required');

        $this->assertDatabaseCount('backup_jobs', 0);
    }

    public function test_plain_folder_capture_with_detected_activity_is_rejected(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $company = $this->companyFor($tenant, $user);

        $this->postJson('/api/v1/tally/companies/'.$company->uuid.'/backups', [
            'capture_method' => 'plain_folder',
            'activity_detected' => true,
        ])->assertUnprocessable()->assertJsonPath('code', 'tally.unstable_source');
    }

    public function test_another_tenant_cannot_start_a_backup_for_a_company(): void
    {
        [$owner, $tenantA] = $this->createCustomer();
        [, $tenantB] = $this->createCustomer();
        $company = $this->companyFor($tenantA, $owner);

        $outsider = User::whereHas('tenants', fn ($query) => $query->where('tenants.id', $tenantB->id))->firstOrFail();

        $this->actingAs($outsider)
            ->postJson('/api/v1/tally/companies/'.$company->uuid.'/backups', [
                'capture_method' => 'vss',
                'activity_detected' => false,
            ])
            ->assertNotFound();
    }

    public function test_viewer_cannot_start_a_backup(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $user->membershipFor($tenant)->forceFill(['role' => TenantRole::Viewer])->save();
        $company = $this->companyFor($tenant, $user);

        $this->actingAs($user)
            ->postJson('/api/v1/tally/companies/'.$company->uuid.'/backups', [
                'capture_method' => 'vss',
                'activity_detected' => false,
            ])
            ->assertForbidden();
    }

    public function test_schedule_rejects_out_of_range_cron_and_accepts_supported_format(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $company = $this->companyFor($tenant, $user);
        $url = '/api/v1/tally/companies/'.$company->uuid.'/schedules';

        $this->postJson($url, [
            'cron_expression' => '99 99 * * *',
            'timezone' => 'Asia/Kolkata',
            'capture_method' => 'vss',
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonPath('errors.cron_expression.0', 'Use the supported 24-hour format "HH MM * * *" (for example "20 30 * * *").');

        $this->postJson($url, [
            'cron_expression' => '20 30 * * *',
            'timezone' => 'Asia/Kolkata',
            'capture_method' => 'vss',
        ])->assertCreated();

        $schedule = BackupSchedule::firstOrFail();

        $this->assertSame('20:30', $schedule->next_run_at->format('H:i'));
    }

    public function test_retention_expires_old_snapshot_and_releases_its_chunks(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $company = $this->companyFor($tenant, $user);

        $old = $this->snapshotFor($company, 'old ledger data');
        $old->forceFill(['created_at' => now()->subDays(30)])->save();
        $new = $this->snapshotFor($company, 'new ledger data');

        RetentionPolicy::factory()->for($tenant)->create([
            'tally_company_id' => $company->id,
            'daily_count' => 0,
            'weekly_count' => 0,
            'monthly_count' => 0,
            'max_age_days' => 1,
        ]);

        $expired = app(RetentionService::class)->apply($tenant);

        $this->assertCount(1, $expired);
        $this->assertSame(BackupSnapshotStatus::Expired, $old->fresh()->status);
        $this->assertSame(BackupSnapshotStatus::Active, $new->fresh()->status);

        $oldChunk = StorageChunk::where('sha256', hash('sha256', 'old ledger data'))->firstOrFail();

        $this->assertSame(0, $oldChunk->fresh()->ref_count);
        $this->assertSame(ChunkState::Unreferenced, $oldChunk->fresh()->state);
        $this->assertDatabaseCount('snapshot_chunks', 1);
    }

    public function test_restore_download_token_is_single_use_and_tenant_scoped(): void
    {
        [$user, $tenant] = $this->createCustomer();
        [, $tenantB] = $this->createCustomer();
        $this->actingAs($user);
        $company = $this->companyFor($tenant, $user);
        $snapshot = $this->snapshotFor($company, 'restore payload');
        $file = $snapshot->files()->firstOrFail();

        $restore = $this->postJson('/api/v1/tally/restores', [
            'snapshot_uuid' => $snapshot->uuid,
            'mode' => 'alternate',
            'target_path' => 'D:\\Restore\\Ledger',
            'tally_closed_attested' => true,
            'warn_acknowledged' => true,
        ])->assertCreated();

        $restoreUuid = $restore->json('data.uuid');
        $issued = $this->postJson('/api/v1/tally/restores/'.$restoreUuid.'/download-tokens', [
            'file_id' => $file->id,
        ])->assertCreated();

        $path = '/api/v1/tally/restores/'.$restoreUuid.'/download?token='.$issued->json('data.token');

        $this->get($path)->assertOk()->assertHeader('X-Restored-Sha256', hash('sha256', 'restore payload'));
        $this->get($path)->assertStatus(410)->assertJsonPath('code', 'download_token_used');

        $outsider = User::whereHas('tenants', fn ($query) => $query->where('tenants.id', $tenantB->id))->firstOrFail();

        $this->actingAs($outsider)->get($path)->assertNotFound();
    }

    private function companyFor(Tenant $tenant, User $user): TallyCompany
    {
        $device = $this->createDeviceFor($tenant, $user);

        return TallyCompany::factory()->for($tenant)->create(['device_id' => $device->id]);
    }

    private function snapshotFor(TallyCompany $company, string $content): BackupSnapshot
    {
        $jobUuid = $this->postJson('/api/v1/tally/companies/'.$company->uuid.'/backups', [
            'capture_method' => 'vss',
            'activity_detected' => false,
        ])->assertCreated()->json('data.uuid');

        $this->call('POST', '/api/v1/backup-jobs/'.$jobUuid.'/files', [], [], [], [
            'CONTENT_TYPE' => 'application/octet-stream',
            'HTTP_X_FILE_PATH' => 'company/ledger.dat',
            'HTTP_X_FILE_MODIFIED_AT' => now()->toIso8601String(),
        ], $content)->assertCreated();

        $snapshotUuid = $this->postJson('/api/v1/backup-jobs/'.$jobUuid.'/complete', [])
            ->assertCreated()
            ->json('data.uuid');

        return BackupSnapshot::where('uuid', $snapshotUuid)->firstOrFail();
    }
}
