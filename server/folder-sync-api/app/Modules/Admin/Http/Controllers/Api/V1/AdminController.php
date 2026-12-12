<?php

namespace App\Modules\Admin\Http\Controllers\Api\V1;

use App\Modules\Admin\Http\Requests\UpdateRetentionPolicyRequest;
use App\Modules\Admin\Services\AdminService;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Services\EntitlementService;
use App\Modules\Tally\Models\RetentionPolicy;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class AdminController
{
    public function __construct(private readonly AdminService $admin) {}

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => [
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->staffMembership?->role,
        ]]);
    }

    public function customers(Request $request): JsonResponse
    {
        return response()->json($this->admin->customers($request->only(['q', 'status', 'plan', 'per_page'])));
    }

    public function customer(Tenant $tenant): JsonResponse
    {
        return response()->json(['data' => $this->admin->customer($tenant)]);
    }

    public function suspend(Request $request, Tenant $tenant): JsonResponse
    {
        Gate::authorize('manageAdmin');
        $this->admin->suspend($tenant);

        return response()->json(['data' => $this->admin->customer($tenant->refresh())]);
    }

    public function reactivate(Request $request, Tenant $tenant): JsonResponse
    {
        Gate::authorize('manageAdmin');
        $this->admin->reactivate($tenant);

        return response()->json(['data' => $this->admin->customer($tenant->refresh())]);
    }

    public function subscriptions(Request $request): JsonResponse
    {
        return response()->json($this->admin->subscriptions($request->only(['status', 'per_page'])));
    }

    public function plans(): JsonResponse
    {
        return response()->json(['data' => $this->admin->plans()]);
    }

    public function updatePlan(Request $request, Plan $plan): JsonResponse
    {
        Gate::authorize('manageAdmin');
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'storage_bytes' => ['sometimes', 'integer', 'min:1'],
            'max_devices' => ['sometimes', 'integer', 'min:1'],
            'max_backup_sets' => ['sometimes', 'integer', 'min:1'],
            'retention_days' => ['sometimes', 'integer', 'min:1'],
            'active' => ['sometimes', 'boolean'],
            'features' => ['sometimes', 'array'],
        ]);

        return response()->json(['data' => $this->admin->updatePlan($plan, $data)]);
    }

    public function devices(Request $request): JsonResponse
    {
        return response()->json($this->admin->devices($request->only(['q', 'status', 'per_page'])));
    }

    public function storage(): JsonResponse
    {
        return response()->json(['data' => $this->admin->storage()]);
    }

    public function disk(): JsonResponse
    {
        return response()->json(['data' => $this->admin->systemDisk()]);
    }

    public function replication(): JsonResponse
    {
        return response()->json(['data' => $this->admin->replication()]);
    }

    public function failedJobs(Request $request, string $type): JsonResponse
    {
        abort_unless(in_array($type, ['backup', 'restore'], true), 404);

        return response()->json($this->admin->failedJobs($type, $request->only(['per_page'])));
    }

    public function auditLogs(Request $request): JsonResponse
    {
        return response()->json($this->admin->auditLogs(
            $request->only(['action', 'tenant_id', 'from', 'to', 'per_page']),
        ));
    }

    public function retentionPolicies(): JsonResponse
    {
        return response()->json(['data' => $this->admin->retentionPolicies()]);
    }

    public function updateRetentionPolicy(UpdateRetentionPolicyRequest $request, RetentionPolicy $policy): JsonResponse
    {
        Gate::authorize('manageAdmin');
        $planLimit = app(EntitlementService::class)->retentionDays(
            $policy->tenant()->firstOrFail(),
        );
        $data = $request->validated();

        if (isset($data['max_age_days']) && $data['max_age_days'] > $planLimit) {
            abort(422, 'The plan retention limit cannot be exceeded.');
        }

        return response()->json(['data' => $this->admin->updateRetentionPolicy($policy, $data)]);
    }

    public function paymentStatistics(): JsonResponse
    {
        return response()->json(['data' => $this->admin->paymentStatistics()]);
    }
}
