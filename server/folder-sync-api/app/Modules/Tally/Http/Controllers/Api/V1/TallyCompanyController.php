<?php

namespace App\Modules\Tally\Http\Controllers\Api\V1;

use App\Modules\Billing\Services\EntitlementService;
use App\Modules\Devices\Models\Device;
use App\Modules\Storage\Models\BackupJob;
use App\Modules\Storage\Models\BackupSnapshot;
use App\Modules\Tally\Http\Requests\StoreTallyCompanyRequest;
use App\Modules\Tally\Http\Resources\TallyCompanyResource;
use App\Modules\Tally\Models\RetentionPolicy;
use App\Modules\Tally\Models\TallyCompany;
use App\Modules\Tenancy\Services\ActiveTenantResolver;
use App\Support\Http\ProblemDetails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class TallyCompanyController
{
    public function __construct(
        private readonly ActiveTenantResolver $tenants,
        private readonly EntitlementService $entitlements,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());

        return TallyCompanyResource::collection(
            TallyCompany::where('tenant_id', $tenant->id)->with('device')->orderBy('name')->get()
        )->response();
    }

    public function store(StoreTallyCompanyRequest $request): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        Gate::authorize('operateBackups', $tenant);
        $data = $request->validated();

        if (TallyCompany::where('tenant_id', $tenant->id)->count() >= $this->entitlements->maxBackupSets($tenant)) {
            return response()->json([
                'code' => 'backup_set_limit_reached',
                'message' => 'The plan backup-set limit has been reached.',
            ], 422);
        }

        $device = Device::where('tenant_id', $tenant->id)->where('uuid', $data['device_id'])->first();

        if ($device === null) {
            return response()->json([
                'code' => 'not_found',
                'message' => 'The device does not belong to this workspace.',
            ], 404);
        }

        $company = TallyCompany::create([
            'tenant_id' => $tenant->id,
            'device_id' => $device->id,
            'name' => $data['name'],
            'data_path' => $data['data_path'],
            'tally_version' => $data['tally_version'] ?? null,
            'preferred_capture_method' => $data['preferred_capture_method'] ?? 'vss',
            'metadata_json' => $data['metadata_json'] ?? [],
        ]);

        RetentionPolicy::firstOrCreate(
            ['tenant_id' => $tenant->id, 'tally_company_id' => $company->id],
            ['daily_count' => 7, 'weekly_count' => 4, 'monthly_count' => 12, 'max_age_days' => 365],
        );

        return (new TallyCompanyResource($company->load('device')))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $companyUuid): TallyCompanyResource
    {
        $tenant = $this->tenants->resolve($request->user());

        return new TallyCompanyResource($this->company($tenant->id, $companyUuid)->load('device'));
    }

    public function destroy(Request $request, string $companyUuid): Response|JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        Gate::authorize('operateBackups', $tenant);
        $company = $this->company($tenant->id, $companyUuid);

        $hasBackups = BackupJob::where('tenant_id', $tenant->id)
            ->where('tally_company_id', $company->id)
            ->exists()
            || BackupSnapshot::where('tenant_id', $tenant->id)
                ->where('tally_company_id', $company->id)
                ->exists();

        if ($hasBackups) {
            return ProblemDetails::make(
                $request, 409, 'company_has_backups', 'Company has backups',
                'Retire or delete the snapshots for this company before removing its configuration.',
            );
        }

        $company->delete();

        return response()->noContent();
    }

    private function company(int $tenantId, string $uuid): TallyCompany
    {
        return TallyCompany::where('tenant_id', $tenantId)->where('uuid', $uuid)->firstOrFail();
    }
}
