<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_a_user_can_register_with_a_new_tenant(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Divyansh Sharma',
            'email' => 'divyansh@example.com',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
            'company_name' => 'Acme Traders',
            'timezone' => 'Asia/Kolkata',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.email', 'divyansh@example.com')
            ->assertJsonPath('data.tenants.0.role', 'owner');

        $tenant = Tenant::where('slug', 'acme-traders')->firstOrFail();

        $this->assertDatabaseHas('users', ['email' => 'divyansh@example.com']);
        $this->assertDatabaseHas('tenant_members', [
            'tenant_id' => $tenant->id,
            'role' => 'owner',
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'tenant.created']);
        $this->assertAuthenticated();
    }

    public function test_duplicate_email_registration_is_rejected(): void
    {
        User::factory()->create(['email' => 'existing@example.com']);

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Another User',
            'email' => 'existing@example.com',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
            'company_name' => 'Other Company',
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonValidationErrors('email');
    }

    public function test_slug_collisions_receive_a_suffix(): void
    {
        $payload = [
            'name' => 'First Owner',
            'email' => 'first@example.com',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
            'company_name' => 'Same Name Ltd',
        ];

        $this->postJson('/api/v1/auth/register', $payload)->assertCreated();

        $this->postJson('/api/v1/auth/register', [
            ...$payload,
            'name' => 'Second Owner',
            'email' => 'second@example.com',
        ])->assertCreated();

        $slugs = Tenant::orderBy('id')->pluck('slug');
        $this->assertCount(2, $slugs);
        $this->assertSame('same-name-ltd', $slugs[0]);
        $this->assertSame('same-name-ltd-2', $slugs[1]);
    }

    public function test_weak_passwords_are_rejected(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Weak Password',
            'email' => 'weak@example.com',
            'password' => 'secret',
            'password_confirmation' => 'secret',
            'company_name' => 'Weak Co',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }
}
