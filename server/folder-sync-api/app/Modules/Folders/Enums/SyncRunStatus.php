<?php

namespace App\Modules\Folders\Enums;

enum SyncRunStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case ConflictsFound = 'conflicts_found';
    case Completed = 'completed';
    case Failed = 'failed';
}
