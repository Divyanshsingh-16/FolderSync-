<?php

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberManagementTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private User $admin;

    private TenantMember $viewerMembership;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->owner = $this->addMember(TenantRole::Owner);
        $this->admin = $this->addMember(TenantRole::Admin);
        $this->viewerMembership = $this->tenant->members()->create([
            'user_id' => User::factory()->create()->id,
            'role' => TenantRole::Viewer,
            'accepted_at' => now(),
        ]);
    }

    public function test_an_admin_can_change_a_viewers_role(): void
    {
        $this->actingAs($this->admin)
            ->patchJson("/api/v1/tenants/{$this->tenant->uuid}/members/{$this->viewerMembership->id}", [
                'role' => 'operator',
            ])
            ->assertOk()
            ->assertJsonPath('data.role', 'operator');

        $this->assertDatabaseHas('tenant_members', [
            'id' => $this->viewerMembership->id,
            'role' => 'operator',
        ]);
    }

    public function test_a_viewer_cannot_change_roles(): void
    {
        $viewer = $this->viewerMembership->user;

        $this->actingAs($viewer)
            ->patchJson("/api/v1/tenants/{$this->tenant->uuid}/members/{$this->viewerMembership->id}", [
                'role' => 'operator',
            ])
            ->assertForbidden();
    }

    public function test_the_owner_role_cannot_be_changed(): void
    {
        $ownerMembership = $this->tenant->members()->where('user_id', $this->owner->id)->firstOrFail();

        $this->actingAs($this->admin)
            ->patchJson("/api/v1/tenants/{$this->tenant->uuid}/members/{$ownerMembership->id}", [
                'role' => 'viewer',
            ])
            ->assertUnprocessable();
    }

    public function test_an_admin_cannot_remove_another_admin(): void
    {
        $otherAdmin = $this->addMember(TenantRole::Admin);
        $otherAdminMembership = $this->tenant->members()->where('user_id', $otherAdmin->id)->firstOrFail();

        $this->actingAs($this->admin)
            ->deleteJson("/api/v1/tenants/{$this->tenant->uuid}/members/{$otherAdminMembership->id}")
            ->assertForbidden();
    }

    public function test_an_owner_can_remove_a_member(): void
    {
        $this->actingAs($this->owner)
            ->deleteJson("/api/v1/tenants/{$this->tenant->uuid}/members/{$this->viewerMembership->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('tenant_members', ['id' => $this->viewerMembership->id]);
    }

    private function addMember(TenantRole $role): User
    {
        $user = User::factory()->create();
        $this->tenant->members()->create([
            'user_id' => $user->id,
            'role' => $role,
            'accepted_at' => now(),
        ]);

        return $user;
    }
}
