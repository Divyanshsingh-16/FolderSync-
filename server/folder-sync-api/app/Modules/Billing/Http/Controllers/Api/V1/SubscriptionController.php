<?php

namespace App\Modules\Billing\Http\Controllers\Api\V1;

use App\Modules\Billing\Http\Resources\SubscriptionResource;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Services\ActiveTenantResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class SubscriptionController
{
    public function __construct(private readonly ActiveTenantResolver $tenants) {}

    public function show(Request $request): SubscriptionResource
    {
        $tenant = $this->tenants->resolve($request->user());

        return $this->resourceFor($tenant);
    }

    public function showForTenant(Request $request, Tenant $tenant): SubscriptionResource
    {
        $tenant = $this->tenants->resolve($request->user(), $tenant);

        return $this->resourceFor($tenant);
    }

    private function resourceFor(Tenant $tenant): SubscriptionResource
    {
        $subscription = Subscription::where('tenant_id', $tenant->id)
            ->with(['plan', 'storageUsage'])
            ->firstOrFail();

        Gate::authorize('view', $subscription);

        return new SubscriptionResource($subscription);
    }
}
