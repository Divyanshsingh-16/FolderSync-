<?php

namespace App\Modules\Storage\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BackupJobResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'status' => $this->status,
            'file_count' => $this->file_count,
            'total_bytes' => $this->total_bytes,
            'manifest_sha256' => $this->manifest_sha256,
            'error_code' => $this->error_code,
            'error_message' => $this->error_message,
            'expires_at' => $this->expires_at,
            'completed_at' => $this->completed_at,
            'created_at' => $this->created_at,
            'received_chunks' => $this->when(
                $this->relationLoaded('events'),
                fn () => $this->events->pluck('payload_json.sha256')->filter()->values(),
            ),
        ];
    }
}
