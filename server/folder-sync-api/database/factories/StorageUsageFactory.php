<?php

namespace Database\Factories;

use App\Modules\Billing\Models\StorageUsage;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StorageUsage>
 */
class StorageUsageFactory extends Factory
{
    protected $model = StorageUsage::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'used_bytes' => 0,
            'snapshot_count' => 0,
            'chunk_count' => 0,
            'computed_at' => now(),
        ];
    }
}
