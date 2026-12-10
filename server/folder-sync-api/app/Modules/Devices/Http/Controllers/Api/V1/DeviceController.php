<?php

namespace App\Modules\Devices\Http\Controllers\Api\V1;

use App\Models\User;
use App\Modules\Auditing\Enums\AuditAction;
use App\Modules\Auditing\Services\AuditLogger;
use App\Modules\Devices\Enums\DeviceStatus;
use App\Modules\Devices\Http\Requests\RegisterDeviceRequest;
use App\Modules\Devices\Http\Requests\UpdateDeviceRequest;
use App\Modules\Devices\Http\Resources\DeviceResource;
use App\Modules\Devices\Models\Device;
use App\Modules\Devices\Support\CurrentDevice;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Services\ActiveTenantResolver;
use App\Support\Http\ProblemDetails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class DeviceController
{
    private const DEVICE_ABILITIES = [
        'backup:write',
        'restore:read',
        'device:heartbeat',
        'device:read',
    ];

    public function __construct(
        private readonly ActiveTenantResolver $tenants,
        private readonly CurrentDevice $currentDevice,
    ) {}

    public function register(
        RegisterDeviceRequest $request,
        AuditLogger $audit,
    ): JsonResponse {
        $user = $request->user();
        $tenant = $this->resolveRegistrationTenant($request, $user);
        $this->tenants->resolve($user, $tenant);
        $subscription = $tenant->subscription()->with('plan')->firstOrFail();

        if (! $subscription->allowsNewBackups()) {
            $audit->record(AuditAction::DeviceRegistrationRejected, $tenant, ['reason' => 'subscription_inactive'], $user);

            return ProblemDetails::make(
                $request, 403, 'subscription_inactive', 'Subscription inactive',
                'The subscription does not allow new device registrations.',
            );
        }

        $activeDevices = Device::where('tenant_id', $tenant->id)
            ->where('status', DeviceStatus::Active)
            ->count();

        if ($activeDevices >= $subscription->plan->max_devices) {
            $audit->record(AuditAction::DeviceRegistrationRejected, $tenant, ['reason' => 'device_limit_reached'], $user);

            return ProblemDetails::make(
                $request, 422, 'device_limit_reached', 'Device limit reached',
                'The current plan does not allow another active device.',
            );
        }

        $fingerprint = $request->validated('machine_fingerprint_hash');
        $existing = Device::where('tenant_id', $tenant->id)
            ->where('machine_fingerprint_hash', $fingerprint)
            ->where('status', DeviceStatus::Active)
            ->first();

        if ($existing !== null) {
            if (! $request->boolean('reregister')) {
                return ProblemDetails::make(
                    $request, 409, 'device_already_registered', 'Device already registered',
                    'This machine is already registered. Re-register to replace its credential.',
                );
            }

            $existing->revoke();
        }

        $conflict = Device::withoutGlobalScope('tenant')
            ->where('machine_fingerprint_hash', $fingerprint)
            ->where('status', DeviceStatus::Active)
            ->where('tenant_id', '!=', $tenant->id)
            ->exists();

        if ($conflict) {
            $audit->record(AuditAction::DeviceRegistrationRejected, $tenant, ['reason' => 'fingerprint_conflict'], $user);

            return ProblemDetails::make(
                $request, 422, 'device_fingerprint_conflict', 'Device already registered elsewhere',
                'This machine is already registered to another workspace.',
            );
        }

        $bootstrapToken = $user->currentAccessToken();
        $data = $request->validated();

        [$device, $plainToken] = DB::transaction(function () use ($user, $tenant, $data, $bootstrapToken): array {
            $device = $tenant->devices()->create([
                'registered_by' => $user->id,
                'name' => $data['device_name'],
                'os_version' => $data['os_version'] ?? null,
                'client_version' => $data['client_version'] ?? null,
                'machine_fingerprint_hash' => $data['machine_fingerprint_hash'],
                'status' => DeviceStatus::Active,
            ]);

            $issued = $user->createToken($data['device_name'], self::DEVICE_ABILITIES);
            $issued->accessToken->forceFill([
                'device_id' => $device->id,
                'expires_at' => now()->addMinutes((int) config('foldersync.device_token_ttl_minutes')),
            ])->save();

            $bootstrapToken?->delete();

            return [$device, $issued->plainTextToken];
        });

        $audit->record(AuditAction::DeviceRegistered, $device, [
            'client_version' => $data['client_version'] ?? null,
        ], $user, $tenant->id, $device->id);
        $audit->record(AuditAction::AuthTokenRevoked, $user, [
            'reason' => 'bootstrap_token_exchanged',
        ], $user, $tenant->id, $device->id);

        Auth::forgetGuards();

        return response()->json([
            'device' => new DeviceResource($device),
            'token' => $plainToken,
            'abilities' => self::DEVICE_ABILITIES,
            'expires_in_seconds' => (int) config('foldersync.device_token_ttl_minutes') * 60,
        ], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenant = $this->tenants->resolve($user);

        $devices = Device::where('tenant_id', $tenant->id)
            ->where('status', DeviceStatus::Active)
            ->orderBy('id')
            ->get();

        $current = $this->currentDevice->forUser($user);

        if ($current !== null) {
            $devices = $devices->where('id', $current->id)->values();
        }

        return DeviceResource::collection($devices)->response();
    }

    public function show(Request $request, Device $device): DeviceResource
    {
        $this->assertSameTenant($request->user(), $device);
        Gate::authorize('view', $device);

        return new DeviceResource($device);
    }

    public function update(UpdateDeviceRequest $request, Device $device, AuditLogger $audit): DeviceResource
    {
        $this->assertSameTenant($request->user(), $device);
        Gate::authorize('update', $device);

        $device->update(['name' => $request->validated('name')]);

        $audit->record(AuditAction::DeviceRenamed, $device, [], $request->user(), $device->tenant_id, $device->id);

        return new DeviceResource($device->refresh());
    }

    public function heartbeat(Request $request, Device $device, AuditLogger $audit): DeviceResource
    {
        $this->assertSameTenant($request->user(), $device);
        Gate::authorize('heartbeat', $device);

        $validated = $request->validate([
            'os_version' => ['sometimes', 'nullable', 'string', 'max:100'],
            'client_version' => ['sometimes', 'nullable', 'string', 'max:50'],
        ]);

        $device->fill(array_filter($validated, fn ($value) => $value !== null));
        $device->last_seen_at = now();
        $device->save();

        $audit->record(AuditAction::DeviceHeartbeat, $device, [], $request->user(), $device->tenant_id, $device->id);

        return new DeviceResource($device->refresh());
    }

    public function destroy(Request $request, Device $device, AuditLogger $audit): Response
    {
        $this->assertSameTenant($request->user(), $device);
        Gate::authorize('delete', $device);

        $audit->record(AuditAction::DeviceRevoked, $device, [], $request->user(), $device->tenant_id, $device->id);

        $device->revoke();
        Auth::forgetGuards();

        return response()->noContent();
    }

    private function assertSameTenant(User $user, Device $device): void
    {
        $tenant = $this->tenants->resolve($user);

        abort_unless($device->tenant_id === $tenant->id, 404);
    }

    private function resolveRegistrationTenant(RegisterDeviceRequest $request, User $user): Tenant
    {
        $uuid = $request->input('tenant_uuid');

        if ($uuid !== null) {
            $tenant = Tenant::where('uuid', $uuid)->firstOrFail();
            Gate::authorize('view', $tenant);

            $role = $user->membershipFor($tenant)?->role;

            abort_unless($role?->canOperateBackups(), 403, 'Your tenant role cannot register devices.');

            return $tenant;
        }

        $tenants = $user->tenants()->orderBy('tenant_members.id')->get();

        abort_if($tenants->isEmpty(), 403, 'The user does not belong to a tenant.');

        if ($tenants->count() > 1) {
            throw ValidationException::withMessages([
                'tenant_uuid' => 'Select the workspace for this device.',
            ]);
        }

        $tenant = $tenants->first();
        Gate::authorize('view', $tenant);

        return $tenant;
    }
}
