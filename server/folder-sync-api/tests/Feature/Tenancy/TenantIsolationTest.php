<?php

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Tenancy\Context\TenantContext;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_cannot_access_another_tenants_resources(): void
    {
        [$userA, $tenantA] = $this->userWithTenant();
        [, $tenantB] = $this->userWithTenant();

        $this->actingAs($userA)->getJson("/api/v1/tenants/{$tenantB->uuid}")->assertForbidden();
        $this->actingAs($userA)->patchJson("/api/v1/tenants/{$tenantB->uuid}", ['name' => 'Hijacked'])->assertForbidden();
        $this->actingAs($userA)->getJson("/api/v1/tenants/{$tenantB->uuid}/members")->assertForbidden();
        $this->actingAs($userA)->getJson("/api/v1/tenants/{$tenantB->uuid}/invitations")->assertForbidden();

        $this->actingAs($userA)->getJson("/api/v1/tenants/{$tenantA->uuid}")->assertOk();
    }

    public function test_the_tenant_global_scope_filters_records(): void
    {
        [$userA, $tenantA] = $this->userWithTenant();
        [$userB, $tenantB] = $this->userWithTenant();

        $context = app(TenantContext::class);
        $context->set($tenantA);

        $this->assertSame(1, TenantMember::count());
        $this->assertSame($userA->id, TenantMember::first()->user_id);

        $this->assertSame(2, TenantMember::withoutGlobalScope('tenant')->count());

        $context->run($tenantB, function () use ($userB): void {
            $this->assertSame(1, TenantMember::count());
            $this->assertSame($userB->id, TenantMember::first()->user_id);
        });

        $this->assertSame($tenantA->id, $context->id());
    }

    /**
     * @return array{0: User, 1: Tenant}
     */
    private function userWithTenant(): array
    {
        $user = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $tenant->members()->create([
            'user_id' => $user->id,
            'role' => TenantRole::Owner,
            'accepted_at' => now(),
        ]);

        return [$user, $tenant];
    }
}
