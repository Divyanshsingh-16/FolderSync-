<?php

namespace App\Modules\Folders\Models;

use App\Modules\Folders\Enums\SyncRunStatus;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use App\Support\Models\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FolderSyncRun extends Model
{
    use BelongsToTenant, HasUuid;

    protected $fillable = [
        'tenant_id',
        'folder_config_id',
        'status',
        'direction',
        'snapshot_uuid',
        'plan_json',
        'uploaded_files',
        'downloaded_files',
        'conflicts_count',
        'deletions_preserved',
        'error_code',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => SyncRunStatus::class,
            'plan_json' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function config(): BelongsTo
    {
        return $this->belongsTo(FolderConfig::class, 'folder_config_id');
    }

    public function conflicts(): HasMany
    {
        return $this->hasMany(FolderSyncConflict::class, 'sync_run_id');
    }
}
