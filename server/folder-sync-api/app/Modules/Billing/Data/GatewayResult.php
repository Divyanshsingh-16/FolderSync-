<?php

namespace App\Modules\Billing\Data;

use App\Modules\Billing\Enums\PaymentProvider;

final readonly class GatewayResult
{
    public function __construct(
        public PaymentProvider $provider,
        public string $eventId,
        public string $paymentId,
        public string $status,
        public string $tenantUuid,
        public string $planCode,
        public string $intent,
        public string $paymentUuid = '',
        public ?string $failureReason = null,
        public ?int $amount = null,
        public ?string $currency = null,
    ) {}

    public function succeeded(): bool
    {
        return in_array($this->status, ['succeeded', 'captured', 'paid', 'completed'], true);
    }
}
