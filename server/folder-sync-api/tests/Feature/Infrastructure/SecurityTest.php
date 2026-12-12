<?php

namespace Tests\Feature\Infrastructure;

use App\Models\User;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\StaffMember;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApiTestHelpers;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatefulApi();
    }

    public function test_every_api_response_carries_a_request_id(): void
    {
        $response = $this->withHeader('X-Request-Id', 'test-request-fixed')
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        $response->assertHeader('X-Request-Id', 'test-request-fixed')
            ->assertJsonPath('request_id', 'test-request-fixed');
    }

    #[DataProvider('invalidRequestIds')]
    public function test_generates_a_safe_request_id_for_an_invalid_header(string $invalid): void
    {
        $response = $this->withHeader('X-Request-Id', $invalid)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        $requestId = $response->headers->get('X-Request-Id');
        $this->assertNotSame($invalid, $requestId);
        $this->assertMatchesRegularExpression('/^[0-9A-Z]{26}$/', (string) $requestId);
        $response->assertJsonPath('request_id', $requestId);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidRequestIds(): array
    {
        return [
            'symbols' => ['bad$id'],
            'spaces' => ['bad id'],
            'too long' => [str_repeat('a', 65)],
        ];
    }

    public function test_auth_endpoint_rate_limits_repeated_failures(): void
    {
        $email = 'rate-limit-'.Str::lower(Str::random(6)).'@example.com';

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => $email,
                'password' => 'WrongPass123',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => $email,
            'password' => 'WrongPass123',
        ])->assertStatus(429)->assertJsonPath('code', 'too_many_requests');
    }

    public function test_request_log_is_structured_and_does_not_contain_bearer_tokens(): void
    {
        $logPath = storage_path('logs/api.log');
        file_put_contents($logPath, '');

        $token = 'secret-token-must-not-be-logged-'.Str::random(6);

        $this->withHeader('X-Request-Id', 'log-check-123')
            ->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        $contents = (string) file_get_contents($logPath);

        $this->assertStringContainsString('"message":"api.request"', $contents);
        $this->assertStringContainsString('"request_id":"log-check-123"', $contents);
        $this->assertStringNotContainsString($token, $contents);
    }

    public function test_horizon_dashboard_rejects_non_staff_users(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $tenant->members()->create([
            'user_id' => $user->id,
            'role' => TenantRole::Owner,
            'accepted_at' => now(),
        ]);

        $this->actingAs($user)->get('/horizon')->assertForbidden();
    }

    public function test_horizon_dashboard_allows_staff_members(): void
    {
        $staff = User::factory()->create();
        StaffMember::create(['user_id' => $staff->id, 'role' => 'support']);

        $this->actingAs($staff)->get('/horizon')->assertOk();
    }

    public function test_horizon_dashboard_denies_unauthenticated_visitors(): void
    {
        $this->get('/horizon')->assertForbidden();
    }

    public function test_horizon_dashboard_allows_admin_staff(): void
    {
        $staff = User::factory()->create();
        StaffMember::create(['user_id' => $staff->id, 'role' => 'admin']);

        $this->actingAs($staff)->get('/horizon')->assertOk();
    }

    public function test_horizon_dashboard_rejects_analyst_staff(): void
    {
        $staff = User::factory()->create();
        StaffMember::create(['user_id' => $staff->id, 'role' => 'analyst']);

        $this->actingAs($staff)->get('/horizon')->assertForbidden();
    }

    public function test_horizon_dashboard_rejects_staff_with_an_unknown_role(): void
    {
        $staff = User::factory()->create();
        StaffMember::create(['user_id' => $staff->id, 'role' => 'unknown']);

        $this->actingAs($staff)->get('/horizon')->assertForbidden();
    }
}
