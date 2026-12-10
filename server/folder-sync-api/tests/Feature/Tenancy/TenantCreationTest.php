<?php

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Billing\Models\StorageUsage;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ApiTestHelpers;
use Tests\TestCase;

class TenantCreationTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatefulApi();
    }

    public function test_an_authenticated_user_can_create_an_additional_tenant(): void
    {
        $customer = $this->registerCustomer();

        $response = $this->postJson('/api/v1/tenants', [
            'name' => 'Second Workspace',
            'timezone' => 'UTC',
        ])->assertCreated()->assertJsonPath('data.name', 'Second Workspace');

        $tenant = Tenant::where('uuid', $response->json('data.uuid'))->firstOrFail();
        $user = User::where('email', $customer['email'])->firstOrFail();

        $this->assertDatabaseHas('tenant_members', [
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role' => TenantRole::Owner->value,
        ]);
        $this->assertDatabaseHas('subscriptions', ['tenant_id' => $tenant->id, 'status' => 'trialing']);
        $this->assertDatabaseHas('storage_usage', ['tenant_id' => $tenant->id, 'used_bytes' => 0]);

        $this->getJson('/api/v1/subscription')
            ->assertOk()
            ->assertJsonPath('data.uuid', Subscription::where('tenant_id', $tenant->id)->value('uuid'));
    }

    public function test_tenant_creation_validates_the_name(): void
    {
        $this->registerCustomer();

        $this->postJson('/api/v1/tenants', ['name' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->assertDatabaseCount('tenants', 1);
    }

    public function test_tenant_creation_requires_authentication(): void
    {
        $this->postJson('/api/v1/tenants', ['name' => 'Unauthorized'])->assertUnauthorized();
    }

    public function test_storage_usage_records_belong_to_the_created_tenant(): void
    {
        $this->registerCustomer();
        $this->postJson('/api/v1/tenants', ['name' => 'Isolated Usage'])->assertCreated();

        $this->assertSame(2, StorageUsage::count());
    }
}
