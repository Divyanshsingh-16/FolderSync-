<?php

namespace Database\Factories;

use App\Modules\Devices\Models\Device;
use App\Modules\Tally\Enums\CaptureMethod;
use App\Modules\Tally\Enums\TallyCompanyStatus;
use App\Modules\Tally\Models\TallyCompany;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<TallyCompany>
 */
class TallyCompanyFactory extends Factory
{
    protected $model = TallyCompany::class;

    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'tenant_id' => Tenant::factory(),
            'device_id' => Device::factory(),
            'name' => fake()->company().' Pvt Ltd',
            'data_path' => 'C:\\TallyData\\'.fake()->slug(2),
            'tally_version' => 'TallyPrime 7.0',
            'preferred_capture_method' => CaptureMethod::Vss,
            'status' => TallyCompanyStatus::Active,
            'metadata_json' => [],
        ];
    }
}
