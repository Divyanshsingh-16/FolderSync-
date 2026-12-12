<?php

namespace Tests\Feature\Admin;

use App\Modules\Auditing\Enums\AuditAction;
use App\Modules\Billing\Enums\PaymentStatus;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Plan;
use App\Modules\Storage\Enums\BackupJobStatus;
use App\Modules\Storage\Models\BackupJob;
use App\Modules\Tally\Models\RetentionPolicy;
use App\Modules\Tenancy\Models\StaffMember;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ApiTestHelpers;
use Tests\TestCase;

class AdminPortalTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatefulApi();
    }

    public function test_staff_assign_command_is_registered_and_assigns_a_role(): void
    {
        [$user] = $this->createCustomer();

        $this->artisan('staff:assign', ['email' => $user->email, 'role' => 'admin'])
            ->expectsOutputToContain('Granted admin staff role')
            ->assertSuccessful();

        $this->assertSame('admin', StaffMember::where('user_id', $user->id)->firstOrFail()->role);
    }

    public function test_non_staff_user_is_refused_admin_access(): void
    {
        [$user] = $this->createCustomer();
        $this->actingAs($user);

        $this->getJson('/api/v1/admin/customers')->assertForbidden();
        $this->getJson('/api/v1/admin/me')->assertForbidden();
    }

    public function test_staff_roles_can_read_but_only_admin_can_mutate(): void
    {
        [$user] = $this->createCustomer();
        StaffMember::create(['user_id' => $user->id, 'role' => 'analyst']);
        $this->actingAs($user);

        $this->getJson('/api/v1/admin/me')->assertOk()->assertJsonPath('data.role', 'analyst');
        $this->getJson('/api/v1/admin/customers')->assertOk();

        $tenant = Tenant::firstOrFail();
        $this->postJson('/api/v1/admin/customers/'.$tenant->uuid.'/suspend')->assertForbidden();

        $plan = Plan::firstOrFail();
        $this->patchJson('/api/v1/admin/plans/'.$plan->id, ['name' => 'Changed'])->assertForbidden();
    }

    public function test_admin_can_filter_and_paginate_customers_without_exposing_files(): void
    {
        [$admin] = $this->createCustomer();
        StaffMember::create(['user_id' => $admin->id, 'role' => 'admin']);
        [, $otherTenant] = $this->createCustomer();
        $otherTenant->forceFill(['status' => 'suspended'])->save();
        $this->actingAs($admin);

        $response = $this->getJson('/api/v1/admin/customers?status=suspended&per_page=1')->assertOk();

        $this->assertSame(1, $response->json('total'));
        $this->assertCount(1, $response->json('data'));
        $this->assertArrayNotHasKey('path', $response->json('data.0'));
        $this->assertArrayNotHasKey('data_path', $response->json('data.0'));

        $this->getJson('/api/v1/admin/customers?q='.urlencode($otherTenant->name))->assertOk()
            ->assertJsonPath('data.0.uuid', $otherTenant->uuid);
    }

    public function test_suspend_and_reactivate_are_audited(): void
    {
        [$admin] = $this->createCustomer();
        StaffMember::create(['user_id' => $admin->id, 'role' => 'admin']);
        [, $tenant] = $this->createCustomer();
        $this->actingAs($admin);

        $this->postJson('/api/v1/admin/customers/'.$tenant->uuid.'/suspend')->assertOk()
            ->assertJsonPath('data.status', 'suspended');
        $this->postJson('/api/v1/admin/customers/'.$tenant->uuid.'/reactivate')->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::AdminCustomerSuspended->value,
            'tenant_id' => $tenant->id,
            'actor_id' => $admin->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::AdminCustomerReactivated->value,
            'tenant_id' => $tenant->id,
        ]);
    }

    public function test_admin_can_update_a_plan_and_it_is_audited(): void
    {
        [$admin] = $this->createCustomer();
        StaffMember::create(['user_id' => $admin->id, 'role' => 'admin']);
        $plan = Plan::where('code', 'starter')->firstOrFail();
        $this->actingAs($admin);

        $this->patchJson('/api/v1/admin/plans/'.$plan->id, [
            'name' => 'Starter Revised',
            'storage_bytes' => 1024,
        ])->assertOk()->assertJsonPath('data.name', 'Starter Revised');

        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::AdminPlanUpdated->value]);
    }

    public function test_operational_metrics_use_real_database_values(): void
    {
        [$admin, $tenant] = $this->createCustomer();
        StaffMember::create(['user_id' => $admin->id, 'role' => 'admin']);

        BackupJob::create([
            'tenant_id' => $tenant->id,
            'name' => 'Failed backup',
            'status' => BackupJobStatus::Failed,
            'idempotency_key' => 'admin-failed-job',
            'error_code' => 'chunk_missing',
        ]);

        $subscription = $tenant->subscription()->firstOrFail();
        Payment::create([
            'tenant_id' => $tenant->id,
            'subscription_id' => $subscription->id,
            'provider' => 'razorpay',
            'provider_payment_id' => 'pay_admin_metrics',
            'amount' => 999,
            'currency' => 'INR',
            'status' => PaymentStatus::Succeeded,
            'paid_at' => now(),
        ]);

        $this->actingAs($admin);

        $this->getJson('/api/v1/admin/storage')->assertOk()
            ->assertJsonPath('data.snapshot_count', 0);
        $this->getJson('/api/v1/admin/system/disk')->assertOk()->assertJsonPath('data.available', true);
        $this->getJson('/api/v1/admin/system/replication')->assertOk()->assertJsonPath('data.chunks_total', 0);
        $this->getJson('/api/v1/admin/jobs/failed/backup')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/v1/admin/payment-statistics')->assertOk()
            ->assertJsonPath('data.succeeded_count', 1);
        $this->getJson('/api/v1/admin/audit-logs?action=admin.customer_suspended')->assertOk()
            ->assertJsonPath('total', 0);
    }

    public function test_admin_can_update_retention_policy_within_plan_limit(): void
    {
        [$admin, $tenant] = $this->createCustomer();
        StaffMember::create(['user_id' => $admin->id, 'role' => 'admin']);
        $policy = RetentionPolicy::factory()->create(['tenant_id' => $tenant->id]);
        $this->actingAs($admin);

        $this->patchJson('/api/v1/admin/retention-policies/'.$policy->id, [
            'daily_count' => 3,
            'max_age_days' => 30,
        ])->assertOk()->assertJsonPath('data.daily_count', 3);

        $this->assertSame(3, $policy->fresh()->daily_count);
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::AdminRetentionUpdated->value]);
    }

    public function test_retention_policy_cannot_exceed_plan_retention_days(): void
    {
        [$admin, $tenant] = $this->createCustomer();
        StaffMember::create(['user_id' => $admin->id, 'role' => 'admin']);
        $subscription = $tenant->subscription()->firstOrFail();
        $plan = $subscription->plan()->firstOrFail();
        $plan->update(['retention_days' => 30]);
        $policy = RetentionPolicy::factory()->create(['tenant_id' => $tenant->id]);
        $this->actingAs($admin);

        $this->patchJson('/api/v1/admin/retention-policies/'.$policy->id, ['max_age_days' => 400])
            ->assertStatus(422);
    }

    public function test_customer_detail_exposes_no_backup_contents(): void
    {
        [$admin] = $this->createCustomer();
        StaffMember::create(['user_id' => $admin->id, 'role' => 'support']);
        $tenant = Tenant::firstOrFail();
        $this->actingAs($admin);

        $response = $this->getJson('/api/v1/admin/customers/'.$tenant->uuid)->assertOk();

        $this->assertArrayNotHasKey('manifest_json', $response->json('data'));
        $this->assertArrayNotHasKey('files', $response->json('data'));
        $this->assertArrayNotHasKey('path', $response->json('data'));
    }
}
