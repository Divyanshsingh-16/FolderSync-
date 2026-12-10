<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Billing\Enums\SubscriptionStatus;
use App\Modules\Billing\Services\PlanCatalog;
use App\Modules\Devices\Enums\DeviceStatus;
use App\Modules\Devices\Models\Device;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

trait ApiTestHelpers
{
    /**
     * @param  array<string, mixed>  $overrides
     * @return array{response: TestResponse, email: string, password: string}
     */
    protected function registerCustomer(array $overrides = []): array
    {
        $email = $overrides['email'] ?? 'customer-'.Str::lower(Str::random(8)).'@example.com';
        $password = 'StrongPass123';

        $response = $this->postJson('/api/v1/auth/register', array_merge([
            'name' => 'Test Customer',
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $password,
            'company_name' => 'Test Traders',
            'timezone' => 'Asia/Kolkata',
        ], $overrides, ['email' => $email]));

        return [
            'response' => $response,
            'email' => $email,
            'password' => $password,
        ];
    }

    /**
     * Creates a customer directly in the database for tests that exercise bearer tokens.
     * No HTTP session is involved, so Sanctum always resolves the bearer token.
     *
     * @return array{0: User, 1: Tenant}
     */
    protected function createCustomer(): array
    {
        $user = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $tenant->members()->create([
            'user_id' => $user->id,
            'role' => TenantRole::Owner,
            'accepted_at' => now(),
        ]);

        $tenant->subscription()->create([
            'plan_id' => app(PlanCatalog::class)->default()->id,
            'status' => SubscriptionStatus::Trialing,
            'trial_ends_at' => now()->addDays(14),
        ]);
        $tenant->storageUsage()->create(['used_bytes' => 0]);

        return [$user, $tenant];
    }

    protected function createDeviceFor(Tenant $tenant, User $user): Device
    {
        return $tenant->devices()->create([
            'registered_by' => $user->id,
            'name' => 'Accounting PC',
            'machine_fingerprint_hash' => hash('sha256', Str::uuid()->toString()),
            'status' => DeviceStatus::Active,
        ]);
    }

    protected function bootstrapToken(string $email, string $password = 'StrongPass123', string $deviceName = 'Test PC'): string
    {
        $response = $this->postJson('/api/v1/auth/token', [
            'email' => $email,
            'password' => $password,
            'device_name' => $deviceName,
        ])->assertOk();

        Auth::guard('web')->logout();
        Auth::forgetGuards();

        return (string) $response->json('token');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function registerDevice(string $bootstrapToken, array $overrides = []): array
    {
        $response = $this->withToken($bootstrapToken)->postJson('/api/v1/devices/register', array_merge([
            'device_name' => 'Office-PC-01',
            'machine_fingerprint_hash' => hash('sha256', Str::uuid()->toString()),
            'os_version' => 'Windows 11 23H2',
            'client_version' => '1.0.0.0',
        ], $overrides))->assertCreated();

        return $response->json();
    }

    protected function tenantFor(User $user): Tenant
    {
        return $user->tenants()->firstOrFail();
    }

    protected function useStatefulApi(): void
    {
        $this->withHeader('Origin', (string) config('app.frontend_url'));
    }

    protected function clearTestStorage(): void
    {
        $path = (string) config('foldersync.storage.primary_path');

        if (! is_dir($path)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($path);
    }
}
