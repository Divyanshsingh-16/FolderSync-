<?php

namespace App\Modules\Billing\Enums;

enum PlanInterval: string
{
    case Monthly = 'monthly';
    case Yearly = 'yearly';
}
