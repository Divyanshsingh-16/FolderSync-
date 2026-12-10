<?php

namespace App\Modules\Folders\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FolderDeletionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'relative_path' => $this->relative_path,
            'sha256' => $this->sha256,
            'detected_at' => $this->detected_at,
            'decision' => $this->decision,
        ];
    }
}
