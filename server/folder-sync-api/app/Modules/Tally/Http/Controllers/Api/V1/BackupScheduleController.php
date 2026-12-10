<?php

namespace App\Modules\Tally\Http\Controllers\Api\V1;

use App\Modules\Tally\Http\Requests\StoreBackupScheduleRequest;
use App\Modules\Tally\Http\Resources\BackupScheduleResource;
use App\Modules\Tally\Models\BackupSchedule;
use App\Modules\Tally\Models\TallyCompany;
use App\Modules\Tally\Support\ScheduleCalculator;
use App\Modules\Tenancy\Services\ActiveTenantResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

final class BackupScheduleController
{
    public function __construct(private readonly ActiveTenantResolver $tenants) {}

    public function index(Request $request, string $companyUuid): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        Gate::authorize('operateBackups', $tenant);
        $company = $this->company($tenant->id, $companyUuid);

        return BackupScheduleResource::collection(
            BackupSchedule::where('tenant_id', $tenant->id)
                ->where('tally_company_id', $company->id)
                ->with(['company', 'device'])
                ->orderBy('id')
                ->get()
        )->response();
    }

    public function store(StoreBackupScheduleRequest $request, string $companyUuid): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        Gate::authorize('operateBackups', $tenant);
        $company = $this->company($tenant->id, $companyUuid);
        $data = $request->validated();

        $schedule = BackupSchedule::create([
            'tenant_id' => $tenant->id,
            'tally_company_id' => $company->id,
            'device_id' => $company->device_id,
            'cron_expression' => $data['cron_expression'],
            'timezone' => $data['timezone'],
            'capture_method' => $data['capture_method'],
            'enabled' => $data['enabled'] ?? true,
            'next_run_at' => $this->nextRun($data['cron_expression'], $data['timezone']),
        ]);

        return (new BackupScheduleResource($schedule->load(['company', 'device'])))->response()->setStatusCode(201);
    }

    public function update(Request $request, string $companyUuid, string $scheduleUuid): BackupScheduleResource
    {
        $tenant = $this->tenants->resolve($request->user());
        Gate::authorize('operateBackups', $tenant);
        $company = $this->company($tenant->id, $companyUuid);
        $schedule = BackupSchedule::where('tenant_id', $tenant->id)
            ->where('tally_company_id', $company->id)
            ->where('uuid', $scheduleUuid)
            ->firstOrFail();

        $data = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'capture_method' => ['sometimes', 'string', 'in:vss,strict_closed,verified_native_export,plain_folder'],
        ]);

        $schedule->update($data);

        return new BackupScheduleResource($schedule->refresh()->load(['company', 'device']));
    }

    private function company(int $tenantId, string $uuid): TallyCompany
    {
        return TallyCompany::where('tenant_id', $tenantId)->where('uuid', $uuid)->firstOrFail();
    }

    private function nextRun(string $cron, string $timezone): Carbon
    {
        return ScheduleCalculator::nextRun($cron, $timezone);
    }
}
