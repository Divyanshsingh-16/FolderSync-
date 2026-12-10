<?php

namespace App\Modules\Billing\Models;

use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Database\Factories\StorageUsageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StorageUsage extends Model
{
    /** @use HasFactory<StorageUsageFactory> */
    use BelongsToTenant, HasFactory;

    protected $table = 'storage_usage';

    public $incrementing = false;

    protected $primaryKey = 'tenant_id';

    protected $keyType = 'int';

    protected $fillable = [
        'tenant_id',
        'used_bytes',
        'snapshot_count',
        'chunk_count',
        'computed_at',
    ];

    protected function casts(): array
    {
        return [
            'computed_at' => 'datetime',
        ];
    }

    protected static function newFactory(): StorageUsageFactory
    {
        return StorageUsageFactory::new();
    }
}
