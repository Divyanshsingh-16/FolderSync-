<?php

namespace App\Modules\Folders\Models;

use App\Modules\Devices\Models\Device;
use App\Modules\Folders\Enums\ConflictPolicy;
use App\Modules\Folders\Enums\FolderMode;
use App\Modules\Storage\Models\BackupJob;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use App\Support\Models\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FolderConfig extends Model
{
    use BelongsToTenant, HasUuid;

    protected $fillable = [
        'tenant_id',
        'device_id',
        'name',
        'path',
        'mode',
        'include_rules',
        'exclude_rules',
        'extension_filters',
        'conflict_policy',
        'enabled',
        'cron_expression',
        'timezone',
        'next_run_at',
        'last_run_at',
        'last_synced_manifest_json',
    ];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return [
            'path' => 'encrypted',
            'mode' => FolderMode::class,
            'conflict_policy' => ConflictPolicy::class,
            'include_rules' => 'array',
            'exclude_rules' => 'array',
            'extension_filters' => 'array',
            'last_synced_manifest_json' => 'array',
            'enabled' => 'boolean',
            'next_run_at' => 'datetime',
            'last_run_at' => 'datetime',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(BackupJob::class);
    }

    public function syncRuns(): HasMany
    {
        return $this->hasMany(FolderSyncRun::class);
    }

    public function conflicts(): HasMany
    {
        return $this->hasMany(FolderSyncConflict::class);
    }

    public function deletions(): HasMany
    {
        return $this->hasMany(FolderDeletion::class);
    }
}
