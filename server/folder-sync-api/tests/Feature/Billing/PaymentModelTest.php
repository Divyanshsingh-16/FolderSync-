<?php

namespace Tests\Feature\Billing;

use App\Modules\Billing\Enums\PaymentStatus;
use App\Modules\Billing\Models\Payment;
use App\Modules\Tenancy\Context\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_payment_is_scoped_to_the_subscription_tenant(): void
    {
        $payment = Payment::factory()->create();

        $this->assertSame($payment->subscription->tenant_id, $payment->tenant_id);
        $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);

        app(TenantContext::class)->set($payment->tenant);
        $this->assertSame($payment->id, Payment::firstOrFail()->id);

        app(TenantContext::class)->forget();
    }

    public function test_a_failed_payment_has_no_paid_at_timestamp(): void
    {
        $payment = Payment::factory()->failed()->create();

        $this->assertSame(PaymentStatus::Failed, $payment->status);
        $this->assertNull($payment->paid_at);
    }
}
