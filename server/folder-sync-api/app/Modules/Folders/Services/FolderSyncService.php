<?php

namespace App\Modules\Folders\Services;

use App\Modules\Folders\Enums\ConflictResolution;
use App\Modules\Folders\Enums\FolderMode;
use App\Modules\Folders\Enums\SyncRunStatus;
use App\Modules\Folders\Models\FolderConfig;
use App\Modules\Folders\Models\FolderDeletion;
use App\Modules\Folders\Models\FolderSyncConflict;
use App\Modules\Folders\Models\FolderSyncRun;
use App\Modules\Folders\Support\RelativePath;
use App\Modules\Storage\Enums\BackupSnapshotStatus;
use App\Modules\Storage\Exceptions\StorageException;
use App\Modules\Storage\Models\BackupSnapshot;
use App\Modules\Tally\Support\ScheduleCalculator;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Carbon;

final class FolderSyncService
{
    /**
     * @param  array<int, array<string, mixed>>  $localFiles
     */
    public function startRun(Tenant $tenant, FolderConfig $config, array $localFiles): FolderSyncRun
    {
        abort_unless($config->tenant_id === $tenant->id, 404);

        if ($config->mode !== FolderMode::Sync) {
            throw new StorageException('This folder is configured for backup only.', 'folder_mode_mismatch', 422);
        }

        if (! $config->enabled) {
            throw new StorageException('This folder configuration is disabled.', 'folder_disabled', 422);
        }

        $maxBytes = (int) config('foldersync.storage.max_file_bytes');
        $local = [];

        foreach ($localFiles as $entry) {
            $path = $entry['path'] ?? null;

            if (! RelativePath::isValid($path)) {
                throw new StorageException('The sync manifest contains an invalid relative path.', 'manifest_invalid');
            }

            $sha256 = $entry['sha256'] ?? null;
            $size = $entry['size'] ?? null;

            if (! is_string($sha256) || ! preg_match('/^[a-f0-9]{64}$/', $sha256) || ! is_numeric($size)) {
                throw new StorageException('The sync manifest contains an invalid file entry.', 'manifest_invalid');
            }

            if ((int) $size > $maxBytes) {
                throw new StorageException('A file exceeds the configured maximum transfer size.', 'file_too_large', 413);
            }

            $local[(string) $path] = [
                'sha256' => $sha256,
                'size' => (int) $size,
                'modified_at' => is_string($entry['modified_at'] ?? null) ? $entry['modified_at'] : null,
            ];
        }

        $remote = $this->remoteManifest($config);
        $baseline = $config->last_synced_manifest_json ?? $remote;

        if ($remote === [] && is_array($config->last_synced_manifest_json) && $config->last_synced_manifest_json !== []) {
            $remote = $config->last_synced_manifest_json;
        }
        $plan = [
            'local' => $local,
            'remote' => $remote,
            'to_upload' => [],
            'to_download' => [],
            'unchanged' => [],
            'conflicts' => [],
            'deletions' => [],
            'moves' => [],
        ];

        // A local file with the same content hash as a missing remote path is a
        // reliable rename/move candidate. Ambiguous hashes are never treated as
        // moves; they remain an upload plus a preserved deletion.
        $localByHash = [];
        foreach ($local as $candidatePath => $entry) {
            if (isset($remote[$candidatePath])) {
                continue;
            }
            $localByHash[$entry['sha256']][] = $candidatePath;
        }
        foreach ($localByHash as &$candidates) {
            if (count($candidates) !== 1) {
                $candidates = [];
            }
        }
        unset($candidates);
        $movedTargets = [];
        $movedSources = [];

        foreach ($remote as $remotePath => $entry) {
            if (isset($local[$remotePath])) {
                continue;
            }

            $candidates = $localByHash[$entry['sha256']] ?? [];
            $target = $candidates[0] ?? null;

            if ($target !== null && ! isset($movedTargets[$target])) {
                $movedTargets[$target] = true;
                $movedSources[$remotePath] = true;
                $plan['moves'][] = ['from' => $remotePath, 'to' => $target];
            }
        }

        foreach (array_unique([...array_keys($local), ...array_keys($remote)]) as $path) {
            if (isset($movedSources[$path])) {
                continue;
            }

            if (isset($movedTargets[$path])) {
                $plan['unchanged'][] = $path;

                continue;
            }
            $hasLocal = isset($local[$path]);
            $hasRemote = isset($remote[$path]);
            $localHash = $hasLocal ? $local[$path]['sha256'] : null;
            $remoteHash = $hasRemote ? $remote[$path]['sha256'] : null;
            $baseHash = $baseline[$path]['sha256'] ?? null;

            if ($hasLocal && ! $hasRemote) {
                $plan['to_upload'][] = $path;

                continue;
            }

            if (! $hasLocal && $hasRemote) {
                // Accidental local deletion never destroys a historical copy.
                FolderDeletion::create([
                    'tenant_id' => $tenant->id,
                    'folder_config_id' => $config->id,
                    'relative_path' => $path,
                    'sha256' => $remoteHash,
                    'detected_at' => now(),
                    'decision' => 'preserved',
                ]);
                $plan['deletions'][] = $path;

                continue;
            }

            if ($localHash === $remoteHash) {
                $plan['unchanged'][] = $path;

                continue;
            }

            $localChanged = $hasLocal && ($baseHash === null || $baseHash !== $localHash);
            $remoteChanged = $hasRemote && ($baseHash === null || $baseHash !== $remoteHash);

            if ($localChanged && $remoteChanged) {
                $plan['conflicts'][] = $path;
            } elseif ($localChanged) {
                $plan['to_upload'][] = $path;
            } elseif ($remoteChanged) {
                $plan['to_download'][] = $path;
            } else {
                $plan['conflicts'][] = $path;
            }
        }

        $run = FolderSyncRun::create([
            'tenant_id' => $tenant->id,
            'folder_config_id' => $config->id,
            'status' => $plan['conflicts'] === [] ? SyncRunStatus::Running : SyncRunStatus::ConflictsFound,
            'direction' => 'two_way',
            'snapshot_uuid' => $this->latestSnapshot($config)?->uuid,
            'plan_json' => $plan,
            'conflicts_count' => count($plan['conflicts']),
            'deletions_preserved' => count($plan['deletions']),
            'started_at' => now(),
        ]);

        foreach ($plan['conflicts'] as $path) {
            FolderSyncConflict::create([
                'tenant_id' => $tenant->id,
                'folder_config_id' => $config->id,
                'sync_run_id' => $run->id,
                'relative_path' => $path,
                'local_sha256' => $local[$path]['sha256'] ?? null,
                'remote_sha256' => $remote[$path]['sha256'] ?? null,
                'local_modified_at' => isset($local[$path]['modified_at'])
                    ? Carbon::parse($local[$path]['modified_at'])
                    : null,
                'remote_modified_at' => isset($remote[$path]['modified_at'])
                    ? Carbon::parse($remote[$path]['modified_at'])
                    : null,
            ]);
        }

        $config->forceFill(['last_run_at' => now()])->save();

        return $run;
    }

