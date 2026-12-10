<?php

namespace App\Modules\Tally\Models;

use App\Modules\Devices\Models\Device;
use App\Modules\Storage\Models\BackupJob;
use App\Modules\Tally\Enums\CaptureMethod;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use App\Support\Models\HasUuid;
use Database\Factories\BackupScheduleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BackupSchedule extends Model
{
    /** @use HasFactory<BackupScheduleFactory> */
    use BelongsToTenant, HasFactory, HasUuid;

    protected $fillable = [
        'tenant_id',
        'tally_company_id',
        'device_id',
        'cron_expression',
        'timezone',
        'capture_method',
        'enabled',
        'next_run_at',
        'last_run_at',
    ];

    protected function casts(): array
    {
        return [
            'capture_method' => CaptureMethod::class,
            'enabled' => 'boolean',
            'next_run_at' => 'datetime',
            'last_run_at' => 'datetime',
        ];
    }

    protected static function newFactory(): BackupScheduleFactory
    {
        return BackupScheduleFactory::new();
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(TallyCompany::class, 'tally_company_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(BackupJob::class);
    }
}
