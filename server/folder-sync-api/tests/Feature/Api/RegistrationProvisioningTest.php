<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Modules\Billing\Models\StorageUsage;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\Services\PlanCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Support\ApiTestHelpers;
use Tests\TestCase;

class RegistrationProvisioningTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatefulApi();
    }

    public function test_registration_creates_tenant_trial_subscription_and_usage_record(): void
    {
        $result = $this->registerCustomer();
        $result['response']->assertCreated()
            ->assertJsonPath('data.email', $result['email'])
            ->assertJsonPath('data.tenants.0.role', 'owner')
            ->assertJsonMissingPath('data.password');

        $user = User::where('email', $result['email'])->firstOrFail();
        $tenant = $user->tenants()->firstOrFail();
        $subscription = Subscription::where('tenant_id', $tenant->id)->firstOrFail();
        $plan = app(PlanCatalog::class)->default();

        $this->assertTrue(Hash::check($result['password'], $user->password));
        $this->assertSame('trialing', $subscription->status->value);
        $this->assertSame($plan->id, $subscription->plan_id);
        $this->assertNotNull($subscription->trial_ends_at);

        $usage = StorageUsage::where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame(0, $usage->used_bytes);

        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenant->id,
            'action' => 'subscription.created',
        ]);
        $this->assertAuthenticatedAs($user);
    }

    public function test_registration_uses_the_configured_default_plan(): void
    {
        $result = $this->registerCustomer();
        $result['response']->assertCreated();

        $user = User::where('email', $result['email'])->firstOrFail();
        $subscription = $user->tenants()->firstOrFail()->subscription()->firstOrFail();

        $this->assertSame(config('foldersync.default_plan'), $subscription->plan->code);
        $this->assertDatabaseCount('plans', count(config('foldersync.plans')));
    }

    public function test_registration_rejects_a_weak_password_without_creating_a_user(): void
    {
        $result = $this->registerCustomer([
            'password' => 'short',
            'password_confirmation' => 'short',
        ]);

        $result['response']->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonValidationErrors('password');

        $this->assertDatabaseMissing('users', ['email' => $result['email']]);
    }
}
