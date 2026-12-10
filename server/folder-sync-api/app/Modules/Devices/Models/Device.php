<?php

namespace App\Modules\Devices\Models;

use App\Models\User;
use App\Modules\Devices\Enums\DeviceStatus;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use App\Support\Models\HasUuid;
use Database\Factories\DeviceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Sanctum\PersonalAccessToken;

class Device extends Model
{
    /** @use HasFactory<DeviceFactory> */
    use BelongsToTenant, HasFactory, HasUuid;

    protected $fillable = [
        'tenant_id',
        'registered_by',
        'name',
        'os_version',
        'client_version',
        'machine_fingerprint_hash',
        'status',
        'last_seen_at',
        'revoked_at',
    ];

    protected $hidden = [
        'machine_fingerprint_hash',
    ];

    protected function casts(): array
    {
        return [
            'status' => DeviceStatus::class,
            'last_seen_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    protected static function newFactory(): DeviceFactory
    {
        return DeviceFactory::new();
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    public function tokens(): HasMany
    {
        return $this->hasMany(PersonalAccessToken::class);
    }

    public function isActive(): bool
    {
        return $this->status === DeviceStatus::Active;
    }

    public function revoke(): void
    {
        $this->forceFill([
            'status' => DeviceStatus::Revoked,
            'revoked_at' => now(),
        ])->save();

        $this->tokens()->delete();
    }
}
