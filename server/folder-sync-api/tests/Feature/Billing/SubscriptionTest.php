<?php

namespace Tests\Feature\Billing;

use App\Models\User;
use App\Modules\Billing\Enums\SubscriptionStatus;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ApiTestHelpers;
use Tests\TestCase;

class SubscriptionTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatefulApi();
    }

    public function test_customer_can_retrieve_their_subscription_information(): void
    {
        $customer = $this->registerCustomer();
        $customer['response']->assertCreated();

        $this->getJson('/api/v1/subscription')
            ->assertOk()
            ->assertJsonPath('data.status', 'trialing')
            ->assertJsonPath('data.plan.code', 'starter')
            ->assertJsonPath('data.usage.used_bytes', 0)
            ->assertJsonPath('data.allows_new_backups', true);
    }

    public function test_subscription_can_be_retrieved_through_a_tenant_scoped_route(): void
    {
        $customer = $this->registerCustomer();
        $user = User::where('email', $customer['email'])->firstOrFail();
        $tenant = $user->tenants()->firstOrFail();

        $this->getJson('/api/v1/tenants/'.$tenant->uuid.'/subscription')
            ->assertOk()
            ->assertJsonPath('data.plan.code', 'starter')
            ->assertJsonPath('data.status', 'trialing');
    }

    public function test_a_user_cannot_read_another_tenants_subscription(): void
    {
        $customer = $this->registerCustomer();
        $otherTenant = Tenant::factory()->create();

        $this->getJson('/api/v1/tenants/'.$otherTenant->uuid.'/subscription')->assertForbidden();
    }

    public function test_an_expired_subscription_is_readable_but_blocks_new_backups(): void
    {
        $customer = $this->registerCustomer();
        $user = User::where('email', $customer['email'])->firstOrFail();
        $user->tenants()->firstOrFail()->subscription()->firstOrFail()->update([
            'status' => SubscriptionStatus::Expired,
        ]);

        $this->getJson('/api/v1/subscription')
            ->assertOk()
            ->assertJsonPath('data.status', 'expired')
            ->assertJsonPath('data.allows_new_backups', false);
    }

    public function test_subscription_endpoint_requires_authentication(): void
    {
        $this->getJson('/api/v1/subscription')->assertUnauthorized();
    }
}
