<?php

namespace App\Modules\Tally\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BackupScheduleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'tally_company_uuid' => $this->whenLoaded('company', fn () => $this->company->uuid),
            'device_uuid' => $this->whenLoaded('device', fn () => $this->device->uuid),
            'cron_expression' => $this->cron_expression,
            'timezone' => $this->timezone,
            'capture_method' => $this->capture_method,
            'enabled' => $this->enabled,
            'next_run_at' => $this->next_run_at,
            'last_run_at' => $this->last_run_at,
        ];
    }
}
