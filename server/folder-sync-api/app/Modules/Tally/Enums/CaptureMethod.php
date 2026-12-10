<?php

namespace App\Modules\Tally\Enums;

enum CaptureMethod: string
{
    case Vss = 'vss';
    case StrictClosed = 'strict_closed';
    case VerifiedNativeExport = 'verified_native_export';
    case PlainFolder = 'plain_folder';

    public function consistencyNote(): string
    {
        return match ($this) {
            self::Vss => 'Point-in-time VSS image; application consistency not proven for Tally.',
            self::StrictClosed => 'Tally closed during capture; consistent file set.',
            self::VerifiedNativeExport => 'Tally-native export verified for this version.',
            self::PlainFolder => 'Filesystem-level copy; no application consistency guarantee.',
        };
    }
}
