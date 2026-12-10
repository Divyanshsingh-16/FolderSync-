<?php

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantInvitation;
use App\Modules\Tenancy\Notifications\TenantInvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class InvitationTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_can_invite_a_member(): void
    {
        Notification::fake();
        [$owner, $tenant] = $this->ownerWithTenant();

        $this->actingAs($owner)
            ->postJson("/api/v1/tenants/{$tenant->uuid}/invitations", [
                'email' => 'Invitee@Example.com',
                'role' => 'operator',
            ])
            ->assertCreated()
            ->assertJsonPath('data.email', 'invitee@example.com')
            ->assertJsonPath('data.role', 'operator');

        $this->assertDatabaseHas('tenant_invitations', [
            'tenant_id' => $tenant->id,
            'email' => 'invitee@example.com',
            'role' => 'operator',
        ]);

        Notification::assertSentOnDemand(TenantInvitationNotification::class);
    }

    public function test_an_invited_user_can_accept(): void
    {
        $user = User::factory()->create(['email' => 'invitee@example.com']);
        [$owner, $tenant] = $this->ownerWithTenant();
        $invitation = $this->invitation($tenant, 'invitee@example.com', 'token-for-acceptance');

        $this->actingAs($user)
            ->postJson('/api/v1/invitations/token-for-acceptance/accept')
            ->assertOk()
            ->assertJsonPath('tenant.id', $tenant->id)
            ->assertJsonPath('role', 'operator');

        $this->assertDatabaseHas('tenant_members', [
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role' => 'operator',
        ]);
        $this->assertNotNull($invitation->fresh()->accepted_at);
    }

    public function test_an_invitation_cannot_be_accepted_by_a_different_email(): void
    {
        $user = User::factory()->create(['email' => 'someone-else@example.com']);
        [$owner, $tenant] = $this->ownerWithTenant();
        $this->invitation($tenant, 'invitee@example.com', 'token-wrong-email');

        $this->actingAs($user)
            ->postJson('/api/v1/invitations/token-wrong-email/accept')
            ->assertForbidden();
    }

    public function test_an_expired_invitation_is_rejected(): void
    {
        $user = User::factory()->create(['email' => 'invitee@example.com']);
        [$owner, $tenant] = $this->ownerWithTenant();
        $this->invitation($tenant, 'invitee@example.com', 'expired-token', now()->subDay());

        $this->actingAs($user)
            ->postJson('/api/v1/invitations/expired-token/accept')
            ->assertStatus(410);
    }

    public function test_a_member_cannot_be_invited_twice(): void
    {
        [$owner, $tenant] = $this->ownerWithTenant();
        $member = User::factory()->create(['email' => 'member@example.com']);
        $tenant->members()->create([
            'user_id' => $member->id,
            'role' => TenantRole::Viewer,
            'accepted_at' => now(),
        ]);

        $this->actingAs($owner)
            ->postJson("/api/v1/tenants/{$tenant->uuid}/invitations", [
                'email' => 'member@example.com',
                'role' => 'viewer',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    /**
     * @return array{0: User, 1: Tenant}
     */
    private function ownerWithTenant(): array
    {
        $owner = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $tenant->members()->create([
            'user_id' => $owner->id,
            'role' => TenantRole::Owner,
            'accepted_at' => now(),
        ]);

        return [$owner, $tenant];
    }

    private function invitation(Tenant $tenant, string $email, string $plainToken, $expiresAt = null): TenantInvitation
    {
        return $tenant->invitations()->create([
            'email' => $email,
            'role' => TenantRole::Operator,
            'token_hash' => hash('sha256', $plainToken),
            'expires_at' => $expiresAt ?? now()->addDay(),
        ]);
    }
}
