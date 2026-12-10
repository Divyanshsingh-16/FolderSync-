<?php

namespace App\Modules\Tally\Services;

use App\Modules\Storage\Exceptions\StorageException;
use App\Modules\Storage\Models\BackupFile;
use App\Modules\Tally\Models\RestoreDownloadToken;
use App\Modules\Tally\Models\TallyRestore;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class RestoreDownloadService
{
    /**
     * @return array{token: string, url: string, expires_at: Carbon}
     */
    public function issue(TallyRestore $restore, BackupFile $file, int $ttlMinutes): array
    {
        $token = bin2hex(random_bytes(32));

        $record = RestoreDownloadToken::create([
            'tenant_id' => $restore->tenant_id,
            'tally_restore_id' => $restore->id,
            'backup_file_id' => $file->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addMinutes($ttlMinutes),
        ]);

        return [
            'token' => $token,
            'url' => url('/api/v1/tally/restores/'.$restore->uuid.'/download?token='.$token),
            'expires_at' => $record->expires_at,
        ];
    }

    /**
     * Single-use: the token is marked consumed in the same transaction that
     * validates it, so concurrent downloads cannot both succeed.
     *
     * @return array{0: TallyRestore, 1: BackupFile}
     */
    public function consume(string $token, int $tenantId, string $restoreUuid): array
    {
        $record = RestoreDownloadToken::where('tenant_id', $tenantId)
            ->where('token_hash', hash('sha256', $token))
            ->first();

        if ($record === null) {
            throw new StorageException('The download token is invalid.', 'download_token_invalid', 404);
        }

        if ($record->used_at !== null) {
            throw new StorageException('The download token has already been used.', 'download_token_used', 410);
        }

        if ($record->expires_at->isPast()) {
            throw new StorageException('The download token has expired.', 'download_token_expired', 410);
        }

        DB::transaction(function () use ($record): void {
            /** @var RestoreDownloadToken $locked */
            $locked = RestoreDownloadToken::where('id', $record->id)->lockForUpdate()->firstOrFail();

            if ($locked->used_at !== null || $locked->expires_at->isPast()) {
                throw new StorageException('The download token is no longer valid.', 'download_token_expired', 410);
            }

            $locked->forceFill(['used_at' => now()])->save();
        });

        $restore = TallyRestore::where('tenant_id', $tenantId)
            ->where('uuid', $restoreUuid)
            ->firstOrFail();

        if ($record->tally_restore_id !== $restore->id) {
            throw new StorageException('The download token does not match this restore.', 'download_token_invalid', 404);
        }

        $file = BackupFile::where('tenant_id', $tenantId)
            ->where('id', $record->backup_file_id)
            ->where('snapshot_id', $restore->backup_snapshot_id)
            ->firstOrFail();

        return [$restore, $file];
    }
}
