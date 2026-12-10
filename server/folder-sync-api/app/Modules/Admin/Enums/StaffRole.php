<?php

namespace App\Modules\Admin\Enums;

enum StaffRole: string
{
    case Admin = 'admin';
    case Support = 'support';
    case Analyst = 'analyst';

    public function canManage(): bool
    {
        return $this === self::Admin;
    }

    public function canSupport(): bool
    {
        return in_array($this, [self::Admin, self::Support], true);
    }
}
