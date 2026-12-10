<?php

namespace App\Modules\Storage\Enums;

enum BackupJobStatus: string
{
    case Open = 'open';
    case Uploading = 'uploading';
    case Completing = 'committing';
    case Completed = 'completed';
    case Failed = 'failed';
    case Aborted = 'aborted';
    case Expired = 'expired';
}
