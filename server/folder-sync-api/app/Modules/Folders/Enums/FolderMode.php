<?php

namespace App\Modules\Folders\Enums;

enum FolderMode: string
{
    /** Historical recovery points only; never propagates changes or deletes. */
    case Backup = 'backup';

    /** Two-way synchronization with explicit conflict detection. */
    case Sync = 'sync';
}
