<?php

namespace App\Modules\Tenancy\Services;

use App\Models\User;
use App\Modules\Devices\Support\CurrentDevice;
use App\Modules\Tenancy\Context\TenantContext;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Gate;

final class ActiveTenantResolver
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly CurrentDevice $currentDevice,
    ) {}

    public function resolve(User $user, ?Tenant $explicit = null): Tenant
    {
        if ($explicit !== null) {
            Gate::authorize('view', $explicit);
            $this->context->set($explicit);

            return $explicit;
        }

        if ($this->context->has()) {
            $tenant = $this->context->require();
            Gate::authorize('view', $tenant);

            return $tenant;
        }

        $sessionTenantId = request()->hasSession() ? request()->session()->get('tenant_id') : null;

        if (is_numeric($sessionTenantId)) {
            $tenant = Tenant::find((int) $sessionTenantId);

            if ($tenant !== null && $user->membershipFor($tenant) !== null) {
                Gate::authorize('view', $tenant);
                $this->context->set($tenant);

                return $tenant;
            }
        }

        $device = $this->currentDevice->forUser($user);

        if ($device !== null && $user->membershipFor($device->tenant) !== null) {
            Gate::authorize('view', $device->tenant);
            $this->context->set($device->tenant);

            return $device->tenant;
        }

        $tenant = $user->tenants()->orderBy('tenant_members.id')->first();

        abort_if($tenant === null, 403, 'The user does not belong to a tenant.');

        Gate::authorize('view', $tenant);
        $this->context->set($tenant);

        return $tenant;
    }
}
