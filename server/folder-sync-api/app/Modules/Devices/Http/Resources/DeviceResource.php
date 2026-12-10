<?php

namespace App\Modules\Devices\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DeviceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'os_version' => $this->os_version,
            'client_version' => $this->client_version,
            'status' => $this->status,
            'last_seen_at' => $this->last_seen_at,
            'revoked_at' => $this->revoked_at,
            'created_at' => $this->created_at,
        ];
    }
}
