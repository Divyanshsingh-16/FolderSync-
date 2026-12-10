<?php

namespace App\Modules\Billing\Models;

use App\Modules\Billing\Enums\SubscriptionEventType;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionEvent extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'subscription_id',
        'type',
        'payload_json',
        'provider',
        'provider_event_id',
    ];

    protected function casts(): array
    {
        return [
            'type' => SubscriptionEventType::class,
            'payload_json' => 'array',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }
}
