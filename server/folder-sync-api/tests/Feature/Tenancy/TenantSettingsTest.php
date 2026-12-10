<?php

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_owner_can_update_tenant_settings(): void
    {
        [$owner, $tenant] = $this->memberWithRole(TenantRole::Owner);

        $this->actingAs($owner)
            ->patchJson("/api/v1/tenants/{$tenant->uuid}", [
                'name' => 'Renamed Traders',
                'timezone' => 'Asia/Kolkata',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed Traders')
            ->assertJsonPath('data.timezone', 'Asia/Kolkata');

        $this->assertDatabaseHas('tenants', [
            'id' => $tenant->id,
            'name' => 'Renamed Traders',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenant->id,
            'action' => 'tenant.updated',
        ]);
    }

    public function test_a_viewer_cannot_update_tenant_settings(): void
    {
        [$viewer, $tenant] = $this->memberWithRole(TenantRole::Viewer);

        $this->actingAs($viewer)
            ->patchJson("/api/v1/tenants/{$tenant->uuid}", ['name' => 'Nope'])
            ->assertForbidden();
    }

    /**
     * @return array{0: User, 1: Tenant}
     */
    private function memberWithRole(TenantRole $role): array
    {
        $user = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $tenant->members()->create([
            'user_id' => $user->id,
            'role' => $role,
            'accepted_at' => now(),
        ]);

        return [$user, $tenant];
    }
}
