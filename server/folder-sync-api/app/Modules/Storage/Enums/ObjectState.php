<?php

namespace App\Modules\Storage\Enums;

enum ObjectState: string
{
    case Pending = 'pending';
    case Available = 'available';
    case Verifying = 'verifying';
    case Failed = 'failed';
    case Deleted = 'deleted';
}
