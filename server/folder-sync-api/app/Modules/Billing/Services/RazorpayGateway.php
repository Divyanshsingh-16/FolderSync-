<?php

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Contracts\PaymentGateway;
use App\Modules\Billing\Data\Checkout;
use App\Modules\Billing\Data\GatewayResult;
use App\Modules\Billing\Enums\PaymentProvider;
use App\Modules\Billing\Exceptions\BillingException;
use App\Modules\Billing\Models\Plan;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

final class RazorpayGateway implements PaymentGateway
{
    public function provider(): PaymentProvider
    {
        return PaymentProvider::Razorpay;
    }

    public function createCheckout(Plan $plan, Tenant $tenant, string $intent, string $paymentUuid): Checkout
    {
        $keyId = (string) config('foldersync.billing.providers.razorpay.key_id');
        $keySecret = (string) config('foldersync.billing.providers.razorpay.key_secret');

        if ($keyId === '' || $keySecret === '') {
            throw new BillingException('Razorpay is not configured.', 'provider_not_configured', 422);
        }

        $amount = (int) round((float) $plan->price * 100);

        $response = Http::withBasicAuth($keyId, $keySecret)
            ->timeout(15)
            ->post('https://api.razorpay.com/v1/orders', [
                'amount' => $amount,
                'currency' => strtoupper($plan->currency),
                'receipt' => sprintf('%s:%s:%s:%s', $tenant->uuid, $plan->code, $intent, $paymentUuid),
                'notes' => [
                    'tenant_uuid' => $tenant->uuid,
                    'plan_code' => $plan->code,
                    'intent' => $intent,
                    'payment_uuid' => $paymentUuid,
                ],
            ]);

        if ($response->failed()) {
            throw new BillingException('Razorpay rejected the order request.', 'payment_gateway_error', 502);
        }

        $orderId = (string) $response->json('id', '');
        $frontend = rtrim((string) config('app.frontend_url'), '/');
        $link = Http::withBasicAuth($keyId, $keySecret)
            ->timeout(15)
            ->post('https://api.razorpay.com/v1/payment_links', [
                'amount' => $amount,
                'currency' => strtoupper($plan->currency),
                'reference_id' => $paymentUuid,
                'description' => sprintf('%s plan', $plan->name),
                'callback_url' => $frontend.'/billing?status=success',
                'callback_method' => 'get',
                'notify' => true,
            ]);

        if ($link->failed()) {
            throw new BillingException('Razorpay rejected the payment link request.', 'payment_gateway_error', 502);
        }

        return new Checkout(
            $this->provider(),
            $orderId,
            $paymentUuid,
            $amount,
            strtoupper($plan->currency),
            $keyId,
            (string) $link->json('short_url', ''),
        );
    }

    public function parseWebhook(Request $request): GatewayResult
    {
        $body = $request->getContent();
        $signature = $request->header('X-Razorpay-Signature');
        $secret = (string) config('foldersync.billing.providers.razorpay.webhook_secret');

        if ($signature === null || $secret === '') {
            throw new BillingException('Missing Razorpay webhook signature.', 'invalid_webhook_signature', 401);
        }

        if (! hash_equals(hash_hmac('sha256', $body, $secret), $signature)) {
            throw new BillingException('Invalid Razorpay webhook signature.', 'invalid_webhook_signature', 401);
        }

        $payload = json_decode($body, true);

        if (! is_array($payload)) {
            throw new BillingException('The Razorpay webhook payload is not valid JSON.', 'invalid_webhook_payload');
        }

        /** @var array<string, mixed> $payment */
        $payment = data_get($payload, 'payload.payment.entity', []);
        /** @var array<string, mixed> $order */
        $order = data_get($payload, 'payload.order.entity', []);
        $receipt = (string) ($order['receipt'] ?? '');
        $parts = array_pad(explode(':', $receipt, 4), 4, '');
        $notes = $order['notes'] ?? $payment['notes'] ?? [];

        $status = (string) ($payment['status'] ?? '');
        $failureReason = $payment['error_description'] ?? $payment['error_code'] ?? null;

        return new GatewayResult(
            $this->provider(),
            (string) ($payload['event_id'] ?? $payload['id'] ?? hash('sha256', $body)),
            (string) ($payment['id'] ?? $order['id'] ?? ''),
            in_array($status, ['captured', 'authorized'], true) ? 'succeeded' : ($status === 'failed' ? 'failed' : $status),
            (string) ($notes['tenant_uuid'] ?? $parts[0]),
            (string) ($notes['plan_code'] ?? $parts[1]),
            (string) ($notes['intent'] ?? $parts[2] ?? 'new'),
            (string) ($notes['payment_uuid'] ?? $parts[3]),
            $failureReason === null ? null : (string) $failureReason,
            isset($payment['amount']) ? (int) $payment['amount'] : null,
            isset($payment['currency']) ? (string) $payment['currency'] : null,
        );
    }
}
