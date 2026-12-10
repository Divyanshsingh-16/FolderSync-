<?php

namespace Database\Factories;

use App\Modules\Storage\Enums\BackupSnapshotStatus;
use App\Modules\Storage\Models\BackupJob;
use App\Modules\Storage\Models\BackupSnapshot;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BackupSnapshot>
 */
class BackupSnapshotFactory extends Factory
{
    protected $model = BackupSnapshot::class;

    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'tenant_id' => Tenant::factory(),
            'backup_job_id' => BackupJob::factory(),
            'manifest_sha256' => hash('sha256', Str::random(32)),
            'manifest_path' => null,
            'status' => BackupSnapshotStatus::Active,
            'legal_hold' => false,
        ];
    }
}
