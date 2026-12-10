<?php

namespace App\Modules\Tally\Jobs;

use App\Modules\Tally\Services\RetentionService;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class ApplyRetention implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly int $tenantId) {}

    public function uniqueId(): string
    {
        return 'apply-retention-'.$this->tenantId;
    }

    public function handle(RetentionService $retention): void
    {
        $tenant = Tenant::find($this->tenantId);

        if ($tenant !== null) {
            $retention->apply($tenant);
        }
    }
}
