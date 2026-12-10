<?php

namespace App\Modules\Billing\Http\Controllers\Api\V1;

use App\Modules\Billing\Enums\PaymentProvider;
use App\Modules\Billing\Exceptions\BillingException;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Billing\Services\GatewayResolver;
use App\Support\Http\ProblemDetails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class BillingWebhookController
{
    public function __construct(
        private readonly BillingService $billing,
        private readonly GatewayResolver $gateways,
    ) {}

    public function __invoke(Request $request, string $provider): JsonResponse
    {
        $gateway = PaymentProvider::tryFrom($provider);

        if ($gateway === null) {
            abort(404);
        }

        try {
            $result = $this->gateways->for($gateway)->parseWebhook($request);
            $outcome = $this->billing->processWebhook($gateway, $result);
        } catch (BillingException $exception) {
            return ProblemDetails::make(
                $request,
                $exception->getCode() ?: 422,
                $exception->errorCode,
                'Webhook rejected',
                $exception->getMessage(),
            );
        }

        return response()->json(['received' => true] + $outcome);
    }
}
