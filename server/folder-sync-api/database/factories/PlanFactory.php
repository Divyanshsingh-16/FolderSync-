<?php

namespace Database\Factories;

use App\Modules\Billing\Enums\PlanInterval;
use App\Modules\Billing\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    protected $model = Plan::class;

    public function definition(): array
    {
        return [
            'code' => 'plan-'.fake()->unique()->slug(2),
            'name' => fake()->unique()->company().' Plan',
            'storage_bytes' => 5 * 1024 * 1024 * 1024,
            'max_devices' => 5,
            'max_backup_sets' => 20,
            'retention_days' => 30,
            'price' => 999.00,
            'currency' => 'INR',
            'interval' => PlanInterval::Monthly,
            'features' => ['backup' => true, 'restore' => true],
            'sort_order' => 1,
            'active' => true,
        ];
    }
}
