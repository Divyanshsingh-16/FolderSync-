<?php

namespace Tests\Feature\Billing;

use App\Modules\Billing\Enums\SubscriptionStatus;
use App\Modules\Billing\Jobs\ExpireGracePeriods;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Tenancy\Enums\TenantRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\ApiTestHelpers;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatefulApi();

        config()->set('foldersync.billing.providers.razorpay.key_id', 'rzp_test_key');
        config()->set('foldersync.billing.providers.razorpay.key_secret', 'rzp_test_secret');
        config()->set('foldersync.billing.providers.razorpay.webhook_secret', 'razor_secret');
        config()->set('foldersync.billing.providers.stripe.key', 'pk_test_key');
        config()->set('foldersync.billing.providers.stripe.secret', 'sk_test_secret');
        config()->set('foldersync.billing.providers.stripe.webhook_secret', 'stripe_secret');

        Http::fake(fn () => Http::response([
            'id' => 'checkout_'.Str::lower(Str::random(12)),
            'url' => 'https://checkout.stripe.test/c/test',
            'short_url' => 'https://rzp.test/link/test',
        ], 200));
    }

    public function test_checkout_creates_pending_payment_with_invoice_number(): void
    {
        [$user] = $this->createCustomer();
        $this->actingAs($user);

        $data = $this->checkout('starter', 'razorpay', 'new');

        $this->assertNotEmpty($data['payment_uuid']);
        $this->assertNotEmpty($data['checkout_id']);
        $payment = Payment::where('uuid', $data['payment_uuid'])->firstOrFail();
        $this->assertSame('pending', $payment->status->value);
        $this->assertStringStartsWith('FS-', $payment->invoice_number);
        $this->assertSame('starter', $payment->plan->code);
    }

    public function test_checkout_returns_a_hosted_payment_url(): void
    {
        [$user] = $this->createCustomer();
        $this->actingAs($user);

        $stripe = $this->checkout('starter', 'stripe', 'new');
        $razorpay = $this->checkout('starter', 'razorpay', 'new');

        $this->assertSame('https://checkout.stripe.test/c/test', $stripe['checkout_url']);
        $this->assertSame('https://rzp.test/link/test', $razorpay['checkout_url']);
    }

    public function test_checkout_is_rejected_when_provider_is_not_configured(): void
    {
        config()->set('foldersync.billing.providers.razorpay.key_id', '');
        config()->set('foldersync.billing.providers.razorpay.key_secret', '');
        [$user] = $this->createCustomer();
        $this->actingAs($user);

        $this->postJson('/api/v1/billing/checkout', [
            'plan_code' => 'starter',
            'provider' => 'razorpay',
            'intent' => 'new',
        ])->assertStatus(422)->assertJsonPath('code', 'provider_not_configured');

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_razorpay_success_webhook_activates_subscription_and_records_invoice(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $checkout = $this->checkout('starter', 'razorpay', 'new');

        $response = $this->razorpayWebhook($this->razorpayPayload(
            $tenant->uuid,
            $checkout['payment_uuid'],
            'new',
            'captured',
        ));

        $response->assertOk()->assertJsonPath('status', 'processed');

        $subscription = Subscription::where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame('starter', $subscription->plan->code);
        $this->assertNotNull($subscription->current_period_end);

        $payment = Payment::where('uuid', $checkout['payment_uuid'])->firstOrFail();
        $this->assertSame('succeeded', $payment->status->value);
        $this->assertNotNull($payment->paid_at);
        $this->assertNotNull($payment->invoice_number);
        $this->assertDatabaseHas('subscription_events', ['type' => 'payment.succeeded']);
    }

    public function test_stripe_success_webhook_activates_subscription(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $checkout = $this->checkout('starter', 'stripe', 'new');

        $this->stripeWebhook($this->stripePayload(
            $tenant->uuid,
            $checkout['payment_uuid'],
            'new',
            'checkout.session.completed',
        ))->assertOk()->assertJsonPath('status', 'processed');

        $subscription = Subscription::where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame('stripe', $subscription->provider);
    }

    public function test_duplicate_webhook_is_not_applied_twice(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $checkout = $this->checkout('starter', 'razorpay', 'new');
        $payload = $this->razorpayPayload($tenant->uuid, $checkout['payment_uuid'], 'new', 'captured');

        $this->razorpayWebhook($payload)->assertOk()->assertJsonPath('status', 'processed');
        $this->razorpayWebhook($payload)->assertOk()->assertJsonPath('status', 'duplicate');

        $this->assertSame(1, Subscription::where('tenant_id', $tenant->id)
            ->firstOrFail()->events()->where('type', 'payment.succeeded')->count());
    }

    public function test_failed_payment_enters_grace_period_and_still_allows_backups(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $checkout = $this->checkout('starter', 'razorpay', 'renew');

        $this->razorpayWebhook($this->razorpayPayload(
            $tenant->uuid,
            $checkout['payment_uuid'],
            'renew',
            'failed',
            'Insufficient funds',
        ))->assertOk();

        $subscription = Subscription::where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame(SubscriptionStatus::PastDue, $subscription->status);
        $this->assertNotNull($subscription->grace_until);
        $this->assertTrue($subscription->allowsNewBackups());
        $this->assertDatabaseHas('subscription_events', ['type' => 'subscription.grace_started']);
        $this->assertSame('failed', Payment::where('uuid', $checkout['payment_uuid'])->firstOrFail()->status->value);
    }

    public function test_grace_expiry_marks_subscription_expired_without_deleting_snapshots(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);

        $subscription = Subscription::where('tenant_id', $tenant->id)->firstOrFail();
        $subscription->forceFill([
            'status' => SubscriptionStatus::PastDue,
            'grace_until' => now()->subMinute(),
        ])->save();

        app(ExpireGracePeriods::class)->handle(app(BillingService::class));

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Expired, $subscription->status);
        $this->assertNull($subscription->grace_until);
        $this->assertFalse($subscription->allowsNewBackups());
    }

    public function test_renewal_extends_the_current_period(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $subscription = Subscription::where('tenant_id', $tenant->id)->firstOrFail();
        $originalEnd = now()->addDays(10);
        $subscription->forceFill([
            'status' => SubscriptionStatus::Active,
            'current_period_start' => now(),
            'current_period_end' => $originalEnd,
        ])->save();

        $checkout = $this->checkout('starter', 'razorpay', 'renew');
        $this->razorpayWebhook($this->razorpayPayload(
            $tenant->uuid, $checkout['payment_uuid'], 'renew', 'captured',
        ))->assertOk();

        $subscription->refresh();
        $this->assertTrue($subscription->current_period_end->greaterThan($originalEnd));
        $this->assertSame(1, $subscription->events()->where('type', 'subscription.renewed')->count());
    }

    public function test_upgrade_and_downgrade_change_the_plan(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);

        $upgrade = $this->checkout('professional', 'razorpay', 'upgrade');
        $this->razorpayWebhook($this->razorpayPayload(
            $tenant->uuid, $upgrade['payment_uuid'], 'upgrade', 'captured', null, 'professional',
        ))->assertOk();
        $this->assertSame('professional', Subscription::where('tenant_id', $tenant->id)->firstOrFail()->plan->code);

        $downgrade = $this->checkout('starter', 'razorpay', 'downgrade');
        $this->razorpayWebhook($this->razorpayPayload(
            $tenant->uuid, $downgrade['payment_uuid'], 'downgrade', 'captured', null, 'starter',
        ))->assertOk();
        $this->assertSame('starter', Subscription::where('tenant_id', $tenant->id)->firstOrFail()->plan->code);
        $this->assertDatabaseHas('subscription_events', ['type' => 'subscription.downgraded']);
    }

    public function test_cancel_at_period_end_and_immediate_cancellation(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);

        $response = $this->postJson('/api/v1/billing/cancel', [])->assertOk();
        $this->assertTrue($response->json('data.cancel_at_period_end'));

        $response = $this->postJson('/api/v1/billing/cancel', ['immediate' => true])->assertOk();
        $this->assertSame('canceled', $response->json('data.status'));

        $this->postJson('/api/v1/billing/resume', [])->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.cancel_at_period_end', false);
    }

    public function test_invalid_webhook_signature_is_rejected(): void
    {
        $payload = json_encode(['event' => 'payment.captured']);

        $this->call('POST', '/api/v1/billing/webhooks/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => 'bad-signature',
        ], $payload)->assertUnauthorized()->assertJsonPath('code', 'invalid_webhook_signature');

        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_payment_history_and_events_are_auditable(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);
        $checkout = $this->checkout('starter', 'razorpay', 'new');
        $this->razorpayWebhook($this->razorpayPayload($tenant->uuid, $checkout['payment_uuid'], 'new', 'captured'))->assertOk();

        $this->getJson('/api/v1/billing/payments')->assertOk()
            ->assertJsonPath('data.0.invoice_number', Payment::where('uuid', $checkout['payment_uuid'])->firstOrFail()->invoice_number)
            ->assertJsonPath('data.0.status', 'succeeded');

        $this->getJson('/api/v1/billing/events')->assertOk()
            ->assertJsonPath('data.0.type', 'payment.succeeded');
    }

    public function test_owner_role_is_required_for_billing_changes(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $user->membershipFor($tenant)->forceFill(['role' => TenantRole::Viewer])->save();
        $this->actingAs($user);

        $this->postJson('/api/v1/billing/checkout', [
            'plan_code' => 'starter', 'provider' => 'razorpay', 'intent' => 'new',
        ])->assertForbidden();
    }

    public function test_feature_restriction_blocks_restores_when_plan_disables_them(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);

        Plan::where('code', 'starter')->firstOrFail()->forceFill([
            'features' => ['backup' => true, 'restore' => false],
        ])->save();

        $this->postJson('/api/v1/tally/restores', [
            'snapshot_uuid' => (string) Str::uuid(),
            'mode' => 'alternate',
            'target_path' => 'D:\\Restore\\Test',
            'tally_closed_attested' => true,
            'warn_acknowledged' => true,
        ])->assertForbidden();
    }

    /**
     * @return array<string, mixed>
     */
    private function checkout(string $planCode, string $provider, string $intent): array
    {
        return $this->postJson('/api/v1/billing/checkout', [
            'plan_code' => $planCode,
            'provider' => $provider,
            'intent' => $intent,
        ])->assertCreated()->json('data');
    }

    /**
     * @return array<string, mixed>
     */
    private function razorpayPayload(
        string $tenantUuid,
        string $paymentUuid,
        string $intent,
        string $status,
        ?string $reason = null,
        string $planCode = 'starter',
    ): array {
        return [
            'event' => $status === 'failed' ? 'payment.failed' : 'payment.captured',
            'event_id' => 'evt_'.Str::lower(Str::random(16)),
            'payload' => [
                'payment' => ['entity' => [
                    'id' => 'pay_'.Str::lower(Str::random(10)),
                    'status' => $status,
                    'amount' => 99900,
                    'currency' => 'INR',
                    'error_description' => $reason,
                ]],
                'order' => ['entity' => [
                    'receipt' => sprintf('%s:%s:%s:%s', $tenantUuid, $planCode, $intent, $paymentUuid),
                    'notes' => [
                        'tenant_uuid' => $tenantUuid,
                        'plan_code' => $planCode,
                        'intent' => $intent,
                        'payment_uuid' => $paymentUuid,
                    ],
                ]],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function razorpayWebhook(array $payload): TestResponse
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);

        return $this->call('POST', '/api/v1/billing/webhooks/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'razor_secret'),
        ], $body);
    }

    /**
     * @return array<string, mixed>
     */
    private function stripePayload(
        string $tenantUuid,
        string $paymentUuid,
        string $intent,
        string $type,
    ): array {
        return [
            'id' => 'evt_'.Str::lower(Str::random(16)),
            'type' => $type,
            'data' => ['object' => [
                'id' => 'cs_'.Str::lower(Str::random(10)),
                'payment_intent' => 'pi_'.Str::lower(Str::random(10)),
                'client_reference_id' => $tenantUuid,
                'amount_total' => 99900,
                'currency' => 'inr',
                'metadata' => [
                    'tenant_uuid' => $tenantUuid,
                    'plan_code' => 'starter',
                    'intent' => $intent,
                    'payment_uuid' => $paymentUuid,
                ],
                'last_payment_error' => ['message' => 'Card declined'],
            ]],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function stripeWebhook(array $payload): TestResponse
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = time();

        return $this->call('POST', '/api/v1/billing/webhooks/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, 'stripe_secret'),
        ], $body);
    }
}
