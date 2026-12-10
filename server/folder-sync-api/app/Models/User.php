<?php

namespace App\Models;

use App\Modules\Devices\Models\Device;
use App\Modules\Tenancy\Models\StaffMember;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantMember;
use App\Support\Models\HasUuid;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'mfa_secret'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuid, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function registeredDevices(): HasMany
    {
        return $this->hasMany(Device::class, 'registered_by');
    }

    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, 'tenant_members')
            ->withPivot(['role', 'accepted_at'])
            ->withTimestamps();
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(TenantMember::class);
    }

    public function membershipFor(Tenant $tenant): ?TenantMember
    {
        if ($this->relationLoaded('memberships')) {
            return $this->memberships->first(
                fn (TenantMember $membership) => $membership->tenant_id === $tenant->id
            );
        }

        return $this->memberships()->where('tenant_id', $tenant->id)->first();
    }

    public function staffMembership(): HasOne
    {
        return $this->hasOne(StaffMember::class);
    }
}
