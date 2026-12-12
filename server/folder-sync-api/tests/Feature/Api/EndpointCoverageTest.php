<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Modules\Folders\Enums\FolderMode;
use App\Modules\Folders\Enums\SyncRunStatus;
use App\Modules\Folders\Models\FolderConfig;
use App\Modules\Folders\Models\FolderDeletion;
use App\Modules\Folders\Models\FolderSyncConflict;
use App\Modules\Folders\Models\FolderSyncRun;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Support\ApiTestHelpers;
use Tests\TestCase;

class EndpointCoverageTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    private const PUBLIC_ROUTES = [
        'POST api/v1/auth/register',
        'POST api/v1/auth/login',
        'POST api/v1/auth/token',
        'POST api/v1/auth/forgot-password',
        'POST api/v1/auth/reset-password',
        'POST api/v1/billing/webhooks/{provider}',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatefulApi();
    }

    public function test_public_api_routes_are_explicitly_allowlisted(): void
    {
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();

            if (! str_starts_with($uri, 'api/v1/')) {
                continue;
            }

            if (in_array('auth:sanctum', $route->gatherMiddleware(), true)) {
                continue;
            }

            $this->assertContains(
                $route->methods()[0].' '.$uri,
                self::PUBLIC_ROUTES,
                'A new public API route must be added to the explicit allowlist.',
            );
        }
    }

    public function test_every_protected_api_route_requires_authentication(): void
    {
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();

            if (! str_starts_with($uri, 'api/v1/')) {
                continue;
            }

            $method = $route->methods()[0];

            if (in_array($method.' '.$uri, self::PUBLIC_ROUTES, true)) {
                continue;
            }

            $path = preg_replace_callback(
                '/\{([^}?:]+)(?::[^}]+)?\}/',
                static fn (array $matches): string => $matches[1] === 'file' ? '1' : '00000000-0000-4000-8000-000000000000',
                $uri,
            );

            $this->json($method, '/'.$path)->assertUnauthorized();
            $checked++;
        }

        $this->assertGreaterThanOrEqual(80, $checked);
    }

    public function test_folder_sync_read_endpoints_return_only_tenant_scoped_data(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $config = $this->createFolder($tenant);
        $run = FolderSyncRun::create([
            'tenant_id' => $tenant->id,
            'folder_config_id' => $config->id,
            'status' => SyncRunStatus::Running,
            'plan_json' => ['to_upload' => [], 'to_download' => [], 'conflicts' => [], 'deletions' => []],
        ]);
        FolderSyncConflict::create([
            'tenant_id' => $tenant->id,
            'folder_config_id' => $config->id,
            'sync_run_id' => $run->id,
            'relative_path' => 'ledger.dat',
        ]);
        FolderDeletion::create([
            'tenant_id' => $tenant->id,
            'folder_config_id' => $config->id,
            'relative_path' => 'deleted.dat',
            'detected_at' => now(),
        ]);

        $this->actingAs($user)
            ->getJson('/api/v1/folders/'.$config->uuid.'/versions')->assertOk()->assertJsonCount(0, 'data');

        $this->actingAs($user)
            ->getJson('/api/v1/folders/'.$config->uuid.'/sync-runs')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uuid', $run->uuid);

        $this->actingAs($user)
            ->getJson('/api/v1/folders/'.$config->uuid.'/conflicts')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.relative_path', 'ledger.dat');

        $this->actingAs($user)
            ->getJson('/api/v1/folders/'.$config->uuid.'/deletions')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.relative_path', 'deleted.dat');
    }

    public function test_another_tenant_cannot_read_folder_sync_metadata(): void
    {
        [, $tenantA] = $this->createCustomer();
        [, $tenantB] = $this->createCustomer();
        $config = $this->createFolder($tenantA);
        $outsider = User::whereHas('tenants', fn ($query) => $query->where('tenants.id', $tenantB->id))->firstOrFail();

        $this->actingAs($outsider)
            ->getJson('/api/v1/folders/'.$config->uuid.'/sync-runs')->assertNotFound();

        $this->actingAs($outsider)
            ->getJson('/api/v1/folders/'.$config->uuid.'/conflicts')->assertNotFound();

        $this->actingAs($outsider)
            ->getJson('/api/v1/folders/'.$config->uuid.'/deletions')->assertNotFound();

        $this->actingAs($outsider)
            ->getJson('/api/v1/folders/'.$config->uuid.'/versions')->assertNotFound();
    }

    private function createFolder(Tenant $tenant): FolderConfig
    {
        return FolderConfig::create([
            'tenant_id' => $tenant->id,
            'name' => 'Accounts',
            'path' => 'C:\\Data\\Accounts',
            'mode' => FolderMode::Backup,
            'include_rules' => [],
            'exclude_rules' => [],
            'extension_filters' => [],
        ]);
    }
}
