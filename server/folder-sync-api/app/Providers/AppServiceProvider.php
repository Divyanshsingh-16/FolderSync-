<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\Admin\Console\Commands\AssignStaffRole;
use App\Modules\Admin\Enums\StaffRole;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\Policies\SubscriptionPolicy;
use App\Modules\Devices\Models\Device;
use App\Modules\Devices\Policies\DevicePolicy;
use App\Modules\Tenancy\Context\TenantContext;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Policies\TenantPolicy;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Horizon\Horizon;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TenantContext::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([AssignStaffRole::class]);
        }

        Gate::define('accessAdmin', fn (User $user): bool => $user->staffMembership !== null);
        Gate::define('manageAdmin', fn (User $user): bool => StaffRole::tryFrom(
            (string) $user->staffMembership?->role,
        )?->canManage() ?? false);
        Gate::define('supportAdmin', fn (User $user): bool => StaffRole::tryFrom(
            (string) $user->staffMembership?->role,
        )?->canSupport() ?? false);

        Gate::policy(Tenant::class, TenantPolicy::class);
        Gate::policy(Device::class, DevicePolicy::class);
        Gate::policy(Subscription::class, SubscriptionPolicy::class);

        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(
            (int) config('foldersync.rate_limits.auth'),
        )->by($request->ip()));

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(
            (int) config('foldersync.rate_limits.api'),
        )->by($request->user()?->id ?: $request->ip()));

        Password::defaults(fn () => Password::min(12)->mixedCase()->numbers());

        ResetPassword::createUrlUsing(fn (User $user, string $token) => sprintf(
            '%s/reset-password?token=%s&email=%s',
            rtrim((string) config('app.frontend_url'), '/'),
            $token,
            urlencode($user->getEmailForPasswordReset()),
        ));

        // Horizon exposes failed-job retry/deletion and supervisor controls, so
        // access is limited to privileged staff roles rather than every staff row.
        Horizon::auth(fn (Request $request) => StaffRole::tryFrom(
            (string) $request->user()?->staffMembership?->role,
        )?->canSupport() ?? false);
    }
}
