<?php

namespace App\Modules\Billing\Enums;

enum SubscriptionEventType: string
{
    case Created = 'subscription.created';
    case Activated = 'subscription.activated';
    case Renewed = 'subscription.renewed';
    case Upgraded = 'subscription.upgraded';
    case Downgraded = 'subscription.downgraded';
    case PaymentSucceeded = 'payment.succeeded';
    case PaymentFailed = 'payment.failed';
    case GraceStarted = 'subscription.grace_started';
    case Canceled = 'subscription.canceled';
    case Resumed = 'subscription.resumed';
    case Expired = 'subscription.expired';
}
