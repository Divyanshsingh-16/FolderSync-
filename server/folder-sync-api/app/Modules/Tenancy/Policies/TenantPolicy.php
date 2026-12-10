<?php

namespace App\Modules\Tenancy\Policies;

use App\Models\User;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;

final class TenantPolicy
{
    public function view(User $user, Tenant $tenant): bool
    {
        return $user->membershipFor($tenant) !== null;
    }

    public function update(User $user, Tenant $tenant): bool
    {
        return $user->membershipFor($tenant)?->role->canManageTenant() ?? false;
    }

    public function manageMembers(User $user, Tenant $tenant): bool
    {
        return $user->membershipFor($tenant)?->role->canManageMembers() ?? false;
    }

    public function manageBilling(User $user, Tenant $tenant): bool
    {
        return $user->membershipFor($tenant)?->role->canManageBilling() ?? false;
    }

    public function delete(User $user, Tenant $tenant): bool
    {
        return $user->membershipFor($tenant)?->role === TenantRole::Owner;
    }
}
