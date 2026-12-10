<?php

namespace App\Modules\Devices\Support;

use App\Models\User;
use App\Modules\Devices\Models\Device;
use Illuminate\Support\Facades\Context;
use Laravel\Sanctum\PersonalAccessToken;

final class CurrentDevice
{
    public function forUser(User $user): ?Device
    {
        $token = $user->currentAccessToken();

        if (! $token instanceof PersonalAccessToken || $token->device_id === null) {
            return null;
        }

        $device = Device::withoutGlobalScope('tenant')->find($token->device_id);

        if ($device !== null) {
            Context::add('device_id', $device->id);
        }

        return $device;
    }

    public function deviceIdForUser(User $user): ?int
    {
        return $this->forUser($user)?->id;
    }
}
