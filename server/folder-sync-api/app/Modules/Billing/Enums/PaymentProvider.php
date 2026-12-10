<?php

namespace App\Modules\Billing\Enums;

enum PaymentProvider: string
{
    case Razorpay = 'razorpay';
    case Stripe = 'stripe';
}
