<?php

namespace App\Modules\Tally\Services;

use App\Models\User;
use App\Modules\Billing\Services\EntitlementService;
use App\Modules\Storage\Enums\BackupEventType;
use App\Modules\Storage\Enums\BackupJobStatus;
use App\Modules\Storage\Exceptions\StorageException;
use App\Modules\Storage\Models\BackupEvent;
use App\Modules\Storage\Models\BackupJob;
use App\Modules\Tally\Enums\CaptureMethod;
use App\Modules\Tally\Models\BackupSchedule;
use App\Modules\Tally\Models\TallyCompany;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Str;

final class TallyBackupService
{
    public function __construct(private readonly EntitlementService $entitlements) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function start(
        Tenant $tenant,
        User $user,
        TallyCompany $company,
        array $data = [],
    ): BackupJob {
        abort_unless($company->tenant_id === $tenant->id, 404);

        if (! $this->entitlements->allowsBackups($tenant)) {
            throw new StorageException('The subscription does not allow new backups.', 'subscription_inactive', 403);
        }

        $method = CaptureMethod::from($data['capture_method'] ?? $company->preferred_capture_method->value);
        $closed = (bool) ($data['tally_closed_attested'] ?? false);
        $activityDetected = (bool) ($data['activity_detected'] ?? false);

        if ($method === CaptureMethod::StrictClosed && ! $closed) {
            throw new StorageException(
                'Strict mode requires Tally to be closed before the backup starts.',
                'tally.running_strict_mode_required',
            );
        }

        if ($activityDetected && $method === CaptureMethod::PlainFolder) {
            throw new StorageException(
                'Tally data is actively changing; a plain folder copy cannot be labeled consistent.',
                'tally.unstable_source',
            );
        }

        if ($method === CaptureMethod::VerifiedNativeExport) {
            $version = (string) ($company->tally_version ?? '');
            $verified = config('foldersync.tally.verified_export_versions', []);

            if ($version === '' || ! in_array($version, $verified, true)) {
                throw new StorageException(
                    'No verified Tally-native export is configured for this version.',
                    'tally.unverified_export_method',
                );
            }
        }

        $scheduleId = $data['backup_schedule_id'] ?? null;

        if ($scheduleId !== null) {
            $schedule = BackupSchedule::where('tenant_id', $tenant->id)->findOrFail($scheduleId);
            abort_unless($schedule->tally_company_id === $company->id, 404);
        }

        $job = BackupJob::create([
            'tenant_id' => $tenant->id,
            'device_id' => $data['device_id'] ?? $company->device_id,
            'tally_company_id' => $company->id,
            'backup_schedule_id' => $scheduleId,
            'name' => $data['name'] ?? sprintf('%s - %s', $company->name, now()->toDateTimeString()),
            'source_type' => 'tally',
            'capture_method' => $method->value,
            'tally_closed_attested' => $closed,
            'activity_detected' => $activityDetected,
            'status' => BackupJobStatus::Open,
            'idempotency_key' => (string) ($data['idempotency_key'] ?? Str::uuid()),
            'expires_at' => now()->addMinutes((int) config('foldersync.storage.job_ttl_minutes')),
        ]);

        BackupEvent::create([
            'tenant_id' => $tenant->id,
            'backup_job_id' => $job->id,
            'event_type' => BackupEventType::JobCreated,
            'payload_json' => [
                'source_type' => 'tally',
                'capture_method' => $method->value,
                'tally_company_id' => $company->id,
                'tally_closed_attested' => $closed,
                'activity_detected' => $activityDetected,
            ],
        ]);

        return $job;
    }
}
