<?php

namespace App\Modules\Folders\Models;

use App\Modules\Folders\Enums\ConflictResolution;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use App\Support\Models\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FolderSyncConflict extends Model
{
    use BelongsToTenant, HasUuid;

    protected $fillable = [
        'tenant_id',
        'folder_config_id',
        'sync_run_id',
        'relative_path',
        'local_sha256',
        'remote_sha256',
        'local_modified_at',
        'remote_modified_at',
        'resolution',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'resolution' => ConflictResolution::class,
            'local_modified_at' => 'datetime',
            'remote_modified_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(FolderSyncRun::class, 'sync_run_id');
    }

    public function config(): BelongsTo
    {
        return $this->belongsTo(FolderConfig::class, 'folder_config_id');
    }
}
