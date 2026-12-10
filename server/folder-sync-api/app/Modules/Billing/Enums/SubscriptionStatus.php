<?php

namespace App\Modules\Billing\Enums;

enum SubscriptionStatus: string
{
    case Trialing = 'trialing';
    case Active = 'active';
    case PastDue = 'past_due';
    case Canceled = 'canceled';
    case Expired = 'expired';

    public function allowsNewBackups(): bool
    {
        return in_array($this, [self::Trialing, self::Active], true);
    }
}
