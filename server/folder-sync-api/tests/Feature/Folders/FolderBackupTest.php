<?php

namespace Tests\Feature\Folders;

use App\Models\User;
use App\Modules\Folders\Enums\FolderMode;
use App\Modules\Folders\Models\FolderConfig;
use App\Modules\Folders\Models\FolderDeletion;
use App\Modules\Folders\Models\FolderSyncConflict;
use App\Modules\Folders\Models\FolderSyncRun;
use App\Modules\Folders\Services\FolderSyncService;
use App\Modules\Storage\Enums\BackupJobStatus;
use App\Modules\Storage\Enums\BackupSnapshotStatus;
use App\Modules\Storage\Models\BackupFile;
use App\Modules\Storage\Models\BackupJob;
use App\Modules\Storage\Models\BackupSnapshot;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\ApiTestHelpers;
use Tests\TestCase;

class FolderBackupTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatefulApi();
    }

    public function test_folder_configuration_can_be_created_and_listed(): void
    {
        [$user] = $this->createCustomer();
        $this->actingAs($user);

        $this->postJson('/api/v1/folders', [
            'name' => 'Accounts',
            'path' => 'C:\\Data\\Accounts',
            'mode' => 'backup',
            'include_rules' => ['*.dat'],
            'exclude_rules' => ['*.tmp'],
        ])->assertCreated()->assertJsonPath('data.mode', 'backup');

        $this->getJson('/api/v1/folders')->assertOk()
            ->assertJsonPath('data.0.name', 'Accounts')
            ->assertJsonPath('data.0.path', 'C:\\Data\\Accounts');
    }

    public function test_folder_config_can_be_partially_updated(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $config = $this->createFolder($tenant, FolderMode::Backup);

        $this->patchJson('/api/v1/folders/'.$config->uuid, ['enabled' => false])
            ->assertOk()
            ->assertJsonPath('data.enabled', false);

        $this->assertFalse($config->fresh()->enabled);
    }

    public function test_backup_mode_folder_starts_a_backup_job(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $config = $this->createFolder($tenant, FolderMode::Backup);

        $this->postJson('/api/v1/folders/'.$config->uuid.'/backups')->assertCreated();

        $job = BackupJob::where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame($config->id, $job->folder_config_id);
        $this->assertSame('folder', $job->source_type);
        $this->assertSame('plain_folder', $job->capture_method);
        $this->assertSame('open', $job->status->value);
    }

    public function test_due_folder_backups_are_queued_by_scheduled_command(): void
    {
        [, $tenant] = $this->createCustomer();
        $due = $this->createFolder($tenant, FolderMode::Backup);
        $due->forceFill(['next_run_at' => now()->subMinute()])->save();
        $future = $this->createFolder($tenant, FolderMode::Backup);
        $future->forceFill(['next_run_at' => now()->addDay()])->save();

        Artisan::call('backup:run-due-folders');

        $this->assertSame(1, BackupJob::where('tenant_id', $tenant->id)->count());
        $this->assertSame($due->id, BackupJob::firstOrFail()->folder_config_id);
    }

    public function test_sync_mode_folder_cannot_start_a_backup_job(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $config = $this->createFolder($tenant, FolderMode::Sync);

        $this->postJson('/api/v1/folders/'.$config->uuid.'/backups')
            ->assertUnprocessable()
            ->assertJsonPath('code', 'folder_mode_mismatch');

        $this->assertDatabaseCount('backup_jobs', 0);
    }

    public function test_sync_detects_a_two_sided_conflict_without_overwriting_either_copy(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $config = $this->createFolder($tenant, FolderMode::Sync);

        $this->createSnapshot($config, 'b');
        $this->setBaseline($config, 'a');

        $response = $this->startSync($config, [self::file('ledger.dat', 'c', 110)]);

        $response->assertCreated()->assertJsonPath('data.status', 'conflicts_found');
        $plan = $response->json('data.plan');
        $this->assertSame(['ledger.dat'], $plan['conflicts']);
        $this->assertSame([], $plan['to_upload']);
        $this->assertSame([], $plan['to_download']);
        $this->assertSame(1, FolderSyncConflict::where('folder_config_id', $config->id)->count());
    }

    public function test_one_sided_local_change_is_queued_for_upload(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $config = $this->createFolder($tenant, FolderMode::Sync);

        $this->createSnapshot($config, 'a');
        $this->setBaseline($config, 'a');

        $response = $this->startSync($config, [self::file('ledger.dat', 'c', 120)]);

        $response->assertCreated()->assertJsonPath('data.status', 'running');
        $plan = $response->json('data.plan');
        $this->assertSame(['ledger.dat'], $plan['to_upload']);
        $this->assertSame([], $plan['conflicts']);
    }

    public function test_local_deletion_is_preserved_and_never_propagated(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $config = $this->createFolder($tenant, FolderMode::Sync);

        $this->createSnapshot($config, 'a');
        $this->setBaseline($config, 'a');

        $response = $this->startSync($config, []);

        $response->assertCreated()->assertJsonPath('data.deletions_preserved', 1);
        $this->assertSame(['ledger.dat'], $response->json('data.plan.deletions'));
        $this->assertSame([], $response->json('data.plan.to_download'));
        $deletion = FolderDeletion::where('folder_config_id', $config->id)->firstOrFail();
        $this->assertSame('preserved', $deletion->decision);
        $this->assertSame('ledger.dat', $deletion->relative_path);
    }

    public function test_rename_is_detected_without_a_deletion_or_reupload(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $config = $this->createFolder($tenant, FolderMode::Sync);
        $this->createSnapshot($config, 'a', null, 'old.dat');
        $config->forceFill([
            'last_synced_manifest_json' => ['old.dat' => ['sha256' => str_repeat('a', 64), 'size' => 100, 'modified_at' => null]],
        ])->save();

        $response = $this->startSync($config, [self::file('new.dat', 'a', 100)])->assertCreated();

        $plan = $response->json('data.plan');
        $this->assertSame([['from' => 'old.dat', 'to' => 'new.dat']], $plan['moves']);
        $this->assertSame([], $plan['deletions']);
        $this->assertSame([], $plan['to_upload']);
        $this->assertSame(0, FolderDeletion::where('folder_config_id', $config->id)->count());
    }

    public function test_ambiguous_hash_is_not_treated_as_a_rename(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $config = $this->createFolder($tenant, FolderMode::Sync);
        $this->createSnapshot($config, 'a', null, 'old.dat');
        $config->forceFill([
            'last_synced_manifest_json' => ['old.dat' => ['sha256' => str_repeat('a', 64), 'size' => 100, 'modified_at' => null]],
        ])->save();

        $response = $this->startSync($config, [
            self::file('first.dat', 'a', 100),
            self::file('second.dat', 'a', 100),
        ])->assertCreated();

        $plan = $response->json('data.plan');
        $this->assertSame([], $plan['moves']);
        $this->assertSame(['old.dat'], $plan['deletions']);
        $this->assertCount(2, $plan['to_upload']);
    }

    public function test_large_file_is_rejected_before_a_sync_run_is_created(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $config = $this->createFolder($tenant, FolderMode::Sync);
        config()->set('foldersync.storage.max_file_bytes', 50);

        $this->startSync($config, [self::file('large.dat', 'a', 100)])
            ->assertStatus(413)
            ->assertJsonPath('code', 'file_too_large');

        $this->assertDatabaseCount('folder_sync_runs', 0);
    }

    public function test_conflict_resolution_moves_the_path_into_the_transfer_plan(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $config = $this->createFolder($tenant, FolderMode::Sync);

        $this->createSnapshot($config, 'b');
        $this->setBaseline($config, 'a');
        $run = $this->startSync($config, [self::file('ledger.dat', 'c', 110)])->assertCreated();
        $conflict = FolderSyncConflict::where('folder_config_id', $config->id)->firstOrFail();

        $this->postJson('/api/v1/folders/'.$config->uuid.'/conflicts/'.$conflict->uuid.'/resolve', [
            'resolution' => 'keep_local',
        ])->assertOk()->assertJsonPath('data.resolution', 'keep_local');

        $runModel = $this->runFrom($run);
        $runModel->refresh();
        $this->assertSame('running', $runModel->status->value);
        $this->assertSame(['ledger.dat'], $runModel->plan_json['to_upload']);
        $this->assertSame([], $runModel->plan_json['conflicts']);
    }

    public function test_sync_run_can_be_completed_and_advances_the_baseline(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $config = $this->createFolder($tenant, FolderMode::Sync);
        $run = $this->startSync($config, [self::file('ledger.dat', 'b', 100)])->assertCreated();
        $model = FolderSyncRun::where('uuid', $run->json('data.uuid'))->firstOrFail();

        $this->postJson('/api/v1/folders/'.$config->uuid.'/sync-runs/'.$model->uuid.'/complete', [
            'uploaded' => ['ledger.dat'],
        ])->assertOk()->assertJsonPath('data.status', 'completed');

        $config->refresh();
        $this->assertArrayHasKey('ledger.dat', $config->last_synced_manifest_json);
        $this->assertSame(1, $model->fresh()->uploaded_files);
        $this->assertNotNull($model->fresh()->completed_at);
    }

    public function test_sync_run_with_unresolved_conflicts_cannot_be_completed(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $config = $this->createFolder($tenant, FolderMode::Sync);
        $this->createSnapshot($config, 'b');
        $this->setBaseline($config, 'a');
        $run = $this->startSync($config, [self::file('ledger.dat', 'c', 110)])->assertCreated();
        $model = FolderSyncRun::where('uuid', $run->json('data.uuid'))->firstOrFail();

        $this->postJson('/api/v1/folders/'.$config->uuid.'/sync-runs/'.$model->uuid.'/complete', [])
            ->assertStatus(409)
            ->assertJsonPath('code', 'sync_conflicts_unresolved');
    }

    public function test_later_version_resolution_queues_the_newer_local_copy(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $config = $this->createFolder($tenant, FolderMode::Sync);
        $this->createSnapshot($config, 'b', now()->subHour());
        $this->setBaseline($config, 'a');
        $local = self::file('ledger.dat', 'c', 110);
        $local['modified_at'] = now()->addHour()->toIso8601String();
        $run = $this->startSync($config, [$local])->assertCreated();
        $conflict = FolderSyncConflict::where('folder_config_id', $config->id)->firstOrFail();

        $this->postJson('/api/v1/folders/'.$config->uuid.'/conflicts/'.$conflict->uuid.'/resolve', [
            'resolution' => 'later_version',
        ])->assertOk()->assertJsonPath('data.resolution', 'later_version');

        $plan = FolderSyncRun::where('uuid', $run->json('data.uuid'))->firstOrFail()->plan_json;
        $this->assertSame(['ledger.dat'], $plan['to_upload']);
        $this->assertSame([], $plan['to_download']);
        $this->assertSame([], $plan['conflicts']);
    }

    public function test_later_version_resolution_queues_the_newer_remote_copy(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $config = $this->createFolder($tenant, FolderMode::Sync);
        $this->createSnapshot($config, 'b', now()->addHour());
        $this->setBaseline($config, 'a');
        $local = self::file('ledger.dat', 'c', 110);
        $local['modified_at'] = now()->subHour()->toIso8601String();
        $run = $this->startSync($config, [$local])->assertCreated();
        $conflict = FolderSyncConflict::where('folder_config_id', $config->id)->firstOrFail();

        $this->postJson('/api/v1/folders/'.$config->uuid.'/conflicts/'.$conflict->uuid.'/resolve', [
            'resolution' => 'later_version',
        ])->assertOk();

        $plan = FolderSyncRun::where('uuid', $run->json('data.uuid'))->firstOrFail()->plan_json;
        $this->assertSame(['ledger.dat'], $plan['to_download']);
        $this->assertSame([], $plan['to_upload']);
    }

    public function test_later_version_resolution_is_rejected_when_timestamps_are_missing(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $config = $this->createFolder($tenant, FolderMode::Sync);
        $this->createSnapshot($config, 'b');
        $this->setBaseline($config, 'a');
        $this->startSync($config, [self::file('ledger.dat', 'c', 110)])->assertCreated();
        $conflict = FolderSyncConflict::where('folder_config_id', $config->id)->firstOrFail();

        $this->postJson('/api/v1/folders/'.$config->uuid.'/conflicts/'.$conflict->uuid.'/resolve', [
            'resolution' => 'later_version',
        ])->assertStatus(422)->assertJsonPath('code', 'later_version_undetermined');
    }

    public function test_interrupted_sync_run_is_recovered_as_failed(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $config = $this->createFolder($tenant, FolderMode::Sync);
        $run = $this->startSync($config, [self::file('ledger.dat', 'a', 100)])->assertCreated();
        $model = FolderSyncRun::where('uuid', $run->json('data.uuid'))->firstOrFail();
        $model->forceFill(['updated_at' => now()->subHours(5)])->saveQuietly();

        $this->assertSame(1, app(FolderSyncService::class)->recoverStaleRuns());

        $model->refresh();
        $this->assertSame('failed', $model->status->value);
        $this->assertSame('sync_interrupted', $model->error_code);
    }

    public function test_another_tenant_cannot_access_a_folder(): void
    {
        [$owner, $tenantA] = $this->createCustomer();
        [, $tenantB] = $this->createCustomer();
        $config = $this->createFolder($tenantA, FolderMode::Backup);
        $outsider = User::whereHas('tenants', fn ($query) => $query->where('tenants.id', $tenantB->id))->firstOrFail();

        $this->actingAs($outsider)->getJson('/api/v1/folders/'.$config->uuid)->assertNotFound();
        $this->actingAs($outsider)->getJson('/api/v1/folders')->assertOk()->assertJsonCount(0, 'data');
    }

    private function setBaseline(FolderConfig $config, string $hashChar): void
    {
        $config->forceFill([
            'last_synced_manifest_json' => [
                'ledger.dat' => ['sha256' => str_repeat($hashChar, 64), 'size' => 100, 'modified_at' => null],
            ],
        ])->save();
    }

    private function createSnapshot(FolderConfig $config, string $hashChar, ?Carbon $modifiedAt = null, string $path = 'ledger.dat'): void
    {
        $job = BackupJob::create([
            'tenant_id' => $config->tenant_id,
            'folder_config_id' => $config->id,
            'name' => 'Folder snapshot',
            'source_type' => 'folder',
            'status' => BackupJobStatus::Completed,
            'idempotency_key' => (string) Str::uuid(),
        ]);
        $snapshot = BackupSnapshot::create([
            'tenant_id' => $config->tenant_id,
            'backup_job_id' => $job->id,
            'manifest_sha256' => str_repeat('f', 64),
            'status' => BackupSnapshotStatus::Active,
        ]);
        BackupFile::create([
            'tenant_id' => $config->tenant_id,
            'snapshot_id' => $snapshot->id,
            'path' => $path,
            'entry_type' => 'file',
            'size_bytes' => 100,
            'file_sha256' => str_repeat($hashChar, 64),
            'modified_at' => $modifiedAt,
            'chunks_json' => [],
        ]);
    }

    private function runFrom(TestResponse $response): FolderSyncRun
    {
        return FolderSyncRun::where('uuid', $response->json('data.uuid'))->firstOrFail();
    }

    private function createFolder(Tenant $tenant, FolderMode $mode): FolderConfig
    {
        return FolderConfig::create([
            'tenant_id' => $tenant->id,
            'name' => 'Accounts',
            'path' => 'C:\\Data\\Accounts',
            'mode' => $mode,
            'include_rules' => [],
            'exclude_rules' => [],
            'extension_filters' => [],
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $files
     */
    private function startSync(FolderConfig $config, array $files): TestResponse
    {
        return $this->postJson('/api/v1/folders/'.$config->uuid.'/sync-runs', ['files' => $files]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function file(string $path, string $hashChar, int $size): array
    {
        return [
            'path' => $path,
            'sha256' => str_repeat($hashChar, 64),
            'size' => $size,
            'modified_at' => now()->toIso8601String(),
        ];
    }
}
