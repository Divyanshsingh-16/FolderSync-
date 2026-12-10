<?php

namespace App\Modules\Billing\Services;

use App\Modules\Auditing\Enums\AuditAction;
use App\Modules\Auditing\Services\AuditLogger;
use App\Modules\Billing\Data\Checkout;
use App\Modules\Billing\Data\GatewayResult;
use App\Modules\Billing\Enums\PaymentProvider;
use App\Modules\Billing\Enums\PaymentStatus;
use App\Modules\Billing\Enums\PlanInterval;
use App\Modules\Billing\Enums\SubscriptionEventType;
use App\Modules\Billing\Enums\SubscriptionStatus;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\Models\SubscriptionEvent;
use App\Modules\Billing\Models\WebhookEvent;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class BillingService
{
    public function __construct(
        private readonly GatewayResolver $gateways,
        private readonly AuditLogger $audit,
    ) {}

    public function checkout(
        Tenant $tenant,
        Plan $plan,
        PaymentProvider $provider,
        string $intent,
    ): Checkout {
        $subscription = $tenant->subscription()->firstOrFail();
        $uuid = (string) Str::uuid();

        $payment = Payment::create([
            'uuid' => $uuid,
            'tenant_id' => $tenant->id,
            'subscription_id' => $subscription->id,
            'plan_id' => $plan->id,
            'provider' => $provider->value,
            'provider_payment_id' => 'pending_'.$uuid,
            'invoice_number' => $this->invoiceNumber($uuid),
            'amount' => $plan->price,
            'currency' => $plan->currency,
            'status' => PaymentStatus::Pending,
        ]);

        try {
            $checkout = $this->gateways->for($provider)->createCheckout($plan, $tenant, $intent, $payment->uuid);
        } catch (\Throwable $exception) {
            $payment->delete();

            throw $exception;
        }

        $payment->forceFill(['provider_payment_id' => $checkout->checkoutId])->save();
        $this->event($subscription, SubscriptionEventType::Created, [
            'payment_uuid' => $payment->uuid,
            'plan_code' => $plan->code,
            'intent' => $intent,
            'provider' => $provider->value,
        ]);

        return $checkout;
    }

    /**
     * @return array{status: string}
     */
    public function processWebhook(PaymentProvider $provider, GatewayResult $result): array
    {
        return DB::transaction(function () use ($provider, $result): array {
            $webhookEvent = WebhookEvent::firstOrCreate(
                [
                    'provider' => $provider->value,
                    'event_id' => $result->eventId,
                ],
                [
                    'tenant_id' => null,
                    'payload_json' => [
                        'payment_id' => $result->paymentId,
                        'payment_uuid' => $result->paymentUuid,
                        'status' => $result->status,
                        'plan_code' => $result->planCode,
                        'intent' => $result->intent,
                    ],
                ],
            );

            if (! $webhookEvent->wasRecentlyCreated) {
                return ['status' => 'duplicate'];
            }

            $payment = Payment::where('uuid', $result->paymentUuid)
                ->where('provider', $provider->value)
                ->first();

            if ($payment === null || $payment->status === PaymentStatus::Succeeded) {
                return ['status' => $payment === null ? 'ignored' : 'duplicate'];
            }

            $subscription = Subscription::where('id', $payment->subscription_id)->firstOrFail();
            $plan = Plan::where('code', $result->planCode)->first() ?? $payment->plan()->firstOrFail();

            $payment->forceFill([
                'provider_payment_id' => $result->paymentId !== '' ? $result->paymentId : $payment->provider_payment_id,
                'provider_event_id' => $result->eventId,
                'status' => $result->succeeded() ? PaymentStatus::Succeeded : PaymentStatus::Failed,
                'failure_reason' => $result->failureReason,
                'paid_at' => $result->succeeded() ? now() : null,
                'method' => $provider->value,
            ])->save();

            if ($result->succeeded()) {
                $this->activate($subscription, $plan, $result->intent, $payment, $result->eventId);
            } else {
                $this->fail($subscription, $payment, $result->failureReason ?? 'Payment failed.', $result->eventId);
            }

            return ['status' => 'processed'];
        });
    }

    public function cancel(Subscription $subscription, bool $immediate = false): void
    {
        $subscription->forceFill([
            'cancel_at_period_end' => ! $immediate,
            'canceled_at' => $immediate ? now() : null,
            'status' => $immediate ? SubscriptionStatus::Canceled : $subscription->status,
        ])->save();

        $this->event($subscription, SubscriptionEventType::Canceled, ['immediate' => $immediate]);
        $this->audit->record(AuditAction::SubscriptionUpdated, $subscription, ['action' => 'cancel', 'immediate' => $immediate]);
    }

    public function resume(Subscription $subscription): void
    {
        $subscription->forceFill([
            'cancel_at_period_end' => false,
            'canceled_at' => null,
            'status' => SubscriptionStatus::Active,
        ])->save();

        $this->event($subscription, SubscriptionEventType::Resumed, []);
        $this->audit->record(AuditAction::SubscriptionUpdated, $subscription, ['action' => 'resume']);
    }

    public function expireGracePeriods(): int
    {
        $expired = 0;

        Subscription::where('status', SubscriptionStatus::PastDue)
            ->whereNotNull('grace_until')
            ->where('grace_until', '<=', now())
            ->orderBy('id')
            ->chunkById(100, function ($subscriptions) use (&$expired): void {
                foreach ($subscriptions as $subscription) {
                    /** @var Subscription $subscription */
                    $subscription->forceFill([
                        'status' => SubscriptionStatus::Expired,
                        'grace_until' => null,
                    ])->save();
                    $this->event($subscription, SubscriptionEventType::Expired, ['reason' => 'grace_period_elapsed']);
                    $expired++;
                }
            });

        return $expired;
    }

    private function activate(
        Subscription $subscription,
        Plan $plan,
        string $intent,
        Payment $payment,
        string $eventId,
    ): void {
        $start = $subscription->current_period_start?->copy() ?? now();
        if ($intent === 'renew') {
            $start = max(now(), $subscription->current_period_end ?? now())->copy();
        }

        $end = $plan->interval === PlanInterval::Yearly
            ? $start->copy()->addYear()
            : $start->copy()->addMonth();

        $subscription->forceFill([
            'plan_id' => $plan->id,
            'status' => SubscriptionStatus::Active,
            'provider' => $payment->provider,
            'provider_subscription_id' => $payment->provider_payment_id,
            'current_period_start' => $start,
            'current_period_end' => $end,
            'grace_until' => null,
            'cancel_at_period_end' => false,
            'canceled_at' => null,
        ])->save();

        $payment->forceFill(['period_start' => $start, 'period_end' => $end])->save();

        $type = match ($intent) {
            'renew' => SubscriptionEventType::Renewed,
            'upgrade' => SubscriptionEventType::Upgraded,
            'downgrade' => SubscriptionEventType::Downgraded,
            default => SubscriptionEventType::Activated,
        };

        $this->event($subscription, $type, [
            'plan_code' => $plan->code,
            'payment_uuid' => $payment->uuid,
            'intent' => $intent,
        ], $eventId);

        $this->event($subscription, SubscriptionEventType::PaymentSucceeded, [
            'payment_uuid' => $payment->uuid,
            'amount' => $payment->amount,
            'currency' => $payment->currency,
        ]);

        $this->audit->record(AuditAction::SubscriptionUpdated, $subscription, [
            'action' => $type->value,
            'plan_code' => $plan->code,
        ]);
    }

    private function fail(Subscription $subscription, Payment $payment, string $reason, string $eventId): void
    {
        $grace = now()->addDays((int) config('foldersync.billing.grace_days', 3));

        $subscription->forceFill([
            'status' => SubscriptionStatus::PastDue,
            'grace_until' => $grace,
        ])->save();

        $this->event($subscription, SubscriptionEventType::PaymentFailed, [
            'payment_uuid' => $payment->uuid,
            'reason' => $reason,
        ], $eventId);
        $this->event($subscription, SubscriptionEventType::GraceStarted, [
            'grace_until' => $grace->toIso8601String(),
        ]);

        $this->audit->record(AuditAction::SubscriptionUpdated, $subscription, [
            'action' => 'payment_failed',
            'reason' => $reason,
        ]);
    }

    private function event(
        Subscription $subscription,
        SubscriptionEventType $type,
        array $payload,
        ?string $eventId = null,
    ): void {
        SubscriptionEvent::create([
            'tenant_id' => $subscription->tenant_id,
            'subscription_id' => $subscription->id,
            'type' => $type,
            'payload_json' => $payload ?: null,
            'provider' => $subscription->provider,
            'provider_event_id' => $eventId,
        ]);
    }

    private function invoiceNumber(string $uuid): string
    {
        return sprintf(
            '%s-%s-%s',
            strtoupper((string) config('foldersync.billing.invoice_prefix', 'FS')),
            now()->format('Ym'),
            strtoupper(substr($uuid, 0, 8)),
        );
    }
}
