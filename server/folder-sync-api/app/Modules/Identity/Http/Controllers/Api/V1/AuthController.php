<?php

namespace App\Modules\Identity\Http\Controllers\Api\V1;

use App\Models\User;
use App\Modules\Auditing\Enums\AuditAction;
use App\Modules\Auditing\Services\AuditLogger;
use App\Modules\Identity\Http\Requests\LoginRequest;
use App\Modules\Identity\Http\Requests\RegisterRequest;
use App\Modules\Identity\Http\Requests\TokenRequest;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Tenancy\Actions\CreateTenant;
use App\Modules\Tenancy\Http\Resources\TenantResource;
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

        $user = DB::transaction(function () use ($data, $createTenant, $audit): User {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);

            $tenant = $createTenant->handle($user, $data['company_name'], $data['timezone'] ?? null);

            $audit->record(AuditAction::TenantCreated, $tenant, ['name' => $tenant->name], $user);
            $audit->record(AuditAction::AuthRegistered, $user, [], $user);

            return $user;
        });

        event(new Registered($user));

        Auth::login($user);
        $request->session()->regenerate();

        return (new UserResource($user->load('tenants')))
            ->response()
            ->setStatusCode(201);
    }

    public function login(LoginRequest $request, AuditLogger $audit): UserResource
    {
        $this->ensureStatefulRequest($request);
        $request->authenticate();
        $request->session()->regenerate();

        $user = $request->user();
        $audit->record(AuditAction::AuthLoggedIn, $user, [], $user);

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

        $token = $user->createToken($data['device_name'], ['device:register']);

        $audit->record(AuditAction::AuthLoggedIn, $user, ['client' => 'desktop', 'device_name' => $data['device_name']], $user);

        return response()->json([
            'token' => $token->plainTextToken,
            'user' => new UserResource($user->load('tenants')),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('tenants');

        $activeTenant = null;
        if ($request->hasSession() && ($tenantId = $request->session()->get('tenant_id'))) {
            $activeTenant = $user->tenants->firstWhere('id', $tenantId);
        }

        return response()->json([
            'user' => new UserResource($user),
            'active_tenant' => $activeTenant ? new TenantResource($activeTenant) : null,
        ]);
    }

    public function logout(Request $request, AuditLogger $audit): Response
    {
        $user = $request->user();
        $audit->record(AuditAction::AuthLoggedOut, $user, [], $user);

        if ($request->bearerToken()) {
            $request->user()->currentAccessToken()?->delete();
        } else {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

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
