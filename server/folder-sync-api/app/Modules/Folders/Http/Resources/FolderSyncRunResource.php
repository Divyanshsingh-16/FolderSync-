<?php

namespace App\Modules\Folders\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FolderSyncRunResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'folder_uuid' => $this->whenLoaded('config', fn () => $this->config->uuid),
            'status' => $this->status,
            'direction' => $this->direction,
            'snapshot_uuid' => $this->snapshot_uuid,
            'plan' => $this->plan_json,
            'uploaded_files' => $this->uploaded_files,
            'downloaded_files' => $this->downloaded_files,
            'conflicts_count' => $this->conflicts_count,
            'deletions_preserved' => $this->deletions_preserved,
            'error_code' => $this->error_code,
            'started_at' => $this->started_at,
            'completed_at' => $this->completed_at,
            'created_at' => $this->created_at,
        ];
    }
}
