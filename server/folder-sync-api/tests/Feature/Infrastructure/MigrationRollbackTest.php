<?php

namespace Tests\Feature\Infrastructure;

use App\Models\User;
use App\Modules\Auditing\Enums\AuditAction;
use App\Modules\Auditing\Models\AuditLog;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Devices\Models\Device;
use App\Modules\Folders\Models\FolderConfig;
use App\Modules\Storage\Models\BackupJob;
use App\Modules\Tally\Models\BackupSchedule;
use App\Modules\Tally\Models\TallyCompany;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MigrationRollbackTest extends TestCase
{
    use DatabaseMigrations;

    public function test_every_migration_can_be_rolled_back(): void
    {
        $this->assertTrue(Schema::hasTable('backup_jobs'));
        $this->assertTrue(Schema::hasColumn('backup_jobs', 'folder_config_id'));
        $this->assertTrue(Schema::hasColumn('payments', 'plan_id'));
        $this->assertTrue(Schema::hasColumn('backup_snapshots', 'tally_company_id'));
    }

    public function test_rollback_handles_foreign_key_referencing_records(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->create();
        $device = Device::factory()->create(['tenant_id' => $tenant->id, 'registered_by' => $user->id]);
        $company = TallyCompany::factory()->create(['tenant_id' => $tenant->id, 'device_id' => $device->id]);
        $schedule = BackupSchedule::factory()->create([
            'tenant_id' => $tenant->id,
            'tally_company_id' => $company->id,
            'device_id' => $device->id,
        ]);
        $folder = FolderConfig::create([
            'tenant_id' => $tenant->id,
            'device_id' => $device->id,
            'name' => 'Accounts',
            'path' => 'C:\\Data\\Accounts',
            'mode' => 'backup',
            'include_rules' => [],
            'exclude_rules' => [],
            'extension_filters' => [],
        ]);
        $plan = Plan::factory()->create();
        $subscription = Subscription::factory()->create(['tenant_id' => $tenant->id, 'plan_id' => $plan->id]);

        BackupJob::factory()->create([
            'tenant_id' => $tenant->id,
            'folder_config_id' => $folder->id,
            'tally_company_id' => $company->id,
            'backup_schedule_id' => $schedule->id,
        ]);
        Payment::factory()->create([
            'tenant_id' => $tenant->id,
            'subscription_id' => $subscription->id,
            'plan_id' => $plan->id,
        ]);
        AuditLog::create([
            'tenant_id' => $tenant->id,
            'device_id' => $device->id,
            'actor_type' => $user::class,
            'actor_id' => $user->id,
            'action' => AuditAction::AuthLoggedIn,
        ]);

        $this->assertDatabaseHas('backup_jobs', ['folder_config_id' => $folder->id]);
        $this->assertDatabaseHas('payments', ['plan_id' => $plan->id]);
        $this->assertDatabaseHas('audit_logs', ['device_id' => $device->id]);
    }
}
