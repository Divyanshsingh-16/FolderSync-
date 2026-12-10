<?php

namespace App\Modules\Folders\Jobs;

use App\Modules\Folders\Services\FolderSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

final class RecoverFolderSyncRuns implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(FolderSyncService $sync): void
    {
        $recovered = $sync->recoverStaleRuns();

        if ($recovered > 0) {
            Log::info('Recovered interrupted folder sync runs', ['count' => $recovered]);
        }
    }
}
