<?php

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Enums\SubscriptionStatus;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Tenancy\Models\Tenant;

/**
 * Centralized backend enforcement. Desktop and web clients may display plan
 * information, but only these checks decide what the API permits.
 */
final class EntitlementService
{
    public function subscription(Tenant $tenant): ?Subscription
    {
        return $tenant->subscription()->with('plan')->first();
    }

    public function plan(Tenant $tenant): Plan
    {
        $subscription = $this->subscription($tenant);

        return $subscription?->plan ?? app(PlanCatalog::class)->default();
    }

    public function canUseFeature(Tenant $tenant, string $feature): bool
    {
        return (bool) ($this->plan($tenant)->features[$feature] ?? false);
    }

    public function allowsBackups(Tenant $tenant): bool
    {
        $subscription = $this->subscription($tenant);

        return $subscription !== null && $subscription->allowsNewBackups()
            && $this->canUseFeature($tenant, 'backup');
    }

    public function allowsRestores(Tenant $tenant): bool
    {
        $subscription = $this->subscription($tenant);

        if ($subscription === null || ! $this->canUseFeature($tenant, 'restore')) {
            return false;
        }

        return $subscription->status !== SubscriptionStatus::Expired;
    }

    public function maxStorageBytes(Tenant $tenant): int
    {
        return (int) $this->plan($tenant)->storage_bytes;
    }

    public function maxDevices(Tenant $tenant): int
    {
        return (int) $this->plan($tenant)->max_devices;
    }

    public function maxBackupSets(Tenant $tenant): int
    {
        return (int) $this->plan($tenant)->max_backup_sets;
    }

    public function retentionDays(Tenant $tenant): int
    {
        return (int) $this->plan($tenant)->retention_days;
    }

    public function canManageStaff(Tenant $tenant): bool
    {
        return $this->canUseFeature($tenant, 'staff_admin');
    }
}
