<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Storage\Models\BackupSnapshot;
use App\Modules\Tally\Enums\RestoreMode;
use App\Modules\Tally\Enums\RestoreStatus;
use App\Modules\Tally\Models\TallyRestore;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<TallyRestore>
 */
class TallyRestoreFactory extends Factory
{
    protected $model = TallyRestore::class;

    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'tenant_id' => Tenant::factory(),
            'backup_snapshot_id' => BackupSnapshot::factory(),
            'requested_by' => User::factory(),
            'mode' => RestoreMode::Alternate,
            'target_path' => 'D:\\Restore\\'.fake()->slug(2),
            'tally_closed_attested' => true,
            'original_preserved' => true,
            'status' => RestoreStatus::Pending,
            'verification_result' => 'pending',
        ];
    }
}
