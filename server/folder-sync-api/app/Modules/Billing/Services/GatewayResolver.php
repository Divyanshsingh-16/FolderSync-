<?php

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Contracts\PaymentGateway;
use App\Modules\Billing\Enums\PaymentProvider;

final class GatewayResolver
{
    public function __construct(
        private readonly RazorpayGateway $razorpay,
        private readonly StripeGateway $stripe,
    ) {}

    public function for(PaymentProvider $provider): PaymentGateway
    {
        return match ($provider) {
            PaymentProvider::Razorpay => $this->razorpay,
            PaymentProvider::Stripe => $this->stripe,
        };
    }

    public function default(): PaymentGateway
    {
        $configured = (string) config('foldersync.billing.default_provider', 'razorpay');

        return $this->for(PaymentProvider::tryFrom($configured) ?? PaymentProvider::Razorpay);
    }
}
