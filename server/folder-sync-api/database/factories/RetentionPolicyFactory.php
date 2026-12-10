<?php

namespace Database\Factories;

use App\Modules\Tally\Models\RetentionPolicy;
use App\Modules\Tally\Models\TallyCompany;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RetentionPolicy>
 */
class RetentionPolicyFactory extends Factory
{
    protected $model = RetentionPolicy::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'tally_company_id' => TallyCompany::factory(),
            'daily_count' => 7,
            'weekly_count' => 4,
            'monthly_count' => 12,
            'max_age_days' => 365,
        ];
    }
}
