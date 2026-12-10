<?php

namespace App\Modules\Tally\Enums;

enum RestoreStatus: string
{
    case Pending = 'pending';
    case Preparing = 'preparing';
    case Completed = 'completed';
    case Failed = 'failed';
}
