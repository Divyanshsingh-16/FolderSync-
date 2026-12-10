<?php

namespace App\Modules\Storage\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BackupSnapshotResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'status' => $this->status,
            'manifest_sha256' => $this->manifest_sha256,
            'total_bytes' => $this->total_bytes,
            'stored_bytes' => $this->stored_bytes,
            'file_count' => $this->file_count,
            'chunk_count' => $this->chunk_count,
            'legal_hold' => $this->legal_hold,
            'expires_at' => $this->expires_at,
            'created_at' => $this->created_at,
        ];
    }
}
