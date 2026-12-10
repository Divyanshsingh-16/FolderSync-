<?php

namespace App\Modules\Tally\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TallyCompanyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'device_uuid' => $this->whenLoaded('device', fn () => $this->device->uuid),
            'tally_version' => $this->tally_version,
            'preferred_capture_method' => $this->preferred_capture_method,
            'status' => $this->status,
            'created_at' => $this->created_at,
            'warnings' => [
                'VSS without proven Tally writer participation is crash-consistent, not application-consistent.',
                'A native export method is available only after version-specific verification.',
            ],
        ];
    }
}
