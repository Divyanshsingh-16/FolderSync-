<?php

namespace App\Modules\Storage\Models;

use App\Modules\Storage\Enums\ChunkState;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Database\Factories\StorageChunkFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StorageChunk extends Model
{
    /** @use HasFactory<StorageChunkFactory> */
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'sha256',
        'plain_size',
        'stored_size',
        'compression',
        'state',
        'ref_count',
        'verified_at',
        'corrupt_at',
    ];

    protected function casts(): array
    {
        return [
            'state' => ChunkState::class,
            'verified_at' => 'datetime',
            'corrupt_at' => 'datetime',
        ];
    }

    protected static function newFactory(): StorageChunkFactory
    {
        return StorageChunkFactory::new();
    }

    public function objects(): HasMany
    {
        return $this->hasMany(StorageObject::class, 'chunk_id');
    }

    public function snapshotLinks(): HasMany
    {
        return $this->hasMany(SnapshotChunk::class, 'chunk_id');
    }
}
