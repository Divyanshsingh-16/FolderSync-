<?php

namespace App\Modules\Devices\Enums;

enum DeviceStatus: string
{
    case Active = 'active';
    case Revoked = 'revoked';
}