    public function resolveConflict(Tenant $tenant, FolderConfig $config, FolderSyncConflict $conflict, ConflictResolution $resolution): FolderSyncConflict
    {
        abort_unless($conflict->tenant_id === $tenant->id && $conflict->folder_config_id === $config->id, 404);

        if ($conflict->resolution !== null) {
            abort(409, 'This conflict has already been resolved.');
        }

        $conflict->forceFill([
            'resolution' => $resolution,
            'resolved_at' => now(),
        ])->save();

        $run = $conflict->run()->firstOrFail();
        $plan = $run->plan_json ?? [];
        $conflicts = array_values(array_filter($plan['conflicts'] ?? [], fn (string $path) => $path !== $conflict->relative_path));

        if ($resolution === ConflictResolution::KeepLocal) {
            $plan['to_upload'][] = $conflict->relative_path;
        } elseif ($resolution === ConflictResolution::KeepRemote) {
            $plan['to_download'][] = $conflict->relative_path;
        } elseif ($resolution === ConflictResolution::LaterVersion) {
            $localAt = $conflict->local_modified_at;
            $remoteAt = $conflict->remote_modified_at;

            if ($localAt === null || $remoteAt === null || $localAt->equalTo($remoteAt)) {
                throw new StorageException(
                    'Choosing the later version requires different local and remote modification times.',
                    'later_version_undetermined',
                    422,
                );
            }

            if ($localAt->greaterThan($remoteAt)) {
                $plan['to_upload'][] = $conflict->relative_path;
            } else {
                $plan['to_download'][] = $conflict->relative_path;
            }
        }

        $plan['conflicts'] = $conflicts;
        $remaining = count($conflicts);
        $run->forceFill([
            'plan_json' => $plan,
            'conflicts_count' => $remaining,
            'status' => $remaining === 0 ? SyncRunStatus::Running : SyncRunStatus::ConflictsFound,
        ])->save();

        return $conflict->refresh();
    }

