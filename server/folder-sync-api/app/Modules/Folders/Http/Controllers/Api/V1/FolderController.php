<?php

namespace App\Modules\Folders\Http\Controllers\Api\V1;

use App\Modules\Devices\Models\Device;
use App\Modules\Folders\Enums\ConflictResolution;
use App\Modules\Folders\Http\Requests\CompleteFolderSyncRequest;
use App\Modules\Folders\Http\Requests\ResolveConflictRequest;
use App\Modules\Folders\Http\Requests\StartFolderSyncRequest;
use App\Modules\Folders\Http\Requests\StoreFolderConfigRequest;
use App\Modules\Folders\Http\Requests\UpdateFolderConfigRequest;
use App\Modules\Folders\Http\Resources\FolderConfigResource;
use App\Modules\Folders\Http\Resources\FolderDeletionResource;
use App\Modules\Folders\Http\Resources\FolderSyncConflictResource;
use App\Modules\Folders\Http\Resources\FolderSyncRunResource;
use App\Modules\Folders\Models\FolderConfig;
use App\Modules\Folders\Models\FolderDeletion;
use App\Modules\Folders\Models\FolderSyncConflict;
use App\Modules\Folders\Models\FolderSyncRun;
use App\Modules\Folders\Services\FolderBackupService;
use App\Modules\Folders\Services\FolderSyncService;
use App\Modules\Storage\Http\Resources\BackupJobResource;
use App\Modules\Storage\Http\Resources\BackupSnapshotResource;
use App\Modules\Tenancy\Services\ActiveTenantResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class FolderController
{
    public function __construct(
        private readonly ActiveTenantResolver $tenants,
        private readonly FolderBackupService $backups,
        private readonly FolderSyncService $sync,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());

        return FolderConfigResource::collection(
            FolderConfig::where('tenant_id', $tenant->id)->with('device')->orderBy('name')->get()
        )->response();
    }

    public function store(StoreFolderConfigRequest $request): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        Gate::authorize('operateBackups', $tenant);
        $data = $request->validated();

        $device = null;
        if (isset($data['device_id'])) {
            $device = Device::where('tenant_id', $tenant->id)->where('uuid', $data['device_id'])->first();

            if ($device === null) {
                return response()->json([
                    'code' => 'not_found',
                    'message' => 'The device does not belong to this workspace.',
                ], 404);
            }
        }

        $config = FolderConfig::create([
            'tenant_id' => $tenant->id,
            'device_id' => $device?->id,
            'name' => $data['name'],
            'path' => $data['path'],
            'mode' => $data['mode'],
            'include_rules' => $data['include_rules'] ?? [],
            'exclude_rules' => $data['exclude_rules'] ?? [],
            'extension_filters' => $data['extension_filters'] ?? [],
            'conflict_policy' => $data['conflict_policy'] ?? 'fail',
            'enabled' => $data['enabled'] ?? true,
            'cron_expression' => $data['cron_expression'] ?? null,
            'timezone' => $data['timezone'] ?? 'UTC',
        ]);

        return (new FolderConfigResource($config->load('device')))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $folderUuid): FolderConfigResource
    {
        $tenant = $this->tenants->resolve($request->user());

        return new FolderConfigResource($this->config($tenant->id, $folderUuid)->load('device'));
    }

    public function update(UpdateFolderConfigRequest $request, string $folderUuid): FolderConfigResource
    {
        $tenant = $this->tenants->resolve($request->user());
        Gate::authorize('operateBackups', $tenant);
        $config = $this->config($tenant->id, $folderUuid);
        $data = $request->validated();

        if (isset($data['device_id'])) {
            $device = Device::where('tenant_id', $tenant->id)->where('uuid', $data['device_id'])->firstOrFail();
            $data['device_id'] = $device->id;
        }

        $config->update($data);

        return new FolderConfigResource($config->refresh()->load('device'));
    }

    public function destroy(Request $request, string $folderUuid): Response
    {
        $tenant = $this->tenants->resolve($request->user());
        Gate::authorize('operateBackups', $tenant);
        $this->config($tenant->id, $folderUuid)->delete();

        return response()->noContent();
    }

    public function backup(Request $request, string $folderUuid): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        $config = $this->config($tenant->id, $folderUuid);
        Gate::authorize('operateBackups', $tenant);

        $job = $this->backups->start($tenant, $request->user(), $config);

        return (new BackupJobResource($job))->response()->setStatusCode(201);
    }

    public function versions(Request $request, string $folderUuid): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        $config = $this->config($tenant->id, $folderUuid);

        return BackupSnapshotResource::collection($this->backups->versions($config))->response();
    }

    public function startSync(StartFolderSyncRequest $request, string $folderUuid): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        $config = $this->config($tenant->id, $folderUuid);
        Gate::authorize('operateBackups', $tenant);

        $run = $this->sync->startRun($tenant, $config, $request->validated('files'));

        return (new FolderSyncRunResource($run))->response()->setStatusCode(201);
    }

    public function completeSync(CompleteFolderSyncRequest $request, string $folderUuid, string $runUuid): FolderSyncRunResource
    {
        $tenant = $this->tenants->resolve($request->user());
        Gate::authorize('operateBackups', $tenant);
        $config = $this->config($tenant->id, $folderUuid);
        $run = FolderSyncRun::where('tenant_id', $tenant->id)
            ->where('folder_config_id', $config->id)
            ->where('uuid', $runUuid)
            ->firstOrFail();

        $this->sync->completeRun(
            $run,
            $request->uploadedPaths(),
            $request->downloadedPaths(),
        );

        return new FolderSyncRunResource($run->refresh());
    }

    public function syncRuns(Request $request, string $folderUuid): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        $config = $this->config($tenant->id, $folderUuid);

        return FolderSyncRunResource::collection(
            FolderSyncRun::where('tenant_id', $tenant->id)->where('folder_config_id', $config->id)
                ->with('config')->orderByDesc('id')->get()
        )->response();
    }

    public function conflicts(Request $request, string $folderUuid): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        $config = $this->config($tenant->id, $folderUuid);

        return FolderSyncConflictResource::collection(
            FolderSyncConflict::where('tenant_id', $tenant->id)->where('folder_config_id', $config->id)
                ->with('config')->orderByDesc('id')->get()
        )->response();
    }

    public function resolveConflict(
        ResolveConflictRequest $request,
        string $folderUuid,
        string $conflictUuid,
    ): FolderSyncConflictResource {
        $tenant = $this->tenants->resolve($request->user());
        Gate::authorize('operateBackups', $tenant);
        $config = $this->config($tenant->id, $folderUuid);
        $conflict = FolderSyncConflict::where('tenant_id', $tenant->id)
            ->where('folder_config_id', $config->id)
            ->where('uuid', $conflictUuid)
            ->firstOrFail();

        return new FolderSyncConflictResource($this->sync->resolveConflict(
            $tenant,
            $config,
            $conflict,
            ConflictResolution::from($request->validated('resolution')),
        ));
    }

    public function deletions(Request $request, string $folderUuid): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        $config = $this->config($tenant->id, $folderUuid);

        return FolderDeletionResource::collection(
            FolderDeletion::where('tenant_id', $tenant->id)->where('folder_config_id', $config->id)
                ->orderByDesc('id')->get()
        )->response();
    }

    private function config(int $tenantId, string $uuid): FolderConfig
    {
        return FolderConfig::where('tenant_id', $tenantId)->where('uuid', $uuid)->firstOrFail();
    }
}
