<?php

namespace App\Modules\Identity\Http\Controllers\Api\V1;

use App\Models\User;
use App\Modules\Auditing\Enums\AuditAction;
use App\Modules\Auditing\Services\AuditLogger;
use App\Modules\Identity\Http\Requests\LoginRequest;
use App\Modules\Identity\Http\Requests\RegisterRequest;
use App\Modules\Identity\Http\Requests\TokenRequest;
use App\Modules\Identity\Http\Requests\UpdateProfileRequest;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Tenancy\Actions\CreateTenant;
use App\Modules\Tenancy\Http\Resources\TenantResource;
use App\Modules\Tenancy\Services\ActiveTenantResolver;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class AuthController
{
    public function register(
        RegisterRequest $request,
        CreateTenant $createTenant,
        AuditLogger $audit,
    ): JsonResponse {
        $this->ensureStatefulRequest($request);
        $data = $request->validated();

        $user = DB::transaction(function () use ($request, $data, $createTenant, $audit): User {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);

            $tenant = $createTenant->handle($user, $data['company_name'], $data['timezone'] ?? null);

            $audit->record(AuditAction::AuthRegistered, $user, [], $user);
            $request->session()->put('tenant_id', $tenant->id);

            return $user;
        });

        event(new Registered($user));

        Auth::login($user);
        $request->session()->regenerate();
        Auth::forgetGuards();

        return (new UserResource($user->load('tenants')))
            ->response()
            ->setStatusCode(201);
    }

    public function login(LoginRequest $request, AuditLogger $audit): UserResource
    {
        $this->ensureStatefulRequest($request);
        $request->authenticate();
        $request->session()->regenerate();
        Auth::forgetGuards();

        $user = $request->user();
        $audit->record(AuditAction::AuthLoggedIn, $user, ['client' => 'web'], $user);

        return new UserResource($user->load('tenants'));
    }

    public function token(TokenRequest $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validated();
        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        $user->tokens()
            ->whereJsonContains('abilities', 'device:register')
            ->delete();

        $issued = $user->createToken($data['device_name'], ['device:register']);
        $issued->accessToken->forceFill([
            'expires_at' => now()->addMinutes((int) config('foldersync.bootstrap_token_ttl_minutes')),
        ])->save();

        $audit->record(AuditAction::AuthLoggedIn, $user, [
            'client' => 'desktop',
            'device_name' => $data['device_name'],
        ], $user);

        return response()->json([
            'token' => $issued->plainTextToken,
            'user' => new UserResource($user->load('tenants')),
            'expires_in_seconds' => (int) config('foldersync.bootstrap_token_ttl_minutes') * 60,
        ]);
    }

    public function me(Request $request, ActiveTenantResolver $tenants): JsonResponse
    {
        $user = $request->user()->load('tenants');
        $activeTenant = $tenants->resolve($user);

        return response()->json([
            'user' => new UserResource($user),
            'active_tenant' => new TenantResource($activeTenant),
        ]);
    }

    public function updateProfile(UpdateProfileRequest $request, AuditLogger $audit): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $emailChanged = isset($data['email']) && $data['email'] !== $user->email;

        if ($emailChanged) {
            $data['email_verified_at'] = null;
        }

        $user->forceFill($data)->save();

        $audit->record(AuditAction::ProfileUpdated, $user, [
            'email_changed' => $emailChanged,
        ], $user);

        if ($emailChanged) {
            event(new Registered($user));
        }

        return (new UserResource($user->refresh()->load('tenants')))->response()->setStatusCode(200);
    }

    public function logout(Request $request, AuditLogger $audit): Response
    {
        $user = $request->user();
        $isBearer = $request->bearerToken() !== null;

        $audit->record($isBearer ? AuditAction::AuthTokenRevoked : AuditAction::AuthLoggedOut, $user, [], $user);

        if ($isBearer) {
            $request->user()->currentAccessToken()?->delete();
            Auth::forgetGuards();
        } else {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            Auth::forgetGuards();
        }

        return response()->noContent();
    }

    public function revokeCurrentToken(Request $request, AuditLogger $audit): Response
    {
        $token = $request->user()->currentAccessToken();

        abort_if($token === null, 400, 'No bearer token is active for this request.');

        $audit->record(AuditAction::AuthTokenRevoked, $request->user(), [], $request->user());

        $token->delete();
        Auth::forgetGuards();

        return response()->noContent();
    }

    private function ensureStatefulRequest(Request $request): void
    {
        abort_unless(
            $request->hasSession(),
            400,
            'This endpoint requires a stateful browser session. Use /api/v1/auth/token for desktop clients.',
        );
    }
}
