<?php

namespace App\Modules\Tally\Models;

use App\Models\User;
use App\Modules\Devices\Models\Device;
use App\Modules\Storage\Models\BackupSnapshot;
use App\Modules\Tally\Enums\RestoreMode;
use App\Modules\Tally\Enums\RestoreStatus;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use App\Support\Models\HasUuid;
use Database\Factories\TallyRestoreFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TallyRestore extends Model
{
    /** @use HasFactory<TallyRestoreFactory> */
    use BelongsToTenant, HasFactory, HasUuid;

    protected $fillable = [
        'tenant_id',
        'backup_snapshot_id',
        'device_id',
        'requested_by',
        'mode',
        'target_path',
        'source_path',
        'file_ids_json',
        'tally_closed_attested',
        'original_preserved',
        'status',
        'verification_result',
        'error_code',
        'completed_at',
        'restored_files',
    ];

    protected function casts(): array
    {
        return [
            'mode' => RestoreMode::class,
            'status' => RestoreStatus::class,
            'tally_closed_attested' => 'boolean',
            'original_preserved' => 'boolean',
            'file_ids_json' => 'array',
            'completed_at' => 'datetime',
            'restored_files' => 'integer',
        ];
    }

    protected static function newFactory(): TallyRestoreFactory
    {
        return TallyRestoreFactory::new();
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(BackupSnapshot::class, 'backup_snapshot_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
