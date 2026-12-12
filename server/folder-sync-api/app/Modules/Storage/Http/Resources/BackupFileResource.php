<?php

namespace App\Modules\Storage\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BackupFileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'path' => $this->path,
            'entry_type' => $this->entry_type,
            'size_bytes' => $this->size_bytes,
            'file_sha256' => $this->file_sha256,
            'chunk_count' => $this->chunk_count,
            'chunks' => $this->chunks_json,
        ];
    }
}
