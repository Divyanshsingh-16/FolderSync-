<?php

namespace App\Modules\Folders\Enums;

enum ConflictPolicy: string
{
    /** Abort with a conflict record; nothing is overwritten. */
    case Fail = 'fail';

    /** Restore into a new folder instead of touching the target. */
    case NewFolder = 'new_folder';

    /** Replace only after the customer explicitly confirms. */
    case ReplaceAfterConfirmation = 'replace_after_confirmation';
}
