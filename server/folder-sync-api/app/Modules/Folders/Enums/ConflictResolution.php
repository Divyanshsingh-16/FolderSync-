<?php

namespace App\Modules\Folders\Enums;

enum ConflictResolution: string
{
    case KeepLocal = 'keep_local';
    case KeepRemote = 'keep_remote';
    case LaterVersion = 'later_version';
}
