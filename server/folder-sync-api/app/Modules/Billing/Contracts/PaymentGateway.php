<?php

namespace App\Modules\Billing\Contracts;

use App\Modules\Billing\Data\Checkout;
use App\Modules\Billing\Data\GatewayResult;
use App\Modules\Billing\Enums\PaymentProvider;
use App\Modules\Billing\Exceptions\BillingException;
use App\Modules\Billing\Models\Plan;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\Request;

interface PaymentGateway
{
    public function provider(): PaymentProvider;

    public function createCheckout(
        Plan $plan,
        Tenant $tenant,
        string $intent,
        string $paymentUuid,
    ): Checkout;

    /**
     * Verifies the provider signature and returns a normalized event.
     *
     * @throws BillingException
     */
    public function parseWebhook(Request $request): GatewayResult;
}
