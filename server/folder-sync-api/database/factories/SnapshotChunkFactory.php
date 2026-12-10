<?php

namespace Database\Factories;

use App\Modules\Storage\Models\BackupSnapshot;
use App\Modules\Storage\Models\SnapshotChunk;
use App\Modules\Storage\Models\StorageChunk;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SnapshotChunk>
 */
class SnapshotChunkFactory extends Factory
{
    protected $model = SnapshotChunk::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'snapshot_id' => BackupSnapshot::factory(),
            'chunk_id' => StorageChunk::factory(),
            'plain_size' => fake()->numberBetween(1, 65536),
        ];
    }
}
