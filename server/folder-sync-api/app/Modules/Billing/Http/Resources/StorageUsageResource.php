<?php

namespace App\Modules\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StorageUsageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'used_bytes' => $this->used_bytes,
            'snapshot_count' => $this->snapshot_count,
            'chunk_count' => $this->chunk_count,
            'computed_at' => $this->computed_at,
        ];
    }
}
