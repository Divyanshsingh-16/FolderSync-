<?php

namespace App\Console\Commands;

use App\Modules\Tally\Jobs\RunScheduledTallyBackup;
use App\Modules\Tally\Models\BackupSchedule;
use Illuminate\Console\Command;

class RunDueBackupSchedules extends Command
{
    protected $signature = 'backup:run-due-schedules';

    protected $description = 'Queue Tally backup jobs for schedules that are due';

    public function handle(): int
    {
        $due = BackupSchedule::where('enabled', true)
            ->whereNotNull('next_run_at')
            ->where('next_run_at', '<=', now())
            ->orderBy('next_run_at')
            ->get();

        foreach ($due as $schedule) {
            RunScheduledTallyBackup::dispatch($schedule->id);
        }

        $this->info(sprintf('Queued %d scheduled backup(s).', $due->count()));

        return self::SUCCESS;
    }
}
