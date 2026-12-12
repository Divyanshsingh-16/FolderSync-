<?php

namespace App\Console\Commands;

use App\Modules\Folders\Enums\FolderMode;
use App\Modules\Folders\Models\FolderConfig;
use App\Modules\Folders\Services\FolderBackupService;
use App\Modules\Storage\Exceptions\StorageException;
use App\Modules\Tenancy\Enums\TenantRole;
use Illuminate\Console\Command;

class RunDueFolderBackups extends Command
{
    protected $signature = 'backup:run-due-folders';

    protected $description = 'Create backup jobs for folder configurations whose next run is due';

    public function handle(FolderBackupService $backups): int
    {
        $due = FolderConfig::where('enabled', true)
            ->where('mode', FolderMode::Backup)
            ->whereNotNull('next_run_at')
            ->where('next_run_at', '<=', now())
            ->with('tenant')
            ->orderBy('next_run_at')
            ->get();

        $created = 0;

        foreach ($due as $config) {
            $tenant = $config->tenant;
            $member = $tenant?->members()->where('role', TenantRole::Owner)->first();

            if ($tenant === null || $member === null) {
                continue;
            }

            try {
                $backups->start($tenant, $member->user()->firstOrFail(), $config);
                $created++;
            } catch (StorageException $exception) {
                $this->warn(sprintf('Folder %s: %s', $config->uuid, $exception->errorCode));
            }
        }

        $this->info(sprintf('Queued %d folder backup(s).', $created));

        return self::SUCCESS;
    }
}
