<?php

use App\Modules\Billing\Jobs\ExpireGracePeriods;
use App\Modules\Folders\Jobs\RecoverFolderSyncRuns;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('backup:run-due-schedules')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->onOneServer();

Schedule::command('backup:run-due-folders')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->onOneServer();

Schedule::command('storage:apply-retention')
    ->dailyAt('02:00')
    ->withoutOverlapping(60)
    ->onOneServer();

Schedule::command('storage:collect-garbage')
    ->dailyAt('03:00')
    ->withoutOverlapping(60)
    ->onOneServer();

Schedule::job(ExpireGracePeriods::class)
    ->dailyAt('01:30')
    ->withoutOverlapping(30)
    ->onOneServer();

Schedule::job(RecoverFolderSyncRuns::class)
    ->hourly()
    ->withoutOverlapping(30)
    ->onOneServer();
