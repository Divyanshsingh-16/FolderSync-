<?php

namespace App\Modules\Tally\Services;

use App\Modules\Billing\Models\StorageUsage;
use App\Modules\Billing\Services\EntitlementService;
use App\Modules\Storage\Enums\BackupEventType;
use App\Modules\Storage\Enums\BackupSnapshotStatus;
use App\Modules\Storage\Enums\ChunkState;
use App\Modules\Storage\Models\BackupEvent;
use App\Modules\Storage\Models\BackupSnapshot;
use App\Modules\Storage\Models\StorageChunk;
use App\Modules\Tally\Enums\RestoreStatus;
use App\Modules\Tally\Models\RetentionPolicy;
use App\Modules\Tally\Models\TallyRestore;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class RetentionService
{
    public function __construct(private readonly EntitlementService $entitlements) {}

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
        $planDays = $this->entitlements->retentionDays($tenant);
        $protected = TallyRestore::where('tenant_id', $tenant->id)
            ->whereIn('status', [RestoreStatus::Pending, RestoreStatus::Preparing])
            ->pluck('backup_snapshot_id')
            ->all();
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

            $maxAgeDays = min($policy->max_age_days, $planDays);

            foreach ($snapshots as $snapshot) {
                if (in_array($snapshot->id, $protected, true)) {
                    continue;
                }

                $tooOld = $snapshot->created_at->lt(now()->subDays($maxAgeDays));

                if (! $tooOld && in_array($snapshot->id, $keep, true)) {
                    continue;
                }

                if ($snapshot->id === $latestId) {
                    continue;
                }

                DB::transaction(function () use ($snapshot, $tenant, $policy, &$expired): void {
                    /** @var BackupSnapshot $locked */
                    $locked = BackupSnapshot::where('id', $snapshot->id)->lockForUpdate()->firstOrFail();

                    if ($locked->status === BackupSnapshotStatus::Expired) {
                        return;
                    }

                    $locked->forceFill([
                        'status' => BackupSnapshotStatus::Expired,
                        'expires_at' => now(),
                    ])->save();

                    $released = $this->releaseChunkReferences($locked);

                    BackupEvent::create([
                        'tenant_id' => $tenant->id,
                        'backup_snapshot_id' => $locked->id,
                        'event_type' => BackupEventType::SnapshotExpired,
                        'payload_json' => [
                            'reason' => 'retention_policy',
                            'policy_id' => $policy->id,
                            'chunks_released' => $released,
                        ],
                    ]);

                    $usage = StorageUsage::where('tenant_id', $tenant->id)->first();

                    if ($usage !== null) {
                        $usage->used_bytes = max(0, $usage->used_bytes - $locked->stored_bytes);
                        $usage->snapshot_count = max(0, $usage->snapshot_count - 1);
                        $usage->chunk_count = max(0, $usage->chunk_count - $released);
                        $usage->computed_at = now();
                        $usage->save();
                    }

                    $expired[] = ['snapshot_id' => $locked->id, 'uuid' => $locked->uuid];
                });
            }
        }

        return $expired;
    }

    /**
     * Releases the snapshot's chunk references so GC can eventually collect
     * orphaned blobs after the configured grace period. Legal holds are
     * filtered out before this method is reached.
     */
    private function releaseChunkReferences(BackupSnapshot $snapshot): int
    {
        $released = 0;

        foreach ($snapshot->chunkLinks()->get() as $link) {
            /** @var StorageChunk|null $chunk */
            $chunk = StorageChunk::where('id', $link->chunk_id)->lockForUpdate()->first();

            if ($chunk !== null) {
                $remaining = max(0, $chunk->ref_count - 1);

                if ($remaining === 0) {
                    $chunk->forceFill([
                        'ref_count' => 0,
                        'state' => ChunkState::Unreferenced,
                    ])->save();
                    $released++;
                } else {
                    $chunk->forceFill(['ref_count' => $remaining])->save();
                }
            }

            $link->delete();
        }

        return $released;
    }

    /**
     * @param  Collection<int, BackupSnapshot>  $snapshots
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
