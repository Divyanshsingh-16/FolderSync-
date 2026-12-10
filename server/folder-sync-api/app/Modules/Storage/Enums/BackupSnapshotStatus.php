<?php

namespace App\Modules\Storage\Enums;

enum BackupSnapshotStatus: string
{
    case Active = 'active';
    case Expired = 'expired';
    case LegalHold = 'legal_hold';
    case Purging = 'purging';
    case Purged = 'purged';

    public function isRetained(): bool
    {
        return in_array($this, [self::Active, self::Expired, self::LegalHold], true);
    }
}
