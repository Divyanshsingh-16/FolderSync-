<?php

namespace App\Modules\Devices\Policies;

use App\Models\User;
use App\Modules\Devices\Models\Device;
use App\Modules\Devices\Support\CurrentDevice;
use App\Modules\Tenancy\Enums\TenantRole;
use Laravel\Sanctum\PersonalAccessToken;

final class DevicePolicy
{
    public function __construct(private readonly CurrentDevice $currentDevice) {}

    public function viewAny(User $user): bool
    {
        return $user->tenants()->exists() || $this->currentDevice->forUser($user) !== null;
    }

    public function view(User $user, Device $device): bool
    {
        if ($this->isBearerToken($user)) {
            return $this->isTokenDevice($user, $device);
        }

        $role = $user->membershipFor($device->tenant)?->role;

        return $role !== null && $role !== TenantRole::Viewer;
    }

    public function update(User $user, Device $device): bool
    {
        return $this->canManage($user, $device);
    }

    public function delete(User $user, Device $device): bool
    {
        return $this->canManage($user, $device);
    }

    public function heartbeat(User $user, Device $device): bool
    {
        if ($this->isBearerToken($user)) {
            return $this->isTokenDevice($user, $device);
        }

        return $user->membershipFor($device->tenant)?->role->canOperateBackups() ?? false;
    }

    private function canManage(User $user, Device $device): bool
    {
        if ($this->isBearerToken($user)) {
            return false;
        }

        return $user->membershipFor($device->tenant)?->role->canManageTenant() ?? false;
    }

    private function isBearerToken(User $user): bool
    {
        return $user->currentAccessToken() instanceof PersonalAccessToken;
    }

    private function isTokenDevice(User $user, Device $device): bool
    {
        return $this->currentDevice->deviceIdForUser($user) === $device->id;
    }
}
