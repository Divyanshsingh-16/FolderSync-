<?php

namespace App\Modules\Folders\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FolderSyncConflictResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'folder_uuid' => $this->whenLoaded('config', fn () => $this->config->uuid),
            'folder_name' => $this->whenLoaded('config', fn () => $this->config->name),
            'folder_path' => $this->whenLoaded('config', fn () => $this->config->path),
            'relative_path' => $this->relative_path,
            'local_sha256' => $this->local_sha256,
            'remote_sha256' => $this->remote_sha256,
            'local_modified_at' => $this->local_modified_at,
            'remote_modified_at' => $this->remote_modified_at,
            'resolution' => $this->resolution,
            'resolved_at' => $this->resolved_at,
            'created_at' => $this->created_at,
        ];
    }
}
