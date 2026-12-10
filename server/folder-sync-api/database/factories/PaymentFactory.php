<?php

namespace Database\Factories;

use App\Modules\Billing\Enums\PaymentStatus;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'subscription_id' => Subscription::factory(),
            'provider' => 'manual',
            'provider_payment_id' => 'pay_'.fake()->unique()->numerify('########'),
            'invoice_number' => null,
            'amount' => 999.00,
            'currency' => 'INR',
            'status' => PaymentStatus::Succeeded,
            'method' => 'card',
            'paid_at' => now(),
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Payment $payment): void {
            $payment->tenant_id ??= $payment->subscription->tenant_id;
        });
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Failed,
            'paid_at' => null,
        ]);
    }
}
