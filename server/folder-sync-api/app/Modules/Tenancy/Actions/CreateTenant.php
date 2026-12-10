<?php

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Enums\TenantStatus;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CreateTenant
{
    public function handle(User $owner, string $name, ?string $timezone = null): Tenant
    {
        return DB::transaction(function () use ($owner, $name, $timezone): Tenant {
            $tenant = Tenant::create([
                'name' => $name,
                'slug' => $this->uniqueSlug($name),
                'status' => TenantStatus::Active,
                'timezone' => $timezone ?? config('app.timezone', 'UTC'),
            ]);

            $tenant->members()->create([
                'user_id' => $owner->id,
                'role' => TenantRole::Owner,
                'accepted_at' => now(),
            ]);

            return $tenant;
        });
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'workspace';
        $slug = $base;
        $suffix = 2;

        while (Tenant::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
