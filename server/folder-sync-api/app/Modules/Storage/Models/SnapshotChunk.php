<?php

namespace App\Modules\Storage\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Database\Factories\SnapshotChunkFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SnapshotChunk extends Model
{
    /** @use HasFactory<SnapshotChunkFactory> */
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'snapshot_id',
        'chunk_id',
        'plain_size',
    ];

    protected static function newFactory(): SnapshotChunkFactory
    {
        return SnapshotChunkFactory::new();
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(BackupSnapshot::class, 'snapshot_id');
    }

    public function chunk(): BelongsTo
    {
        return $this->belongsTo(StorageChunk::class, 'chunk_id');
    }
}
