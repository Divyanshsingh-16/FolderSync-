<?php

namespace App\Modules\Storage\Models;

use App\Modules\Storage\Enums\ObjectLocation;
use App\Modules\Storage\Enums\ObjectState;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Database\Factories\StorageObjectFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StorageObject extends Model
{
    /** @use HasFactory<StorageObjectFactory> */
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'chunk_id',
        'location',
        'path_or_key',
        'state',
        'size_bytes',
        'checksum',
        'last_verified_at',
    ];

    protected function casts(): array
    {
        return [
            'location' => ObjectLocation::class,
            'state' => ObjectState::class,
            'last_verified_at' => 'datetime',
        ];
    }

    protected static function newFactory(): StorageObjectFactory
    {
        return StorageObjectFactory::new();
    }

    public function chunk(): BelongsTo
    {
        return $this->belongsTo(StorageChunk::class, 'chunk_id');
    }
}
