<?php

namespace App\Modules\Tally\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TallyRestoreResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'snapshot_uuid' => $this->whenLoaded('snapshot', fn () => $this->snapshot->uuid),
            'mode' => $this->mode,
            'target_path' => $this->target_path,
            'source_path' => $this->source_path,
            'file_ids' => $this->file_ids_json,
            'tally_closed_attested' => $this->tally_closed_attested,
            'original_preserved' => $this->original_preserved,
            'status' => $this->status,
            'verification_result' => $this->verification_result,
            'completed_at' => $this->completed_at,
            'restored_files' => $this->restored_files,
        ];
    }
}
