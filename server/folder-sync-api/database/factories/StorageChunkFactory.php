<?php

namespace Database\Factories;

use App\Modules\Storage\Enums\ChunkState;
use App\Modules\Storage\Models\StorageChunk;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StorageChunk>
 */
class StorageChunkFactory extends Factory
{
    protected $model = StorageChunk::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'sha256' => hash('sha256', fake()->unique()->uuid()),
            'plain_size' => fake()->numberBetween(1, 65536),
            'stored_size' => fake()->numberBetween(1, 65536),
            'compression' => 'zstd',
            'state' => ChunkState::Stored,
            'ref_count' => 0,
        ];
    }
}
