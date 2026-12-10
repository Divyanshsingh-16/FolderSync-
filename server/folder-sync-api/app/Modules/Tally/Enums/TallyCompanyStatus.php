<?php

namespace App\Modules\Tally\Enums;

enum TallyCompanyStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
}
