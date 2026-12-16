<?php

namespace App\Modules\Tally\Http\Controllers\Api\V1;

use App\Modules\Billing\Services\EntitlementService;
use App\Modules\Devices\Models\Device;
use App\Modules\Storage\Enums\BackupEventType;
use App\Modules\Storage\Exceptions\StorageException;
use App\Modules\Storage\Models\BackupEvent;
use App\Modules\Storage\Models\BackupFile;
use App\Modules\Storage\Models\BackupSnapshot;
use App\Modules\Storage\Services\RestoreService;
use App\Modules\Tally\Enums\RestoreMode;
use App\Modules\Tally\Enums\RestoreStatus;
use App\Modules\Tally\Http\Requests\StoreTallyRestoreRequest;
use App\Modules\Tally\Http\Resources\TallyRestoreResource;
use App\Modules\Tally\Models\TallyCompany;
use App\Modules\Tally\Models\TallyRestore;
use App\Modules\Tally\Services\RestoreDownloadService;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Services\ActiveTenantResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class TallyRestoreController
{
    public function __construct(
        private readonly ActiveTenantResolver $tenants,
        private readonly RestoreService $restore,
        private readonly RestoreDownloadService $downloads,
        private readonly EntitlementService $entitlements,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        $this->authorizeRestore($tenant);

        return TallyRestoreResource::collection(
            TallyRestore::where('tenant_id', $tenant->id)->with(['snapshot', 'device'])->orderByDesc('id')->get()
        )->response();
    }

    public function store(StoreTallyRestoreRequest $request): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        $this->authorizeRestore($tenant);
        abort_unless($this->entitlements->allowsRestores($tenant), 403, 'The current plan does not allow restores.');

        $data = $request->validated();
        $snapshot = BackupSnapshot::where('tenant_id', $tenant->id)
            ->where('uuid', $data['snapshot_uuid'])
            ->firstOrFail();

        $mode = RestoreMode::from($data['mode']);
        $device = null;
        $fileIds = $data['file_ids'] ?? null;

        if ($fileIds !== null) {
            $validIds = BackupFile::where('tenant_id', $tenant->id)
                ->where('snapshot_id', $snapshot->id)
                ->whereIn('id', $fileIds)
                ->pluck('id')
                ->all();

            if (count($validIds) !== count(array_unique($fileIds))) {
                return response()->json([
                    'code' => 'manifest_invalid',
                    'message' => 'One or more selected files do not belong to this snapshot.',
                ], 422);
            }
        }

        if ($mode === RestoreMode::Original && ! $data['tally_closed_attested']) {
            return response()->json([
                'code' => 'tally.running_strict_mode_required',
                'message' => 'Tally must be closed before restoring to the original location.',
            ], 422);
        }

        $sourcePath = null;

        if ($mode === RestoreMode::Original) {
            $company = TallyCompany::where('tenant_id', $tenant->id)
                ->where('id', $snapshot->tally_company_id)
                ->first();

            if ($company === null || $company->data_path === null || $company->data_path === '') {
                return response()->json([
                    'code' => 'tally.original_path_unavailable',
                    'message' => 'No verified original data path is configured for this snapshot.',
                ], 422);
            }

            $sourcePath = $company->data_path;
            $data['target_path'] = $sourcePath;
        } elseif (empty($data['target_path'])) {
            return response()->json([
                'code' => 'validation_failed',
                'message' => 'A target folder is required for an alternate restore.',
            ], 422);
        }

        if (isset($data['device_id'])) {
            $device = Device::where('tenant_id', $tenant->id)->where('uuid', $data['device_id'])->first();

            if ($device === null) {
                return response()->json(['code' => 'not_found', 'message' => 'Device not found.'], 404);
            }
        }

        $restore = TallyRestore::create([
            'tenant_id' => $tenant->id,
            'backup_snapshot_id' => $snapshot->id,
            'device_id' => $device->id ?? null,
            'requested_by' => $request->user()->id,
            'mode' => $mode,
            'target_path' => $data['target_path'],
            'source_path' => $sourcePath,
            'file_ids_json' => $fileIds,
            'tally_closed_attested' => (bool) $data['tally_closed_attested'],
            'original_preserved' => $mode === RestoreMode::Alternate,
            'status' => RestoreStatus::Pending,
            'verification_result' => 'pending',
        ]);

        BackupEvent::create([
            'tenant_id' => $tenant->id,
            'backup_snapshot_id' => $snapshot->id,
            'event_type' => BackupEventType::RestoreRequested,
            'payload_json' => [
                'restore_uuid' => $restore->uuid,
                'mode' => $mode->value,
                'target_path' => $data['target_path'],
                'source_path' => $sourcePath,
                'file_ids' => $fileIds,
                'tally_closed_attested' => (bool) $data['tally_closed_attested'],
                'warn_acknowledged' => (bool) $data['warn_acknowledged'],
            ],
        ]);

        return (new TallyRestoreResource($restore->load(['snapshot', 'device'])))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $restoreUuid): TallyRestoreResource
    {
        $tenant = $this->tenants->resolve($request->user());
        $this->authorizeRestore($tenant);

        return new TallyRestoreResource(
            TallyRestore::where('tenant_id', $tenant->id)
                ->where('uuid', $restoreUuid)
                ->with(['snapshot', 'device'])
                ->firstOrFail()
        );
    }

    public function begin(Request $request, string $restoreUuid): TallyRestoreResource
    {
        $tenant = $this->tenants->resolve($request->user());
        $this->authorizeRestore($tenant);
        $restore = $this->findRestore($tenant->id, $restoreUuid);

        // Conditional update: only one request can move a pending restore to
        // preparing, so concurrent duplicate begins are rejected atomically.
        $updated = TallyRestore::where('tenant_id', $tenant->id)
            ->where('uuid', $restoreUuid)
            ->where('status', RestoreStatus::Pending)
            ->update(['status' => RestoreStatus::Preparing]);

        if ($updated === 0) {
            abort(409, 'Only a pending restore can be started.');
        }

        return new TallyRestoreResource(
            TallyRestore::where('tenant_id', $tenant->id)
                ->where('uuid', $restoreUuid)
                ->with(['snapshot', 'device'])
                ->firstOrFail()
        );
    }

    public function complete(Request $request, string $restoreUuid): TallyRestoreResource
    {
        $tenant = $this->tenants->resolve($request->user());
        $this->authorizeRestore($tenant);
        $data = $request->validate([
            'verification_result' => ['required', 'string', 'in:passed'],
            'restored_files' => ['sometimes', 'integer', 'min:0'],
        ]);
        $restore = $this->findRestore($tenant->id, $restoreUuid);

        // Conditional update: only one request can finish an unfinished
        // restore, preventing duplicate completion events from retries.
        $updated = TallyRestore::where('tenant_id', $tenant->id)
            ->where('uuid', $restoreUuid)
            ->whereIn('status', [RestoreStatus::Pending, RestoreStatus::Preparing])
            ->update([
                'status' => RestoreStatus::Completed,
                'verification_result' => 'passed',
                'restored_files' => $data['restored_files'] ?? null,
                'completed_at' => now(),
            ]);

        if ($updated === 0) {
            abort(409, 'This restore has already finished.');
        }

        DB::transaction(function () use ($tenant, $restore, $data): void {
            BackupEvent::create([
                'tenant_id' => $tenant->id,
                'backup_snapshot_id' => $restore->backup_snapshot_id,
                'event_type' => BackupEventType::SnapshotRestore,
                'payload_json' => [
                    'restore_uuid' => $restore->uuid,
                    'restored_files' => $data['restored_files'] ?? null,
                ],
            ]);
        });

        return new TallyRestoreResource(
            TallyRestore::where('tenant_id', $tenant->id)
                ->where('uuid', $restoreUuid)
                ->with(['snapshot', 'device'])
                ->firstOrFail()
        );
    }

    public function fail(Request $request, string $restoreUuid): TallyRestoreResource
    {
        $tenant = $this->tenants->resolve($request->user());
        $this->authorizeRestore($tenant);
        $data = $request->validate(['error_code' => ['required', 'string', 'max:100']]);
        $restore = $this->findRestore($tenant->id, $restoreUuid);

        // Conditional update: only one request can fail an unfinished restore,
        // preventing duplicate failure events from retries.
        $updated = TallyRestore::where('tenant_id', $tenant->id)
            ->where('uuid', $restoreUuid)
            ->whereIn('status', [RestoreStatus::Pending, RestoreStatus::Preparing])
            ->update([
                'status' => RestoreStatus::Failed,
                'verification_result' => 'failed',
                'error_code' => $data['error_code'],
                'completed_at' => now(),
            ]);

        if ($updated === 0) {
            abort(409, 'This restore has already finished.');
        }

        DB::transaction(function () use ($tenant, $restore, $data): void {
            BackupEvent::create([
                'tenant_id' => $tenant->id,
                'backup_snapshot_id' => $restore->backup_snapshot_id,
                'event_type' => BackupEventType::SnapshotRestore,
                'payload_json' => [
                    'restore_uuid' => $restore->uuid,
                    'error_code' => $data['error_code'],
                ],
            ]);
        });

        return new TallyRestoreResource(
            TallyRestore::where('tenant_id', $tenant->id)
                ->where('uuid', $restoreUuid)
                ->with(['snapshot', 'device'])
                ->firstOrFail()
        );
    }

    public function issueDownloadToken(Request $request, string $restoreUuid): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        $this->authorizeRestore($tenant);

        $data = $request->validate(['file_id' => ['required', 'integer', 'min:1']]);
        $restore = TallyRestore::where('tenant_id', $tenant->id)->where('uuid', $restoreUuid)->firstOrFail();
        $snapshot = $restore->snapshot()->firstOrFail();
        $file = BackupFile::where('tenant_id', $tenant->id)
            ->where('snapshot_id', $snapshot->id)
            ->findOrFail((int) $data['file_id']);

        $issued = $this->downloads->issue(
            $restore,
            $file,
            (int) config('foldersync.tally.restore_download_ttl_minutes'),
        );

        return response()->json(['data' => $issued], 201);
    }

    public function download(Request $request, string $restoreUuid): StreamedResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        $this->authorizeRestore($tenant);

        $token = $request->query('token');

        if (! is_string($token) || $token === '') {
            abort(400, 'A restore download token is required.');
        }

        // Let the API exception handler render the StorageException so the
        // machine-readable error code (expired / used / invalid) is preserved.
        [$restore, $file] = $this->downloads->consume($token, $tenant->id, $restoreUuid);

        // Only transition an unfinished restore. A restore that is already
        // completed or failed must not be reverted to preparing by a download.
        if (! in_array($restore->status, [RestoreStatus::Pending, RestoreStatus::Preparing], true)) {
            abort(409, 'This restore has already finished.');
        }

        $snapshot = $restore->snapshot()->firstOrFail();

        try {
            $restored = $this->restore->restoreFile($snapshot, $file);
        } catch (StorageException $exception) {
            $updated = TallyRestore::where('tenant_id', $tenant->id)
                ->where('uuid', $restoreUuid)
                ->whereIn('status', [RestoreStatus::Pending, RestoreStatus::Preparing])
                ->update([
                    'status' => RestoreStatus::Failed,
                    'verification_result' => 'failed',
                    'error_code' => $exception->errorCode,
                    'completed_at' => now(),
                ]);

            if ($updated > 0) {
                BackupEvent::create([
                    'tenant_id' => $tenant->id,
                    'backup_snapshot_id' => $restore->backup_snapshot_id,
                    'event_type' => BackupEventType::SnapshotRestore,
                    'payload_json' => [
                        'restore_uuid' => $restore->uuid,
                        'error_code' => $exception->errorCode,
                    ],
                ]);
            }

            throw $exception;
        }

        $updated = TallyRestore::where('tenant_id', $tenant->id)
            ->where('uuid', $restoreUuid)
            ->whereIn('status', [RestoreStatus::Pending, RestoreStatus::Preparing])
            ->update([
                'status' => RestoreStatus::Completed,
                'verification_result' => 'passed',
                'completed_at' => now(),
            ]);

        if ($updated > 0) {
            BackupEvent::create([
                'tenant_id' => $tenant->id,
                'backup_snapshot_id' => $restore->backup_snapshot_id,
                'event_type' => BackupEventType::SnapshotRestore,
                'payload_json' => [
                    'restore_uuid' => $restore->uuid,
                ],
            ]);
        }

        $name = basename($file->path) ?: 'restored-file';
        $safeName = preg_replace('/[^\w.\- ]+/u', '_', $name) ?: 'restored-file';

        return response()->stream(function () use ($restored): void {
            $handle = fopen($restored['path'], 'rb');

            if ($handle === false) {
                throw new \RuntimeException('Unable to read the restored file.');
            }

            try {
                while (! feof($handle)) {
                    $chunk = fread($handle, 65536);

                    if ($chunk === false) {
                        break;
                    }

                    echo $chunk;
                    flush();
                }
            } finally {
                fclose($handle);
                unlink($restored['path']);
            }
        }, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.$safeName.'"',
            'Content-Length' => $restored['size'],
            'X-Restored-Sha256' => $restored['sha256'],
        ]);
    }

    private function findRestore(int $tenantId, string $uuid): TallyRestore
    {
        return TallyRestore::where('tenant_id', $tenantId)->where('uuid', $uuid)->firstOrFail();
    }

    private function authorizeRestore(Tenant $tenant): void
    {
        Gate::authorize('restoreData', $tenant);
    }
}
