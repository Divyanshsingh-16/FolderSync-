<?php

namespace App\Modules\Admin\Services;

use App\Modules\Auditing\Enums\AuditAction;
use App\Modules\Auditing\Models\AuditLog;
use App\Modules\Auditing\Services\AuditLogger;
use App\Modules\Billing\Enums\PaymentStatus;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Devices\Models\Device;
use App\Modules\Storage\Enums\BackupSnapshotStatus;
use App\Modules\Storage\Models\BackupJob;
use App\Modules\Storage\Models\BackupSnapshot;
use App\Modules\Storage\Models\StorageChunk;
use App\Modules\Storage\Models\StorageObject;
use App\Modules\Tally\Models\RetentionPolicy;
use App\Modules\Tally\Models\TallyRestore;
use App\Modules\Tenancy\Enums\TenantStatus;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class AdminService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function customers(array $filters): LengthAwarePaginator
    {
        $query = Tenant::query()->with(['subscription.plan', 'storageUsage']);

        if (isset($filters['q']) && $filters['q'] !== '') {
            $term = '%'.$filters['q'].'%';
            $query->where(function ($query) use ($term): void {
                $query->where('name', 'like', $term)
                    ->orWhere('slug', 'like', $term)
                    ->orWhereHas('users', fn ($users) => $users->where('email', 'like', $term));
            });
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['plan']) && $filters['plan'] !== '') {
            $query->whereHas('subscription', fn ($subscription) => $subscription->whereHas(
                'plan',
                fn ($plan) => $plan->where('code', $filters['plan']),
            ));
        }

        return $query->orderBy('name')->paginate($this->perPage($filters));
    }

    /**
     * Metadata only: no customer file paths or snapshot contents.
     *
     * @return array<string, mixed>
     */
    public function customer(Tenant $tenant): array
    {
        $subscription = $tenant->subscription()->with('plan')->first();

        return [
            'uuid' => $tenant->uuid,
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'status' => $tenant->status->value,
            'timezone' => $tenant->timezone,
            'created_at' => $tenant->created_at,
            'owner' => $tenant->users()->first()?->only(['name', 'email']),
            'subscription' => $subscription === null ? null : [
                'status' => $subscription->status->value,
                'plan' => $subscription->plan->code,
                'current_period_end' => $subscription->current_period_end,
                'grace_until' => $subscription->grace_until,
            ],
            'usage' => $tenant->storageUsage?->only(['used_bytes', 'snapshot_count', 'chunk_count']),
            'devices' => Device::where('tenant_id', $tenant->id)->count(),
            'snapshots' => BackupSnapshot::where('tenant_id', $tenant->id)->count(),
        ];
    }

    public function suspend(Tenant $tenant): void
    {
        $tenant->forceFill(['status' => TenantStatus::Suspended])->save();
        $this->audit->record(AuditAction::AdminCustomerSuspended, $tenant, [], null, $tenant->id);
    }

    public function reactivate(Tenant $tenant): void
    {
        $tenant->forceFill(['status' => TenantStatus::Active])->save();
        $this->audit->record(AuditAction::AdminCustomerReactivated, $tenant, [], null, $tenant->id);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function devices(array $filters): LengthAwarePaginator
    {
        $query = Device::query()->with('tenant');

        if (isset($filters['q']) && $filters['q'] !== '') {
            $term = '%'.$filters['q'].'%';
            $query->where('name', 'like', $term)
                ->orWhereHas('tenant', fn ($tenants) => $tenants->where('name', 'like', $term));
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        return $query->orderByDesc('id')->paginate($this->perPage($filters));
    }

    /**
     * @return array<string, mixed>
     */
    public function storage(): array
    {
        return [
            'used_bytes' => (int) (DB::table('storage_usage')->sum('used_bytes') ?? 0),
            'snapshot_count' => (int) (DB::table('storage_usage')->sum('snapshot_count') ?? 0),
            'chunk_count' => (int) (DB::table('storage_usage')->sum('chunk_count') ?? 0),
            'snapshots_active' => BackupSnapshot::where('status', BackupSnapshotStatus::Active)->count(),
            'snapshots_expired' => BackupSnapshot::where('status', BackupSnapshotStatus::Expired)->count(),
            'chunks_referenced' => StorageChunk::where('ref_count', '>', 0)->count(),
            'chunks_unreferenced' => StorageChunk::where('ref_count', 0)->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function systemDisk(): array
    {
        $path = (string) config('foldersync.storage.primary_path');

        if (! is_dir($path)) {
            $path = dirname($path);
        }

        if (! is_dir($path)) {
            return ['available' => false];
        }

        $free = disk_free_space($path);
        $total = disk_total_space($path);

        return [
            'available' => true,
            'path_kind' => 'private',
            'free_bytes' => $free === false ? null : (int) $free,
            'total_bytes' => $total === false ? null : (int) $total,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function replication(): array
    {
        return [
            'objects' => StorageObject::select('location', 'state', DB::raw('count(*) as total'))
                ->groupBy('location', 'state')->get()->toArray(),
            'replicated_chunks' => StorageChunk::where('state', 'replicated')->count(),
            'chunks_total' => StorageChunk::count(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function failedJobs(string $type, array $filters): LengthAwarePaginator
    {
        $query = $type === 'restore'
            ? TallyRestore::where('status', 'failed')->with('tenant')
            : BackupJob::where('status', 'failed')->with('tenant');

        return $query->orderByDesc('id')->paginate($this->perPage($filters));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function auditLogs(array $filters): LengthAwarePaginator
    {
        $query = AuditLog::query();

        if (isset($filters['action']) && $filters['action'] !== '') {
            $query->where('action', $filters['action']);
        }

        if (isset($filters['tenant_id']) && $filters['tenant_id'] !== '') {
            $query->where('tenant_id', (int) $filters['tenant_id']);
        }

        if (isset($filters['from']) && $filters['from'] !== '') {
            $query->where('created_at', '>=', $filters['from']);
        }

        if (isset($filters['to']) && $filters['to'] !== '') {
            $query->where('created_at', '<=', $filters['to']);
        }

        return $query->orderByDesc('id')->paginate($this->perPage($filters));
    }

    /**
     * @return Collection<int, RetentionPolicy>
     */
    public function retentionPolicies(): Collection
    {
        return RetentionPolicy::with('tenant')->orderBy('tenant_id')->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateRetentionPolicy(RetentionPolicy $policy, array $data): RetentionPolicy
    {
        $policy->update($data);
        $this->audit->record(AuditAction::AdminRetentionUpdated, $policy, $data, null, $policy->tenant_id);

        return $policy->refresh()->load('tenant');
    }

    /**
     * @return array<string, mixed>
     */
    public function paymentStatistics(): array
    {
        $succeeded = Payment::where('status', PaymentStatus::Succeeded);

        return [
            'succeeded_count' => (clone $succeeded)->count(),
            'failed_count' => Payment::where('status', PaymentStatus::Failed)->count(),
            'amount_by_currency' => (clone $succeeded)
                ->select('currency', DB::raw('sum(amount) as total'), DB::raw('count(*) as count'))
                ->groupBy('currency')->get()->toArray(),
            'by_provider' => (clone $succeeded)
                ->select('provider', DB::raw('sum(amount) as total'), DB::raw('count(*) as count'))
                ->groupBy('provider')->get()->toArray(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function subscriptions(array $filters): LengthAwarePaginator
    {
        $query = Subscription::query()->with(['tenant', 'plan']);

        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        return $query->orderByDesc('id')->paginate($this->perPage($filters));
    }

    /**
     * @return Collection<int, Plan>
     */
    public function plans(): Collection
    {
        return Plan::orderBy('sort_order')->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updatePlan(Plan $plan, array $data): Plan
    {
        $plan->update($data);
        $this->audit->record(AuditAction::AdminPlanUpdated, $plan, $data, null, null);

        return $plan->refresh();
    }

    private function perPage(array $filters): int
    {
        $perPage = (int) ($filters['per_page'] ?? 25);

        return max(1, min(100, $perPage));
    }
}
