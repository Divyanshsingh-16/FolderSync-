<?php

namespace Tests\Feature\Billing;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ApiTestHelpers;
use Tests\TestCase;

class PlanTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatefulApi();
    }

    public function test_plans_endpoint_requires_authentication(): void
    {
        $this->getJson('/api/v1/plans')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_authenticated_user_can_list_configured_plans(): void
    {
        $customer = $this->registerCustomer();
        $customer['response']->assertCreated();

        $this->getJson('/api/v1/plans')
            ->assertOk()
            ->assertJsonCount(count(config('foldersync.plans')), 'data')
            ->assertJsonPath('data.0.code', 'starter')
            ->assertJsonPath('data.0.currency', 'INR')
            ->assertJsonStructure(['data' => [[
                'code', 'name', 'storage_bytes', 'max_devices', 'max_backup_sets',
                'retention_days', 'price', 'currency', 'interval', 'features',
            ]]]);
    }
}
