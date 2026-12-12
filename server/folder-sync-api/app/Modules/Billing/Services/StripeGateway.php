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

final class StripeGateway implements PaymentGateway
{
    public function provider(): PaymentProvider
    {
        return PaymentProvider::Stripe;
    }

    public function createCheckout(Plan $plan, Tenant $tenant, string $intent, string $paymentUuid): Checkout
    {
        $secret = (string) config('foldersync.billing.providers.stripe.secret');
        $key = (string) config('foldersync.billing.providers.stripe.key');
        $amount = (int) round((float) $plan->price * 100);
        $frontend = rtrim((string) config('app.frontend_url'), '/');

        $response = Http::withToken($secret)
            ->asForm()
            ->timeout(15)
            ->post('https://api.stripe.com/v1/checkout/sessions', [
                'mode' => 'payment',
                'payment_method_types[0]' => 'card',
                'line_items[0][price_data][currency]' => strtolower($plan->currency),
                'line_items[0][price_data][unit_amount]' => $amount,
                'line_items[0][price_data][product_data][name]' => $plan->name,
                'line_items[0][quantity]' => 1,
                'success_url' => $frontend.'/billing?status=success',
                'cancel_url' => $frontend.'/billing?status=cancel',
                'client_reference_id' => $tenant->uuid,
                'metadata[tenant_uuid]' => $tenant->uuid,
                'metadata[plan_code]' => $plan->code,
                'metadata[intent]' => $intent,
                'metadata[payment_uuid]' => $paymentUuid,
            ]);

        if ($response->failed()) {
            throw new BillingException('Stripe rejected the checkout request.', 'payment_gateway_error', 502);
        }

        return new Checkout(
            $this->provider(),
            (string) $response->json('id', ''),
            $paymentUuid,
            $amount,
            strtoupper($plan->currency),
            $key,
            (string) $response->json('url', ''),
        );
    }

    public function parseWebhook(Request $request): GatewayResult
    {
        $body = $request->getContent();
        $header = $request->header('Stripe-Signature', '');
        $secret = (string) config('foldersync.billing.providers.stripe.webhook_secret');

        if ($secret === '' || preg_match_all('/(\w+)=([^,]+)/', $header, $matches) === false) {
            throw new BillingException('Missing Stripe webhook signature.', 'invalid_webhook_signature', 401);
        }

        $values = array_combine($matches[1], $matches[2]);
        $timestamp = (int) ($values['t'] ?? 0);
        $signature = $values['v1'] ?? '';

        if ($timestamp === 0 || abs(time() - $timestamp) > 300) {
            throw new BillingException('The Stripe webhook timestamp is outside the tolerance.', 'invalid_webhook_signature', 401);
        }

        if (! hash_equals(hash_hmac('sha256', $timestamp.'.'.$body, $secret), $signature)) {
            throw new BillingException('Invalid Stripe webhook signature.', 'invalid_webhook_signature', 401);
        }

        $payload = json_decode($body, true);

        if (! is_array($payload)) {
            throw new BillingException('The Stripe webhook payload is not valid JSON.', 'invalid_webhook_payload');
        }

        /** @var array<string, mixed> $object */
        $object = data_get($payload, 'data.object', []);
        /** @var array<string, mixed> $metadata */
        $metadata = $object['metadata'] ?? [];

        $eventType = (string) ($payload['type'] ?? '');
        $status = str_contains($eventType, 'payment_failed') ? 'failed' : 'succeeded';
        $reason = data_get($object, 'last_payment_error.message');

        return new GatewayResult(
            $this->provider(),
            (string) ($payload['id'] ?? hash('sha256', $body)),
            (string) ($object['payment_intent'] ?? $object['id'] ?? ''),
            $status,
            (string) ($metadata['tenant_uuid'] ?? $object['client_reference_id'] ?? ''),
            (string) ($metadata['plan_code'] ?? ''),
            (string) ($metadata['intent'] ?? 'new'),
            (string) ($metadata['payment_uuid'] ?? ''),
            $reason === null ? null : (string) $reason,
            isset($object['amount_total']) ? (int) $object['amount_total'] : null,
            isset($object['currency']) ? (string) $object['currency'] : null,
        );
    }
}
