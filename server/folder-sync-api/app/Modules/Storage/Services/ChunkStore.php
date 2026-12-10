<?php

namespace App\Modules\Storage\Services;

use App\Modules\Storage\Enums\ChunkState;
use App\Modules\Storage\Enums\ObjectLocation;
use App\Modules\Storage\Enums\ObjectState;
use App\Modules\Storage\Exceptions\StorageException;
use App\Modules\Storage\Models\StorageChunk;
use App\Modules\Storage\Models\StorageObject;
use App\Modules\Storage\Support\ZstdCodec;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;

final class ChunkStore
{
    public function __construct(
        private readonly PrimaryObjectStore $objects,
        private readonly ZstdCodec $codec,
    ) {}

    /**
     * @return array{chunk: StorageChunk, deduplicated: bool}
     */
    public function store(Tenant $tenant, string $sha256, int $plainSize, string $compressed): array
    {
        $max = (int) config('foldersync.storage.max_chunk_bytes');

        if (! preg_match('/^[a-f0-9]{64}$/', $sha256)) {
            throw new StorageException('Invalid SHA-256 hash.', 'invalid_chunk_hash');
        }

        if ($plainSize < 0 || $plainSize > $max) {
            throw new StorageException('Declared plaintext size is outside the configured limit.', 'chunk_too_large');
        }

        if (strlen($compressed) > $max) {
            throw new StorageException('Compressed payload is outside the configured limit.', 'chunk_too_large');
        }

        $plain = $this->codec->decompress($compressed, $plainSize, $max);

        if (! hash_equals($sha256, hash('sha256', $plain))) {
            throw new StorageException('Chunk checksum does not match its content.', 'chunk_hash_mismatch');
        }

        $existing = StorageChunk::where('tenant_id', $tenant->id)->where('sha256', $sha256)->first();

        if ($existing !== null) {
            $primary = $existing->objects()->where('location', ObjectLocation::Primary)->first();

            if ($primary === null || $primary->state !== ObjectState::Available) {
                $stored = $this->objects->write($tenant->uuid, $sha256, $compressed);
                $this->upsertPrimaryObject($existing, $stored);
            }

            return ['chunk' => $existing, 'deduplicated' => true];
        }

        return DB::transaction(function () use ($tenant, $sha256, $plainSize, $compressed): array {
            $stored = $this->objects->write($tenant->uuid, $sha256, $compressed);

            $chunk = StorageChunk::create([
                'tenant_id' => $tenant->id,
                'sha256' => $sha256,
                'plain_size' => $plainSize,
                'stored_size' => $stored['size'],
                'compression' => 'zstd',
                'state' => ChunkState::Stored,
                'ref_count' => 0,
                'verified_at' => now(),
            ]);

            $this->upsertPrimaryObject($chunk, $stored);

            return ['chunk' => $chunk, 'deduplicated' => false];
        });
    }

    /**
     * @param  array{path: string, checksum: string, size: int}  $stored
     */
    private function upsertPrimaryObject(StorageChunk $chunk, array $stored): void
    {
        StorageObject::updateOrCreate(
            ['chunk_id' => $chunk->id, 'location' => ObjectLocation::Primary],
            [
                'tenant_id' => $chunk->tenant_id,
                'path_or_key' => $stored['path'],
                'state' => ObjectState::Available,
                'size_bytes' => $stored['size'],
                'checksum' => $stored['checksum'],
                'last_verified_at' => now(),
            ],
        );
    }
}
