<?php

namespace Tests\Feature\Devices;

use App\Models\User;
use App\Modules\Billing\Enums\SubscriptionStatus;
use App\Modules\Billing\Services\PlanCatalog;
use App\Modules\Devices\Enums\DeviceStatus;
use App\Modules\Devices\Models\Device;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\ApiTestHelpers;
use Tests\TestCase;

class DeviceRegistrationTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatefulApi();
    }

    public function test_a_desktop_can_register_a_device_and_use_its_scoped_token(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $bootstrapToken = $this->bootstrapToken($user->email, 'password');

        $registered = $this->registerDevice($bootstrapToken);
        $deviceToken = $registered['token'];

        $this->assertSame('active', $registered['device']['status']);
        $this->assertContains('backup:write', $registered['abilities']);
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertDatabaseMissing('personal_access_tokens', ['name' => 'Test PC']);

        $this->withToken($deviceToken)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('active_tenant.uuid', $tenant->uuid);

        $this->withToken($deviceToken)
            ->getJson('/api/v1/devices')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uuid', $registered['device']['uuid'])
            ->assertJsonMissingPath('data.0.machine_fingerprint_hash');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'device.registered',
            'device_id' => Device::where('uuid', $registered['device']['uuid'])->value('id'),
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.token_revoked']);
    }

    public function test_registration_rejects_an_invalid_fingerprint(): void
    {
        [$user] = $this->createCustomer();
        $bootstrapToken = $this->bootstrapToken($user->email, 'password');

        $this->withToken($bootstrapToken)->postJson('/api/v1/devices/register', [
            'device_name' => 'Bad PC',
            'machine_fingerprint_hash' => 'not-a-sha256',
        ])->assertUnprocessable()->assertJsonValidationErrors('machine_fingerprint_hash');

        $this->assertDatabaseCount('devices', 0);
    }

    public function test_duplicate_fingerprint_requires_explicit_reregistration(): void
    {
        [$user] = $this->createCustomer();
        $fingerprint = hash('sha256', Str::uuid()->toString());

        $first = $this->registerDevice($this->bootstrapToken($user->email, 'password', 'First Bootstrap'), [
            'machine_fingerprint_hash' => $fingerprint,
        ]);

        $this->withToken($this->bootstrapToken($user->email, 'password', 'Second Bootstrap'))
            ->postJson('/api/v1/devices/register', [
                'device_name' => 'Office-PC-01',
                'machine_fingerprint_hash' => $fingerprint,
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'device_already_registered');

        $this->assertNotEmpty($this->registerDevice($this->bootstrapToken($user->email, 'password', 'Third Bootstrap'), [
            'machine_fingerprint_hash' => $fingerprint,
            'reregister' => true,
        ])['token']);

        $this->assertSame(DeviceStatus::Revoked, Device::where('uuid', $first['device']['uuid'])->firstOrFail()->status);
        $this->assertSame(1, Device::where('status', DeviceStatus::Active)->count());
    }

    public function test_registration_is_blocked_when_the_plan_device_limit_is_reached(): void
    {
        [$user] = $this->createCustomer();
        $maxDevices = app(PlanCatalog::class)->default()->max_devices;

        for ($index = 0; $index < $maxDevices; $index++) {
            $this->registerDevice($this->bootstrapToken($user->email, 'password', "Bootstrap {$index}"), [
                'device_name' => "PC {$index}",
                'machine_fingerprint_hash' => hash('sha256', Str::uuid()->toString()),
            ]);
        }

        $this->withToken($this->bootstrapToken($user->email, 'password', 'Extra Bootstrap'))
            ->postJson('/api/v1/devices/register', [
                'device_name' => 'Extra PC',
                'machine_fingerprint_hash' => hash('sha256', Str::uuid()->toString()),
            ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'device_limit_reached');

        $this->assertSame($maxDevices, Device::where('status', DeviceStatus::Active)->count());
    }

    public function test_registration_is_blocked_for_an_inactive_subscription(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $tenant->subscription()->firstOrFail()->update(['status' => SubscriptionStatus::Expired]);

        $this->withToken($this->bootstrapToken($user->email, 'password'))
            ->postJson('/api/v1/devices/register', [
                'device_name' => 'Blocked PC',
                'machine_fingerprint_hash' => hash('sha256', Str::uuid()->toString()),
            ])
            ->assertForbidden()
            ->assertJsonPath('code', 'subscription_inactive');

        $this->assertDatabaseCount('devices', 0);
    }

    public function test_registration_rejects_a_fingerprint_registered_to_another_tenant(): void
    {
        [$user] = $this->createCustomer();
        $fingerprint = hash('sha256', Str::uuid()->toString());
        $otherTenant = Tenant::factory()->create();
        $otherTenant->devices()->create([
            'registered_by' => User::factory()->create()->id,
            'name' => 'Other PC',
            'machine_fingerprint_hash' => $fingerprint,
            'status' => DeviceStatus::Active,
        ]);

        $this->withToken($this->bootstrapToken($user->email, 'password'))
            ->postJson('/api/v1/devices/register', [
                'device_name' => 'Conflicting PC',
                'machine_fingerprint_hash' => $fingerprint,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'device_fingerprint_conflict');
    }

    public function test_a_user_with_multiple_tenants_must_select_the_tenant_for_a_device(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $second = Tenant::factory()->create();
        $second->members()->create([
            'user_id' => $user->id,
            'role' => TenantRole::Owner,
            'accepted_at' => now(),
        ]);

        $bootstrapToken = $this->bootstrapToken($user->email, 'password');

        $this->withToken($bootstrapToken)->postJson('/api/v1/devices/register', [
            'device_name' => 'Ambiguous PC',
            'machine_fingerprint_hash' => hash('sha256', Str::uuid()->toString()),
        ])->assertUnprocessable()->assertJsonValidationErrors('tenant_uuid');

        $this->assertNotEmpty($this->registerDevice($bootstrapToken, [
            'tenant_uuid' => $tenant->uuid,
        ])['token']);
    }

    public function test_a_bootstrap_token_cannot_be_reused_for_another_device(): void
    {
        [$user] = $this->createCustomer();
        $bootstrapToken = $this->bootstrapToken($user->email, 'password');
        $this->registerDevice($bootstrapToken);

        $this->withToken($bootstrapToken)->postJson('/api/v1/devices/register', [
            'device_name' => 'Second PC',
            'machine_fingerprint_hash' => hash('sha256', Str::uuid()->toString()),
        ])->assertUnauthorized();
    }

    public function test_a_device_can_heartbeat_and_be_revoked_by_the_owner(): void
    {
        [$user] = $this->createCustomer();
        $registered = $this->registerDevice($this->bootstrapToken($user->email, 'password'));
        $deviceToken = $registered['token'];

        $this->withToken($deviceToken)
            ->postJson('/api/v1/devices/'.$registered['device']['uuid'].'/heartbeat', [
                'client_version' => '1.1.0.0',
            ])
            ->assertOk()
            ->assertJsonPath('data.client_version', '1.1.0.0');

        $this->assertNotNull(Device::where('uuid', $registered['device']['uuid'])->value('last_seen_at'));

        $this->flushHeaders();
        $this->actingAs($user)->deleteJson('/api/v1/devices/'.$registered['device']['uuid'])->assertNoContent();

        $this->assertDatabaseHas('devices', [
            'uuid' => $registered['device']['uuid'],
            'status' => 'revoked',
        ]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'device.revoked',
            'device_id' => Device::where('uuid', $registered['device']['uuid'])->value('id'),
        ]);

        $this->withToken($deviceToken)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
}
