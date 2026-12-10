<?php

namespace Database\Factories;

use App\Modules\Storage\Enums\BackupJobStatus;
use App\Modules\Storage\Models\BackupJob;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BackupJob>
 */
class BackupJobFactory extends Factory
{
    protected $model = BackupJob::class;

    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'tenant_id' => Tenant::factory(),
            'name' => 'Backup '.fake()->numberBetween(1, 9999),
            'status' => BackupJobStatus::Open,
            'idempotency_key' => (string) Str::uuid(),
            'total_bytes' => 0,
            'file_count' => 0,
            'manifest_json' => null,
            'expires_at' => now()->addHours(3),
        ];
    }
}
