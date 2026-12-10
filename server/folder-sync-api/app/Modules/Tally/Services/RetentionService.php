<?php

namespace App\Modules\Tally\Services;

use App\Modules\Storage\Enums\BackupEventType;
use App\Modules\Storage\Enums\BackupSnapshotStatus;
use App\Modules\Storage\Models\BackupEvent;
use App\Modules\Storage\Models\BackupSnapshot;
use App\Modules\Tally\Models\RetentionPolicy;
use App\Modules\Tenancy\Models\Tenant;

final class RetentionService
{
    /**
     * Marks snapshots past the configured policy as expired. Physical removal is
     * handled only by garbage collection after the grace period, and legal holds
     * always win.
     *
     * @return array<int, array{snapshot_id: int, uuid: string}>
     */
    public function apply(Tenant $tenant): array
    {
        $expired = [];
        $policies = RetentionPolicy::where('tenant_id', $tenant->id)->get();

        foreach ($policies as $policy) {
            $query = BackupSnapshot::where('tenant_id', $tenant->id)
                ->where('status', BackupSnapshotStatus::Active->value)
                ->where('legal_hold', false)
                ->orderByDesc('created_at')
                ->orderByDesc('id');

            if ($policy->tally_company_id !== null) {
                $query->where('tally_company_id', $policy->tally_company_id);
            }

            $snapshots = $query->get();

            if ($snapshots->isEmpty()) {
                continue;
            }

            $keep = $this->retentionSet($snapshots, $policy);
            $latestId = $snapshots->first()->id;

            foreach ($snapshots as $snapshot) {
                $tooOld = $snapshot->created_at->lt(now()->subDays($policy->max_age_days));

                if (! $tooOld && in_array($snapshot->id, $keep, true)) {
                    continue;
                }

                if ($snapshot->id === $latestId) {
                    continue;
                }

                $snapshot->forceFill([
                    'status' => BackupSnapshotStatus::Expired,
                    'expires_at' => now(),
                ])->save();

                BackupEvent::create([
                    'tenant_id' => $tenant->id,
                    'backup_snapshot_id' => $snapshot->id,
                    'event_type' => BackupEventType::SnapshotExpired,
                    'payload_json' => ['reason' => 'retention_policy', 'policy_id' => $policy->id],
                ]);

                $expired[] = ['snapshot_id' => $snapshot->id, 'uuid' => $snapshot->uuid];
            }
        }

        return $expired;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, BackupSnapshot>  $snapshots
     * @return array<int, int>
     */
    private function retentionSet($snapshots, RetentionPolicy $policy): array
    {
        $keep = [];
        $daily = [];
        $weekly = [];
        $monthly = [];

        foreach ($snapshots as $snapshot) {
            $day = $snapshot->created_at->toDateString();
            $week = $snapshot->created_at->isoWeek();
            $month = $snapshot->created_at->format('Y-m');

            if (count($daily) < $policy->daily_count && ! isset($daily[$day])) {
                $daily[$day] = true;
                $keep[] = $snapshot->id;
            }

            if (count($weekly) < $policy->weekly_count && ! isset($weekly[$week])) {
                $weekly[$week] = true;
                $keep[] = $snapshot->id;
            }

            if (count($monthly) < $policy->monthly_count && ! isset($monthly[$month])) {
                $monthly[$month] = true;
                $keep[] = $snapshot->id;
            }
        }

        return array_values(array_unique($keep));
    }
}
