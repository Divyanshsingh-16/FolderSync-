<?php

namespace App\Modules\Tally\Models;

use App\Modules\Storage\Models\BackupFile;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use App\Support\Models\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RestoreDownloadToken extends Model
{
    use BelongsToTenant, HasUuid;

    protected $fillable = [
        'tenant_id',
        'tally_restore_id',
        'backup_file_id',
        'token_hash',
        'expires_at',
        'used_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    public function restore(): BelongsTo
    {
        return $this->belongsTo(TallyRestore::class, 'tally_restore_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(BackupFile::class, 'backup_file_id');
    }
}
