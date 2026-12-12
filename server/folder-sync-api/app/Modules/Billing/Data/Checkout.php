<?php

namespace App\Modules\Billing\Data;

use App\Modules\Billing\Enums\PaymentProvider;
use Illuminate\Support\Carbon;

final readonly class Checkout
{
    public function __construct(
        public PaymentProvider $provider,
        public string $checkoutId,
        public string $paymentUuid,
        public int $amount,
        public string $currency,
        public string $publicKey,
        public ?string $checkoutUrl = null,
        public ?Carbon $expiresAt = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'provider' => $this->provider->value,
            'checkout_id' => $this->checkoutId,
            'payment_uuid' => $this->paymentUuid,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'public_key' => $this->publicKey,
            'checkout_url' => $this->checkoutUrl,
            'expires_at' => $this->expiresAt?->toIso8601String(),
        ];
    }
}
