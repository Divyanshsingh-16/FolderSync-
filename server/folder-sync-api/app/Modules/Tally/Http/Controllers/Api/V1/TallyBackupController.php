<?php

namespace App\Modules\Tally\Http\Controllers\Api\V1;

use App\Modules\Devices\Models\Device;
use App\Modules\Storage\Exceptions\StorageException;
use App\Modules\Storage\Http\Resources\BackupJobResource;
use App\Modules\Storage\Models\BackupJob;
use App\Modules\Tally\Http\Requests\StartTallyBackupRequest;
use App\Modules\Tally\Models\TallyCompany;
use App\Modules\Tally\Services\TallyBackupService;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Services\ActiveTenantResolver;
use App\Support\Http\ProblemDetails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class TallyBackupController
{
    public function __construct(
        private readonly ActiveTenantResolver $tenants,
        private readonly TallyBackupService $backups,
    ) {}

    public function start(StartTallyBackupRequest $request, string $companyUuid): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        $this->authorizeBackups($tenant);
        $company = TallyCompany::where('tenant_id', $tenant->id)->where('uuid', $companyUuid)->firstOrFail();
        $data = $request->validated();

        if (isset($data['device_id'])) {
            /** @var Tenant $tenant */
            $device = Device::where('tenant_id', $tenant->id)
                ->where('uuid', $data['device_id'])
                ->first();

            abort_unless($device !== null && $company->device_id === $device->id, 404);
        }

        try {
            $job = $this->backups->start($tenant, $request->user(), $company, $data);
        } catch (StorageException $exception) {
            return ProblemDetails::make(
                $request, $exception->getCode() ?: 422, $exception->errorCode, 'Backup rejected', $exception->getMessage(),
            );
        }

        return (new BackupJobResource($job))->response()->setStatusCode(201);
    }

    public function history(Request $request, string $companyUuid): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        $this->authorizeBackups($tenant);
        $company = TallyCompany::where('tenant_id', $tenant->id)->where('uuid', $companyUuid)->firstOrFail();

        $jobs = BackupJob::where('tenant_id', $tenant->id)
            ->where('tally_company_id', $company->id)
            ->with('snapshots')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (BackupJob $job) => [
                'uuid' => $job->uuid,
                'name' => $job->name,
                'status' => $job->status,
                'capture_method' => $job->capture_method,
                'tally_closed_attested' => $job->tally_closed_attested,
                'activity_detected' => $job->activity_detected,
                'snapshot_uuid' => $job->snapshots->first()?->uuid,
                'created_at' => $job->created_at,
            ]);

        return response()->json(['data' => $jobs]);
    }

    public function pending(Request $request, string $deviceUuid): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        $this->authorizeBackups($tenant);

        $jobs = BackupJob::where('tenant_id', $tenant->id)
            ->whereHas('device', fn ($query) => $query->where('uuid', $deviceUuid)->where('tenant_id', $tenant->id))
            ->whereIn('status', ['open', 'uploading'])
            ->orderBy('id')
            ->get();

        return BackupJobResource::collection($jobs)->response();
    }

    private function authorizeBackups(Tenant $tenant): void
    {
        Gate::authorize('operateBackups', $tenant);
    }
}
