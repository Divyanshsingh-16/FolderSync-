<?php

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Billing\Models\Subscription;

final class SubscriptionPolicy
{
    public function view(User $user, Subscription $subscription): bool
    {
        return $user->membershipFor($subscription->tenant) !== null;
    }

    public function manageBilling(User $user, Subscription $subscription): bool
    {
        return $user->membershipFor($subscription->tenant)?->role->canManageBilling() ?? false;
    }
}
