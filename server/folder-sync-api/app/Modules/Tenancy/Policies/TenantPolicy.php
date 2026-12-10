<?php

namespace App\Modules\Tenancy\Policies;

use App\Models\User;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Laravel\Sanctum\PersonalAccessToken;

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

    /**
     * Backup configuration and runs. Device tokens carry the backup:write
     * ability; session users need a non-viewer tenant role.
     */
    public function operateBackups(User $user, Tenant $tenant): bool
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            return $token->can('backup:write') && $user->membershipFor($tenant) !== null;
        }

        return $user->membershipFor($tenant)?->role->canOperateBackups() ?? false;
    }

    /**
     * Restores expose customer data. Device tokens must explicitly carry
     * restore:read; viewer-role sessions are refused.
     */
    public function restoreData(User $user, Tenant $tenant): bool
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            return $token->can('restore:read') && $user->membershipFor($tenant) !== null;
        }

        return $user->membershipFor($tenant)?->role->canOperateBackups() ?? false;
    }
}
