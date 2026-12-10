<?php

namespace App\Modules\Tally\Models;

use App\Models\User;
use App\Modules\Devices\Models\Device;
use App\Modules\Storage\Models\BackupJob;
use App\Modules\Tally\Enums\CaptureMethod;
use App\Modules\Tally\Enums\TallyCompanyStatus;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use App\Support\Models\HasUuid;
use Database\Factories\TallyCompanyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TallyCompany extends Model
{
    /** @use HasFactory<TallyCompanyFactory> */
    use BelongsToTenant, HasFactory, HasUuid;

    protected $fillable = [
        'tenant_id',
        'device_id',
        'name',
        'data_path',
        'tally_version',
        'preferred_capture_method',
        'status',
        'metadata_json',
    ];

    protected $hidden = ['data_path'];

    protected function casts(): array
    {
        return [
            'data_path' => 'encrypted',
            'preferred_capture_method' => CaptureMethod::class,
            'status' => TallyCompanyStatus::class,
            'metadata_json' => 'array',
        ];
    }

    protected static function newFactory(): TallyCompanyFactory
    {
        return TallyCompanyFactory::new();
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(BackupSchedule::class);
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(BackupJob::class);
    }

    public function retentionPolicy(): HasOne
    {
        return $this->hasOne(RetentionPolicy::class);
    }
}
