<?php

namespace App\Modules\Storage\Enums;

enum ObjectLocation: string
{
    case Primary = 'primary';
    case S3 = 's3';
}
