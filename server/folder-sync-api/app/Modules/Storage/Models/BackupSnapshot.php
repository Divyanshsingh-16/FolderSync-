<?php

namespace App\Modules\Storage\Models;

use App\Modules\Storage\Enums\BackupSnapshotStatus;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use App\Support\Models\HasUuid;
use Database\Factories\BackupSnapshotFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BackupSnapshot extends Model
{
    /** @use HasFactory<BackupSnapshotFactory> */
    use BelongsToTenant, HasFactory, HasUuid;

    // The snapshots table records only created_at; snapshots are immutable.
    public const UPDATED_AT = null;

    protected $fillable = [
        'tenant_id',
        'backup_job_id',
        'tally_company_id',
        'parent_snapshot_id',
        'manifest_sha256',
        'manifest_path',
        'manifest_size_bytes',
        'total_bytes',
        'stored_bytes',
        'file_count',
        'chunk_count',
        'status',
        'capture_method',
        'consistency_note',
        'tally_version',
        'legal_hold',
        'expires_at',
        'purged_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => BackupSnapshotStatus::class,
            'legal_hold' => 'boolean',
            'expires_at' => 'datetime',
            'purged_at' => 'datetime',
        ];
    }

    protected static function newFactory(): BackupSnapshotFactory
    {
        return BackupSnapshotFactory::new();
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(BackupJob::class, 'backup_job_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_snapshot_id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(BackupFile::class, 'snapshot_id');
    }

    public function chunkLinks(): HasMany
    {
        return $this->hasMany(SnapshotChunk::class, 'snapshot_id');
    }
}
