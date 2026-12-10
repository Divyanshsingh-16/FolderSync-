<?php

namespace App\Modules\Storage\Models;

use App\Modules\Storage\Enums\BackupEventType;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Database\Factories\BackupEventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BackupEvent extends Model
{
    /** @use HasFactory<BackupEventFactory> */
    use BelongsToTenant, HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'tenant_id',
        'backup_job_id',
        'backup_snapshot_id',
        'event_type',
        'payload_json',
    ];

    protected function casts(): array
    {
        return [
            'event_type' => BackupEventType::class,
            'payload_json' => 'array',
        ];
    }

    protected static function newFactory(): BackupEventFactory
    {
        return BackupEventFactory::new();
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(BackupJob::class, 'backup_job_id');
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(BackupSnapshot::class, 'backup_snapshot_id');
    }
}
