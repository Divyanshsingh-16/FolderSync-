<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ApiTestHelpers;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatefulApi();
    }

    public function test_authenticated_profile_returns_user_and_active_tenant(): void
    {
        $customer = $this->registerCustomer();
        $customer['response']->assertCreated();

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.email', $customer['email'])
            ->assertJsonPath('active_tenant.name', 'Test Traders')
            ->assertJsonMissingPath('user.password');
    }

    public function test_profile_name_can_be_updated_and_is_audited(): void
    {
        $customer = $this->registerCustomer();
        $customer['response']->assertCreated();

        $this->patchJson('/api/v1/auth/me', ['name' => 'Renamed Customer'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed Customer');

        $this->assertDatabaseHas('users', ['email' => $customer['email'], 'name' => 'Renamed Customer']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'profile.updated']);
    }

    public function test_profile_update_rejects_an_email_used_by_another_user(): void
    {
        $customer = $this->registerCustomer();
        $other = User::factory()->create();

        $this->patchJson('/api/v1/auth/me', ['email' => $other->email])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_unauthenticated_profile_request_returns_problem_details(): void
    {
        $response = $this->getJson('/api/v1/auth/me')->assertUnauthorized();

        $response->assertJsonPath('code', 'unauthenticated')
            ->assertJsonStructure(['type', 'title', 'status', 'code', 'request_id']);
    }
}