    /**
     * @param  array<int, string>  $uploaded
     * @param  array<int, string>  $downloaded
     */
    public function completeRun(FolderSyncRun $run, array $uploaded = [], array $downloaded = []): void
    {
        abort_unless(
            in_array($run->status, [SyncRunStatus::Running, SyncRunStatus::ConflictsFound], true),
            409,
            'This sync run cannot be completed.',
        );

        if ($run->conflicts()->whereNull('resolution')->exists()) {
            throw new StorageException('Unresolved conflicts must be handled before completing the run.', 'sync_conflicts_unresolved', 409);
        }

        $plan = $run->plan_json ?? [];
        $manifest = $plan['remote'] ?? [];
        $local = $plan['local'] ?? [];

        foreach (array_unique([...$uploaded, ...($plan['to_upload'] ?? [])]) as $path) {
            if (isset($local[$path])) {
                $manifest[$path] = $local[$path];
            }
        }

        $run->forceFill([
            'status' => SyncRunStatus::Completed,
            'uploaded_files' => count(array_unique($uploaded)),
            'downloaded_files' => count(array_unique($downloaded)),
            'completed_at' => now(),
        ])->save();

        $config = $run->config()->firstOrFail();
        $config->forceFill([
            'last_synced_manifest_json' => $manifest,
            'last_run_at' => now(),
            'next_run_at' => $config->cron_expression !== null
                ? ScheduleCalculator::nextRun($config->cron_expression, $config->timezone)
                : now()->addDay(),
        ])->save();
    }

    public function recoverStaleRuns(int $hours = 2): int
    {
        $recovered = 0;

        FolderSyncRun::where('status', SyncRunStatus::Running)
            ->where('updated_at', '<', now()->subHours($hours))
            ->chunkById(100, function ($runs) use (&$recovered): void {
                foreach ($runs as $run) {
                    /** @var FolderSyncRun $run */
                    $run->forceFill([
                        'status' => SyncRunStatus::Failed,
                        'error_code' => 'sync_interrupted',
                        'completed_at' => now(),
                    ])->save();
                    $recovered++;
                }
            });

        return $recovered;
    }

    /**
     * @return array<string, array{sha256: string, size: int, modified_at: string|null}>
     */
    private function remoteManifest(FolderConfig $config): array
    {
        $snapshot = $this->latestSnapshot($config);

        if ($snapshot === null) {
            return [];
        }

        $manifest = [];

        foreach ($snapshot->files()->get() as $file) {
            if ($file->entry_type !== 'file') {
                continue;
            }

            $manifest[$file->path] = [
                'sha256' => (string) $file->file_sha256,
                'size' => (int) $file->size_bytes,
                'modified_at' => $file->modified_at?->toIso8601String(),
            ];
        }

        return $manifest;
    }

    private function latestSnapshot(FolderConfig $config): ?BackupSnapshot
    {
        return BackupSnapshot::where('tenant_id', $config->tenant_id)
            ->whereHas('job', fn ($query) => $query->where('folder_config_id', $config->id))
            ->where('status', BackupSnapshotStatus::Active)
            ->orderByDesc('id')
            ->first();
    }
}
