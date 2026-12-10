<?php

namespace Database\Factories;

use App\Modules\Devices\Models\Device;
use App\Modules\Tally\Enums\CaptureMethod;
use App\Modules\Tally\Models\BackupSchedule;
use App\Modules\Tally\Models\TallyCompany;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BackupSchedule>
 */
class BackupScheduleFactory extends Factory
{
    protected $model = BackupSchedule::class;

    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'tenant_id' => Tenant::factory(),
            'tally_company_id' => TallyCompany::factory(),
            'device_id' => Device::factory(),
            'cron_expression' => '0 20 * * *',
            'timezone' => 'Asia/Kolkata',
            'capture_method' => CaptureMethod::Vss,
            'enabled' => true,
            'next_run_at' => now()->addDay(),
        ];
    }
}
