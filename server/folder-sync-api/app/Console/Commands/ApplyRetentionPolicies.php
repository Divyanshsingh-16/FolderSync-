<?php

namespace App\Console\Commands;

use App\Modules\Tally\Jobs\ApplyRetention;
use App\Modules\Tally\Models\RetentionPolicy;
use Illuminate\Console\Command;

class ApplyRetentionPolicies extends Command
{
    protected $signature = 'storage:apply-retention';

    protected $description = 'Apply configured retention policies without deleting snapshot data';

    public function handle(): int
    {
        $tenantIds = RetentionPolicy::query()->distinct()->pluck('tenant_id');

        foreach ($tenantIds as $tenantId) {
            ApplyRetention::dispatch((int) $tenantId);
        }

        $this->info(sprintf('Queued retention for %d workspace(s).', $tenantIds->count()));

        return self::SUCCESS;
    }
}
