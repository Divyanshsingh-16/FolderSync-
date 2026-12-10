<?php

namespace App\Modules\Billing\Models;

use App\Modules\Billing\Enums\PlanInterval;
use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'storage_bytes',
        'max_devices',
        'max_backup_sets',
        'retention_days',
        'price',
        'currency',
        'interval',
        'features',
        'sort_order',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'interval' => PlanInterval::class,
            'features' => 'array',
            'price' => 'decimal:2',
            'active' => 'boolean',
        ];
    }

    protected static function newFactory(): PlanFactory
    {
        return PlanFactory::new();
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }
}
