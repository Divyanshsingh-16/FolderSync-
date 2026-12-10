<?php

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Auditing\Enums\AuditAction;
use App\Modules\Auditing\Services\AuditLogger;
use App\Modules\Billing\Enums\SubscriptionStatus;
use App\Modules\Billing\Services\PlanCatalog;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Enums\TenantStatus;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CreateTenant
{
    public function __construct(
        private readonly PlanCatalog $catalog,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(User $owner, string $name, ?string $timezone = null): Tenant
    {
        return DB::transaction(function () use ($owner, $name, $timezone): Tenant {
            $tenant = Tenant::create([
                'uuid' => (string) Str::uuid(),
                'name' => $name,
                'slug' => $this->uniqueSlug($name),
                'status' => TenantStatus::Active,
                'timezone' => $timezone ?? config('app.timezone', 'UTC'),
            ]);

            $tenant->members()->create([
                'user_id' => $owner->id,
                'role' => TenantRole::Owner,
                'accepted_at' => now(),
            ]);

            $subscription = $tenant->subscription()->create([
                'uuid' => (string) Str::uuid(),
                'plan_id' => $this->catalog->default()->id,
                'status' => SubscriptionStatus::Trialing,
                'trial_ends_at' => now()->addDays((int) config('foldersync.trial_days')),
            ]);

            $tenant->storageUsage()->create([
                'used_bytes' => 0,
                'snapshot_count' => 0,
                'chunk_count' => 0,
                'computed_at' => now(),
            ]);

            $this->audit->record(AuditAction::TenantCreated, $tenant, ['name' => $tenant->name], $owner);
            $this->audit->record(AuditAction::SubscriptionCreated, $subscription, [
                'plan_code' => $subscription->plan->code,
            ], $owner);

            return $tenant;
        });
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'workspace';
        $slug = $base;
        $suffix = 2;

        while (Tenant::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
