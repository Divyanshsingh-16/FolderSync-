<?php

namespace App\Modules\Storage\Models;

use App\Models\User;
use App\Modules\Devices\Models\Device;
use App\Modules\Storage\Enums\BackupJobStatus;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use App\Support\Models\HasUuid;
use Database\Factories\BackupJobFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BackupJob extends Model
{
    /** @use HasFactory<BackupJobFactory> */
    use BelongsToTenant, HasFactory, HasUuid;

    protected $fillable = [
        'tenant_id',
        'device_id',
        'name',
        'status',
        'idempotency_key',
        'request_fingerprint',
        'total_bytes',
        'file_count',
        'manifest_json',
        'manifest_sha256',
        'error_code',
        'error_message',
        'expires_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => BackupJobStatus::class,
            'manifest_json' => 'array',
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function newFactory(): BackupJobFactory
    {
        return BackupJobFactory::new();
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(BackupSnapshot::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(BackupEvent::class);
    }

    public function tallyCompany(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Tally\Models\TallyCompany::class, 'tally_company_id');
    }
}
