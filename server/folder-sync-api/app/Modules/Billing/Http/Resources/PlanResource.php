<?php

namespace App\Modules\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'storage_bytes' => $this->storage_bytes,
            'max_devices' => $this->max_devices,
            'max_backup_sets' => $this->max_backup_sets,
            'retention_days' => $this->retention_days,
            'price' => $this->price,
            'currency' => $this->currency,
            'interval' => $this->interval,
            'features' => $this->features,
        ];
    }
}
