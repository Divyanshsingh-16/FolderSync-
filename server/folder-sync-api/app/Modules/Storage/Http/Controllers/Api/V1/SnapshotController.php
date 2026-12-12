<?php

namespace App\Modules\Storage\Http\Controllers\Api\V1;

use App\Modules\Storage\Http\Resources\BackupFileResource;
use App\Modules\Storage\Http\Resources\BackupSnapshotResource;
use App\Modules\Storage\Models\BackupFile;
use App\Modules\Storage\Models\BackupSnapshot;
use App\Modules\Storage\Services\RestoreService;
use App\Modules\Tenancy\Services\ActiveTenantResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class SnapshotController
{
    public function __construct(
        private readonly ActiveTenantResolver $tenants,
        private readonly RestoreService $restore,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        $limit = min(100, max(1, (int) $request->query('limit', 20)));
        $cursor = $request->query('cursor');

        $query = BackupSnapshot::where('tenant_id', $tenant->id)->orderByDesc('id');

        if (is_numeric($cursor)) {
            $query->where('id', '<', (int) $cursor);
        }

        $snapshots = $query->limit($limit + 1)->get();
        $nextCursor = $snapshots->count() > $limit ? $snapshots->get($limit)->id : null;

        return response()->json([
            'data' => BackupSnapshotResource::collection($snapshots->take($limit)),
            'next_cursor' => $nextCursor,
        ]);
    }

    public function show(Request $request, string $snapshotUuid): BackupSnapshotResource
    {
        $tenant = $this->tenants->resolve($request->user());

        return new BackupSnapshotResource(
            BackupSnapshot::where('tenant_id', $tenant->id)->where('uuid', $snapshotUuid)->firstOrFail()
        );
    }

    public function files(Request $request, string $snapshotUuid): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        Gate::authorize('restoreData', $tenant);
        $snapshot = $this->snapshot($tenant->id, $snapshotUuid);

        return BackupFileResource::collection($snapshot->files()->orderBy('path')->get())->response();
    }

    public function download(Request $request, string $snapshotUuid, int $fileId): StreamedResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        Gate::authorize('restoreData', $tenant);
        $snapshot = $this->snapshot($tenant->id, $snapshotUuid);
        $file = BackupFile::where('tenant_id', $tenant->id)
            ->where('snapshot_id', $snapshot->id)
            ->findOrFail($fileId);

        $restored = $this->restore->restoreFile($snapshot, $file);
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

    public function chunk(Request $request, string $snapshotUuid, string $sha256): Response
    {
        $tenant = $this->tenants->resolve($request->user());
        Gate::authorize('restoreData', $tenant);
        $snapshot = $this->snapshot($tenant->id, $snapshotUuid);

        return response(
            $this->restore->compressedChunk($snapshot, strtolower($sha256)),
            200,
            [
                'Content-Type' => 'application/octet-stream',
                'X-Chunk-Compression' => 'zstd',
                'Cache-Control' => 'no-store',
            ],
        );
    }

    private function snapshot(int $tenantId, string $uuid): BackupSnapshot
    {
        return BackupSnapshot::where('tenant_id', $tenantId)->where('uuid', $uuid)->firstOrFail();
    }
}
