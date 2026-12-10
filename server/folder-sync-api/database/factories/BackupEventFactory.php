<?php

namespace Database\Factories;

use App\Modules\Storage\Enums\BackupEventType;
use App\Modules\Storage\Models\BackupEvent;
use App\Modules\Storage\Models\BackupJob;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BackupEvent>
 */
class BackupEventFactory extends Factory
{
    protected $model = BackupEvent::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'backup_job_id' => BackupJob::factory(),
            'event_type' => BackupEventType::ChunkReceived,
            'payload_json' => [],
        ];
    }
}
