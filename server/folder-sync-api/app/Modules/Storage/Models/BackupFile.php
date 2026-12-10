<?php

namespace App\Modules\Storage\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Database\Factories\BackupFileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BackupFile extends Model
{
    /** @use HasFactory<BackupFileFactory> */
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'snapshot_id',
        'path',
        'entry_type',
        'size_bytes',
        'modified_at',
        'file_sha256',
        'chunk_count',
        'chunks_json',
    ];

    protected function casts(): array
    {
        return [
            'modified_at' => 'datetime',
            'chunks_json' => 'array',
        ];
    }

    protected static function newFactory(): BackupFileFactory
    {
        return BackupFileFactory::new();
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(BackupSnapshot::class, 'snapshot_id');
    }
}
