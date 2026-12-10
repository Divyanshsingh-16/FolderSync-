<?php

namespace App\Modules\Billing\Jobs;

use App\Modules\Billing\Services\BillingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

final class ExpireGracePeriods implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(BillingService $billing): void
    {
        $expired = $billing->expireGracePeriods();

        if ($expired > 0) {
            Log::info('Expired billing grace periods', ['count' => $expired]);
        }
    }
}
