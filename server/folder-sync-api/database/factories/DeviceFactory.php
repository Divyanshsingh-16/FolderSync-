<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Devices\Enums\DeviceStatus;
use App\Modules\Devices\Models\Device;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Device>
 */
class DeviceFactory extends Factory
{
    protected $model = Device::class;

    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'tenant_id' => Tenant::factory(),
            'registered_by' => User::factory(),
            'name' => fake()->unique()->words(2, true),
            'os_version' => 'Windows 11 23H2',
            'client_version' => '1.0.0.0',
            'machine_fingerprint_hash' => hash('sha256', fake()->unique()->uuid()),
            'status' => DeviceStatus::Active,
            'last_seen_at' => null,
            'revoked_at' => null,
        ];
    }

    public function revoked(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => DeviceStatus::Revoked,
            'revoked_at' => now()->subDay(),
        ]);
    }
}
