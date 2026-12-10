<?php

namespace Database\Factories;

use App\Modules\Storage\Enums\ObjectLocation;
use App\Modules\Storage\Enums\ObjectState;
use App\Modules\Storage\Models\StorageChunk;
use App\Modules\Storage\Models\StorageObject;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StorageObject>
 */
class StorageObjectFactory extends Factory
{
    protected $model = StorageObject::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'chunk_id' => StorageChunk::factory(),
            'location' => ObjectLocation::Primary,
            'path_or_key' => 'blobs/'.fake()->uuid().'.zst',
            'state' => ObjectState::Available,
            'size_bytes' => fake()->numberBetween(1, 65536),
            'checksum' => hash('sha256', fake()->uuid()),
        ];
    }
}
