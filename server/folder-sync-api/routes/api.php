<?php

use App\Modules\Admin\Http\Controllers\Api\V1\AdminController;
use App\Modules\Billing\Http\Controllers\Api\V1\BillingController;
use App\Modules\Billing\Http\Controllers\Api\V1\BillingWebhookController;
use App\Modules\Billing\Http\Controllers\Api\V1\PlanController;
use App\Modules\Billing\Http\Controllers\Api\V1\SubscriptionController;
use App\Modules\Devices\Http\Controllers\Api\V1\DeviceController;
use App\Modules\Folders\Http\Controllers\Api\V1\FolderController;
use App\Modules\Identity\Http\Controllers\Api\V1\AuthController;
use App\Modules\Identity\Http\Controllers\Api\V1\EmailVerificationController;
use App\Modules\Identity\Http\Controllers\Api\V1\PasswordResetController;
use App\Modules\Storage\Http\Controllers\Api\V1\BackupJobController;
use App\Modules\Storage\Http\Controllers\Api\V1\SnapshotController;
use App\Modules\Tally\Http\Controllers\Api\V1\BackupScheduleController;
use App\Modules\Tally\Http\Controllers\Api\V1\TallyBackupController;
use App\Modules\Tally\Http\Controllers\Api\V1\TallyCompanyController;
use App\Modules\Tally\Http\Controllers\Api\V1\TallyRestoreController;
use App\Modules\Tenancy\Http\Controllers\Api\V1\AcceptInvitationController;
use App\Modules\Tenancy\Http\Controllers\Api\V1\TenantController;
use App\Modules\Tenancy\Http\Controllers\Api\V1\TenantInvitationController;
use App\Modules\Tenancy\Http\Controllers\Api\V1\TenantMemberController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:auth');
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:auth');
    Route::post('auth/token', [AuthController::class, 'token'])->middleware('throttle:auth');
    Route::post('auth/forgot-password', [PasswordResetController::class, 'send'])->middleware('throttle:auth');
    Route::post('auth/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:auth');

    // Provider-signed webhooks are public; verification happens in the controller.
    Route::post('billing/webhooks/{provider}', BillingWebhookController::class);

    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::patch('auth/me', [AuthController::class, 'updateProfile']);
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::delete('auth/tokens/current', [AuthController::class, 'revokeCurrentToken']);

        Route::get('auth/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
            ->middleware(['signed', 'throttle:6,1'])
            ->name('verification.verify');
        Route::post('auth/email/verification-notification', [EmailVerificationController::class, 'send'])
            ->middleware('throttle:6,1');

        Route::post('invitations/{token}/accept', AcceptInvitationController::class);

        Route::post('tenants', [TenantController::class, 'store']);
        Route::get('plans', [PlanController::class, 'index']);
        Route::get('subscription', [SubscriptionController::class, 'show']);
        Route::post('billing/checkout', [BillingController::class, 'checkout']);
        Route::post('billing/cancel', [BillingController::class, 'cancel']);
        Route::post('billing/resume', [BillingController::class, 'resume']);
        Route::get('billing/payments', [BillingController::class, 'payments']);
        Route::get('billing/events', [BillingController::class, 'events']);

        Route::prefix('devices')->group(function () {
            Route::post('register', [DeviceController::class, 'register'])->middleware('throttle:auth');
            Route::get('/', [DeviceController::class, 'index']);
            Route::get('{device:uuid}', [DeviceController::class, 'show']);
            Route::patch('{device:uuid}', [DeviceController::class, 'update']);
            Route::post('{device:uuid}/heartbeat', [DeviceController::class, 'heartbeat']);
            Route::delete('{device:uuid}', [DeviceController::class, 'destroy']);
        });

        Route::prefix('folders')->group(function () {
            Route::get('/', [FolderController::class, 'index']);
            Route::post('/', [FolderController::class, 'store']);
            Route::get('{folder:uuid}', [FolderController::class, 'show']);
            Route::patch('{folder:uuid}', [FolderController::class, 'update']);
            Route::delete('{folder:uuid}', [FolderController::class, 'destroy']);
            Route::post('{folder:uuid}/backups', [FolderController::class, 'backup']);
            Route::get('{folder:uuid}/versions', [FolderController::class, 'versions']);
            Route::post('{folder:uuid}/sync-runs', [FolderController::class, 'startSync']);
            Route::post('{folder:uuid}/sync-runs/{run:uuid}/complete', [FolderController::class, 'completeSync']);
            Route::get('{folder:uuid}/sync-runs', [FolderController::class, 'syncRuns']);
            Route::get('{folder:uuid}/conflicts', [FolderController::class, 'conflicts']);
            Route::post('{folder:uuid}/conflicts/{conflict:uuid}/resolve', [FolderController::class, 'resolveConflict']);
            Route::get('{folder:uuid}/deletions', [FolderController::class, 'deletions']);
        });

        Route::prefix('backup-jobs')->group(function () {
            Route::post('/', [BackupJobController::class, 'store']);
            Route::get('{job:uuid}', [BackupJobController::class, 'show']);
            Route::post('{job:uuid}/chunks/check', [BackupJobController::class, 'checkChunks']);
            Route::put('{job:uuid}/chunks/{sha256}', [BackupJobController::class, 'uploadChunk']);
            Route::post('{job:uuid}/files', [BackupJobController::class, 'uploadWholeFile']);
            Route::post('{job:uuid}/manifest', [BackupJobController::class, 'uploadManifest']);
            Route::post('{job:uuid}/complete', [BackupJobController::class, 'complete']);
        });

        Route::prefix('snapshots')->group(function () {
            Route::get('/', [SnapshotController::class, 'index']);
            Route::get('{snapshot:uuid}', [SnapshotController::class, 'show']);
            Route::get('{snapshot:uuid}/files', [SnapshotController::class, 'files']);
            Route::get('{snapshot:uuid}/files/{file}/download', [SnapshotController::class, 'download'])->whereNumber('file');
            Route::get('{snapshot:uuid}/chunks/{sha256}', [SnapshotController::class, 'chunk']);
        });

        Route::prefix('tally')->group(function () {
            Route::get('companies', [TallyCompanyController::class, 'index']);
            Route::post('companies', [TallyCompanyController::class, 'store']);
            Route::get('companies/{company:uuid}', [TallyCompanyController::class, 'show']);
            Route::delete('companies/{company:uuid}', [TallyCompanyController::class, 'destroy']);

            Route::get('companies/{company:uuid}/schedules', [BackupScheduleController::class, 'index']);
            Route::post('companies/{company:uuid}/schedules', [BackupScheduleController::class, 'store']);
            Route::patch('companies/{company:uuid}/schedules/{schedule:uuid}', [BackupScheduleController::class, 'update']);

            Route::post('companies/{company:uuid}/backups', [TallyBackupController::class, 'start']);
            Route::get('companies/{company:uuid}/backups', [TallyBackupController::class, 'history']);

            Route::get('restores', [TallyRestoreController::class, 'index']);
            Route::post('restores', [TallyRestoreController::class, 'store']);
            Route::get('restores/{restore:uuid}', [TallyRestoreController::class, 'show']);
            Route::post('restores/{restore:uuid}/begin', [TallyRestoreController::class, 'begin']);
            Route::post('restores/{restore:uuid}/complete', [TallyRestoreController::class, 'complete']);
            Route::post('restores/{restore:uuid}/fail', [TallyRestoreController::class, 'fail']);
            Route::post('restores/{restore:uuid}/download-tokens', [TallyRestoreController::class, 'issueDownloadToken']);
            Route::get('restores/{restore:uuid}/download', [TallyRestoreController::class, 'download']);
        });

        Route::get('devices/{device:uuid}/pending-jobs', [TallyBackupController::class, 'pending']);

        Route::prefix('admin')->middleware('staff')->group(function () {
            Route::get('me', [AdminController::class, 'me']);
            Route::get('customers', [AdminController::class, 'customers']);
            Route::get('customers/{tenant:uuid}', [AdminController::class, 'customer']);
            Route::post('customers/{tenant:uuid}/suspend', [AdminController::class, 'suspend']);
            Route::post('customers/{tenant:uuid}/reactivate', [AdminController::class, 'reactivate']);
            Route::get('subscriptions', [AdminController::class, 'subscriptions']);
            Route::get('plans', [AdminController::class, 'plans']);
            Route::patch('plans/{plan}', [AdminController::class, 'updatePlan']);
            Route::get('devices', [AdminController::class, 'devices']);
            Route::get('storage', [AdminController::class, 'storage']);
            Route::get('system/disk', [AdminController::class, 'disk']);
            Route::get('system/replication', [AdminController::class, 'replication']);
            Route::get('jobs/failed/{type}', [AdminController::class, 'failedJobs']);
            Route::get('audit-logs', [AdminController::class, 'auditLogs']);
            Route::get('retention-policies', [AdminController::class, 'retentionPolicies']);
            Route::patch('retention-policies/{policy}', [AdminController::class, 'updateRetentionPolicy']);
            Route::get('payment-statistics', [AdminController::class, 'paymentStatistics']);
        });

        Route::prefix('tenants/{tenant:uuid}')->middleware('tenant')->group(function () {
            Route::get('/', [TenantController::class, 'show']);
            Route::patch('/', [TenantController::class, 'update']);
            Route::get('subscription', [SubscriptionController::class, 'showForTenant']);

            Route::get('members', [TenantMemberController::class, 'index']);
            Route::patch('members/{member}', [TenantMemberController::class, 'update']);
            Route::delete('members/{member}', [TenantMemberController::class, 'destroy']);

            Route::get('invitations', [TenantInvitationController::class, 'index']);
            Route::post('invitations', [TenantInvitationController::class, 'store']);
            Route::delete('invitations/{invitation}', [TenantInvitationController::class, 'destroy']);
        });
    });
});
