<?php

namespace App\Modules\Folders\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FolderConfigResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'path' => $this->path,
            'device_uuid' => $this->whenLoaded('device', fn () => $this->device->uuid),
            'mode' => $this->mode,
            'include_rules' => $this->include_rules,
            'exclude_rules' => $this->exclude_rules,
            'extension_filters' => $this->extension_filters,
            'conflict_policy' => $this->conflict_policy,
            'enabled' => $this->enabled,
            'cron_expression' => $this->cron_expression,
            'timezone' => $this->timezone,
            'next_run_at' => $this->next_run_at,
            'last_run_at' => $this->last_run_at,
        ];
    }
}
