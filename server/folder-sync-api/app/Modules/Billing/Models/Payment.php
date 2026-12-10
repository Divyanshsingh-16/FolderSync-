<?php

namespace App\Modules\Billing\Models;

use App\Modules\Billing\Enums\PaymentStatus;
use App\Modules\Tenancy\Concerns\BelongsToTenant;
use App\Support\Models\HasUuid;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use BelongsToTenant, HasFactory, HasUuid;

    protected $fillable = [
        'tenant_id',
        'subscription_id',
        'provider',
        'provider_payment_id',
        'invoice_number',
        'amount',
        'currency',
        'status',
        'method',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => PaymentStatus::class,
            'paid_at' => 'datetime',
        ];
    }

    protected static function newFactory(): PaymentFactory
    {
        return PaymentFactory::new();
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }
}
