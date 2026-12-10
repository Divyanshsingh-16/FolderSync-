<?php

namespace Database\Factories;

use App\Modules\Storage\Models\BackupFile;
use App\Modules\Storage\Models\BackupSnapshot;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BackupFile>
 */
class BackupFileFactory extends Factory
{
    protected $model = BackupFile::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'snapshot_id' => BackupSnapshot::factory(),
            'path' => 'files/'.fake()->slug(3).'.txt',
            'entry_type' => 'file',
            'size_bytes' => fake()->numberBetween(1, 100000),
            'file_sha256' => hash('sha256', fake()->uuid()),
            'chunk_count' => 1,
            'chunks_json' => [],
        ];
    }
}
