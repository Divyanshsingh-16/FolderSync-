<?php

namespace App\Modules\Billing\Http\Controllers\Api\V1;

use App\Modules\Billing\Enums\PaymentProvider;
use App\Modules\Billing\Http\Requests\StoreCheckoutRequest;
use App\Modules\Billing\Http\Resources\PaymentResource;
use App\Modules\Billing\Http\Resources\SubscriptionEventResource;
use App\Modules\Billing\Http\Resources\SubscriptionResource;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\Models\SubscriptionEvent;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Services\ActiveTenantResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class BillingController
{
    public function __construct(
        private readonly ActiveTenantResolver $tenants,
        private readonly BillingService $billing,
    ) {}

    public function checkout(StoreCheckoutRequest $request): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());
        $this->authorizeBilling($tenant);
        $data = $request->validated();

        $plan = Plan::where('code', $data['plan_code'])->where('active', true)->firstOrFail();
        $checkout = $this->billing->checkout(
            $tenant,
            $plan,
            PaymentProvider::from($data['provider']),
            (string) $data['intent'],
        );

        return response()->json(['data' => $checkout->toArray()], 201);
    }

    public function cancel(Request $request): SubscriptionResource
    {
        $tenant = $this->tenants->resolve($request->user());
        $subscription = $this->subscriptionFor($tenant);
        $this->billing->cancel($subscription, $request->boolean('immediate'));

        return new SubscriptionResource($subscription->refresh()->load(['plan', 'storageUsage']));
    }

    public function resume(Request $request): SubscriptionResource
    {
        $tenant = $this->tenants->resolve($request->user());
        $subscription = $this->subscriptionFor($tenant);
        $this->billing->resume($subscription);

        return new SubscriptionResource($subscription->refresh()->load(['plan', 'storageUsage']));
    }

    public function payments(Request $request): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());

        return PaymentResource::collection(
            Payment::where('tenant_id', $tenant->id)->with('plan')->orderByDesc('id')->get()
        )->response();
    }

    public function events(Request $request): JsonResponse
    {
        $tenant = $this->tenants->resolve($request->user());

        return SubscriptionEventResource::collection(
            SubscriptionEvent::where('tenant_id', $tenant->id)->orderByDesc('id')->get()
        )->response();
    }

    private function subscriptionFor(Tenant $tenant): Subscription
    {
        $subscription = Subscription::where('tenant_id', $tenant->id)->firstOrFail();
        $this->authorizeBilling($tenant);

        return $subscription;
    }

    private function authorizeBilling(Tenant $tenant): void
    {
        $subscription = Subscription::where('tenant_id', $tenant->id)->firstOrFail();
        Gate::authorize('manageBilling', $subscription);
    }
}
