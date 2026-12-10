<?php

namespace App\Modules\Folders\Services;

use App\Models\User;
use App\Modules\Billing\Services\EntitlementService;
use App\Modules\Folders\Enums\FolderMode;
use App\Modules\Folders\Models\FolderConfig;
use App\Modules\Storage\Enums\BackupEventType;
use App\Modules\Storage\Enums\BackupJobStatus;
use App\Modules\Storage\Exceptions\StorageException;
use App\Modules\Storage\Models\BackupEvent;
use App\Modules\Storage\Models\BackupJob;
use App\Modules\Storage\Models\BackupSnapshot;
use App\Modules\Tally\Support\ScheduleCalculator;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class FolderBackupService
{
    public function __construct(private readonly EntitlementService $entitlements) {}

    public function start(Tenant $tenant, User $user, FolderConfig $config): BackupJob
    {
        abort_unless($config->tenant_id === $tenant->id, 404);

        if ($config->mode !== FolderMode::Backup) {
            throw new StorageException('Use a sync run for a two-way folder.', 'folder_mode_mismatch', 422);
        }

        if (! $config->enabled) {
            throw new StorageException('This folder configuration is disabled.', 'folder_disabled', 422);
        }

        if (! $this->entitlements->allowsBackups($tenant)) {
            throw new StorageException('The subscription does not allow new backups.', 'subscription_inactive', 403);
        }

        $configs = FolderConfig::where('tenant_id', $tenant->id)->where('mode', FolderMode::Backup)->count();
        if ($configs > $this->entitlements->maxBackupSets($tenant)) {
            throw new StorageException('The plan backup-set limit has been reached.', 'backup_set_limit_reached', 422);
        }

        $job = BackupJob::create([
            'tenant_id' => $tenant->id,
            'device_id' => $config->device_id,
            'folder_config_id' => $config->id,
            'name' => sprintf('%s - %s', $config->name, now()->toDateTimeString()),
            'source_type' => 'folder',
            'capture_method' => 'plain_folder',
            'status' => BackupJobStatus::Open,
            'idempotency_key' => (string) Str::uuid(),
            'expires_at' => now()->addMinutes((int) config('foldersync.storage.job_ttl_minutes')),
        ]);

        BackupEvent::create([
            'tenant_id' => $tenant->id,
            'backup_job_id' => $job->id,
            'event_type' => BackupEventType::JobCreated,
            'payload_json' => ['folder_config_uuid' => $config->uuid, 'requested_by' => $user->id],
        ]);

        $config->forceFill([
            'last_run_at' => now(),
            'next_run_at' => $config->cron_expression !== null
                ? ScheduleCalculator::nextRun($config->cron_expression, $config->timezone)
                : now()->addDay(),
        ])->save();

        return $job;
    }

    /**
     * Immutable recovery points for this folder, newest first.
     *
     * @return Collection<int, BackupSnapshot>
     */
    public function versions(FolderConfig $config): Collection
    {
        return BackupSnapshot::where('tenant_id', $config->tenant_id)
            ->whereHas('job', fn ($query) => $query->where('folder_config_id', $config->id))
            ->with('job')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }
}
