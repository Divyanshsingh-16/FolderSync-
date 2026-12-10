<?php

namespace App\Modules\Tally\Jobs;

use App\Modules\Storage\Enums\BackupEventType;
use App\Modules\Storage\Models\BackupEvent;
use App\Modules\Tally\Models\BackupSchedule;
use App\Modules\Tally\Services\TallyBackupService;
use App\Modules\Tally\Support\ScheduleCalculator;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

final class RunScheduledTallyBackup implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly int $scheduleId) {}

    public function uniqueId(): string
    {
        return 'scheduled-backup-'.$this->scheduleId;
    }

    public function handle(TallyBackupService $backups): void
    {
        $schedule = BackupSchedule::find($this->scheduleId);

        if ($schedule === null || ! $schedule->enabled) {
            return;
        }

        $company = $schedule->company()->firstOrFail();
        $tenant = Tenant::findOrFail($schedule->tenant_id);
        $requester = $company->device()->firstOrFail()->registeredBy;

        $job = $backups->start($tenant, $requester, $company, [
            'capture_method' => $schedule->capture_method->value,
            'backup_schedule_id' => $schedule->id,
            'device_id' => $schedule->device_id,
            'name' => sprintf('Scheduled backup - %s', $company->name),
        ]);

        $schedule->forceFill([
            'last_run_at' => now(),
            'next_run_at' => $this->nextRun($schedule),
        ])->save();

        BackupEvent::create([
            'tenant_id' => $tenant->id,
            'backup_job_id' => $job->id,
            'event_type' => BackupEventType::ScheduleTriggered,
            'payload_json' => ['schedule_id' => $schedule->id],
        ]);
    }

    private function nextRun(BackupSchedule $schedule): Carbon
    {
        return ScheduleCalculator::nextRun($schedule->cron_expression, $schedule->timezone);
    }
}
