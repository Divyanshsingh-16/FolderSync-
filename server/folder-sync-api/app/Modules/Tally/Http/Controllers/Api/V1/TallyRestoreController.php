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
use App\Modules\Tally\Models\TallyRestore;
use App\Modules\Tally\Services\RestoreDownloadService;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Services\ActiveTenantResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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

        if ($mode === RestoreMode::Original && ! $data['tally_closed_attested']) {
            return response()->json([
                'code' => 'tally.running_strict_mode_required',
                'message' => 'Tally must be closed before restoring to the original location.',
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

        $snapshot = $restore->snapshot()->firstOrFail();
        $restore->forceFill(['status' => RestoreStatus::Preparing])->save();

        try {
            $restored = $this->restore->restoreFile($snapshot, $file);
        } catch (StorageException $exception) {
            $restore->forceFill([
                'status' => RestoreStatus::Failed,
                'verification_result' => 'failed',
                'error_code' => $exception->errorCode,
                'completed_at' => now(),
            ])->save();

            throw $exception;
        }

        $restore->forceFill([
            'status' => RestoreStatus::Completed,
            'verification_result' => 'passed',
            'original_preserved' => $restore->mode === RestoreMode::Alternate,
            'completed_at' => now(),
        ])->save();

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

    private function authorizeRestore(Tenant $tenant): void
    {
        Gate::authorize('restoreData', $tenant);
    }
}
