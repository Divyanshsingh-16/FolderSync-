<?php

namespace App\Modules\Tenancy\Http\Controllers\Api\V1;

use App\Modules\Auditing\Enums\AuditAction;
use App\Modules\Auditing\Services\AuditLogger;
use App\Modules\Tenancy\Actions\CreateTenant;
use App\Modules\Tenancy\Http\Requests\UpdateTenantRequest;
use App\Modules\Tenancy\Http\Resources\TenantResource;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class TenantController
{
    public function store(Request $request, CreateTenant $createTenant): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'timezone' => ['sometimes', 'required', 'string', 'timezone'],
        ]);

        $tenant = $createTenant->handle($request->user(), $data['name'], $data['timezone'] ?? null);

        if ($request->hasSession()) {
            $request->session()->put('tenant_id', $tenant->id);
        }

        return (new TenantResource($tenant))->response()->setStatusCode(201);
    }

    public function show(Tenant $tenant): TenantResource
    {
        return new TenantResource($tenant);
    }

    public function update(UpdateTenantRequest $request, Tenant $tenant, AuditLogger $audit): TenantResource
    {
        Gate::authorize('update', $tenant);

        $before = $tenant->only(['name', 'timezone']);
        $tenant->update($request->validated());

        $audit->record(AuditAction::TenantUpdated, $tenant, [
            'before' => $before,
            'after' => $tenant->only(['name', 'timezone']),
        ]);

        return new TenantResource($tenant->refresh());
    }
}
