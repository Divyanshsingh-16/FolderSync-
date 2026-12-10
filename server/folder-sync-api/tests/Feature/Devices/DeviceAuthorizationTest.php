<?php

namespace Tests\Feature\Devices;

use App\Models\User;
use App\Modules\Devices\Enums\DeviceStatus;
use App\Modules\Devices\Models\Device;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\ApiTestHelpers;
use Tests\TestCase;

class DeviceAuthorizationTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatefulApi();
    }

    public function test_a_user_cannot_view_or_revoke_a_device_from_another_tenant(): void
    {
        [$ownerA, $tenantA] = $this->ownerWithTenant();
        [$ownerB] = $this->ownerWithTenant();
        $deviceA = $this->deviceFor($tenantA, $ownerA);

        $this->actingAs($ownerB)->getJson('/api/v1/devices/'.$deviceA->uuid)->assertNotFound();
        $this->actingAs($ownerB)->patchJson('/api/v1/devices/'.$deviceA->uuid, ['name' => 'Hijacked'])->assertNotFound();
        $this->actingAs($ownerB)->deleteJson('/api/v1/devices/'.$deviceA->uuid)->assertNotFound();

        $this->assertSame(DeviceStatus::Active, $deviceA->fresh()->status);
    }

    public function test_a_viewer_cannot_rename_or_revoke_a_device(): void
    {
        [$owner, $tenant] = $this->ownerWithTenant();
        $device = $this->deviceFor($tenant, $owner);
        $viewer = User::factory()->create();
        $tenant->members()->create([
            'user_id' => $viewer->id,
            'role' => TenantRole::Viewer,
            'accepted_at' => now(),
        ]);

        $this->actingAs($viewer)->patchJson('/api/v1/devices/'.$device->uuid, ['name' => 'Hijacked'])->assertForbidden();
        $this->actingAs($viewer)->deleteJson('/api/v1/devices/'.$device->uuid)->assertForbidden();

        $this->assertSame('Office PC', $device->fresh()->name);
        $this->assertSame(DeviceStatus::Active, $device->fresh()->status);
    }

    public function test_a_device_token_cannot_revoke_another_device_of_the_same_tenant(): void
    {
        [$owner, $tenant] = $this->ownerWithTenant();
        $first = $this->deviceFor($tenant, $owner, 'First PC');
        $second = $this->deviceFor($tenant, $owner, 'Second PC');

        $token = $owner->createToken('Device Client', ['device:heartbeat', 'device:read']);
        $token->accessToken->forceFill(['device_id' => $first->id])->save();

        $this->withToken($token->plainTextToken)
            ->deleteJson('/api/v1/devices/'.$second->uuid)
            ->assertForbidden();

        $this->assertSame(DeviceStatus::Active, $second->fresh()->status);
    }

    public function test_a_device_token_can_only_heartbeat_itself(): void
    {
        [$owner, $tenant] = $this->ownerWithTenant();
        $first = $this->deviceFor($tenant, $owner, 'First PC');
        $second = $this->deviceFor($tenant, $owner, 'Second PC');

        $token = $owner->createToken('Device Client', ['device:heartbeat', 'device:read']);
        $token->accessToken->forceFill(['device_id' => $first->id])->save();

        $this->withToken($token->plainTextToken)
            ->postJson('/api/v1/devices/'.$first->uuid.'/heartbeat', ['client_version' => '2.0.0'])
            ->assertOk()
            ->assertJsonPath('data.uuid', $first->uuid);

        $this->withToken($token->plainTextToken)
            ->postJson('/api/v1/devices/'.$second->uuid.'/heartbeat', ['client_version' => '2.0.0'])
            ->assertForbidden();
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

    private function deviceFor(Tenant $tenant, User $owner, string $name = 'Office PC'): Device
    {
        return $tenant->devices()->create([
            'registered_by' => $owner->id,
            'name' => $name,
            'machine_fingerprint_hash' => hash('sha256', Str::uuid()->toString()),
            'status' => DeviceStatus::Active,
        ]);
    }
}
