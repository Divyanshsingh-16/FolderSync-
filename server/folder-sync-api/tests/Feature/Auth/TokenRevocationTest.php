<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ApiTestHelpers;
use Tests\TestCase;

class TokenRevocationTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatefulApi();
    }

    public function test_revoking_the_current_bearer_token_blocks_later_requests(): void
    {
        [$user] = $this->createCustomer();
        $token = $this->bootstrapToken($user->email, 'password');

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();
        $this->withToken($token)->deleteJson('/api/v1/auth/tokens/current')->assertNoContent();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_logout_with_a_bearer_token_deletes_only_the_current_token(): void
    {
        [$user] = $this->createCustomer();
        $firstToken = $this->bootstrapToken($user->email, 'password', 'PC One');
        $secondToken = $user->createToken('Other Client', ['backup:write'])->plainTextToken;

        $this->withToken($firstToken)->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->withToken($firstToken)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->withToken($secondToken)->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_session_logout_invalidates_the_session(): void
    {
        $customer = $this->registerCustomer();
        $customer['response']->assertCreated();

        $this->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
}
