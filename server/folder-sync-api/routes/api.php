<?php

use App\Modules\Identity\Http\Controllers\Api\V1\AuthController;
use App\Modules\Identity\Http\Controllers\Api\V1\EmailVerificationController;
use App\Modules\Identity\Http\Controllers\Api\V1\PasswordResetController;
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

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/logout', [AuthController::class, 'logout']);

        Route::get('auth/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
            ->middleware(['signed', 'throttle:6,1'])
            ->name('verification.verify');
        Route::post('auth/email/verification-notification', [EmailVerificationController::class, 'send'])
            ->middleware('throttle:6,1');

        Route::post('invitations/{token}/accept', AcceptInvitationController::class);

        Route::prefix('tenants/{tenant}')->middleware('tenant')->group(function () {
            Route::get('/', [TenantController::class, 'show']);
            Route::patch('/', [TenantController::class, 'update']);

            Route::get('members', [TenantMemberController::class, 'index']);
            Route::patch('members/{member}', [TenantMemberController::class, 'update']);
            Route::delete('members/{member}', [TenantMemberController::class, 'destroy']);

            Route::get('invitations', [TenantInvitationController::class, 'index']);
            Route::post('invitations', [TenantInvitationController::class, 'store']);
            Route::delete('invitations/{invitation}', [TenantInvitationController::class, 'destroy']);
        });
    });
});
