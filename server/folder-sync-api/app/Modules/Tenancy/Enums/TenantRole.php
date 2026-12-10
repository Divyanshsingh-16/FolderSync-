<?php

namespace App\Modules\Tenancy\Enums;

enum TenantRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Operator = 'operator';
    case Viewer = 'viewer';

    public function canManageTenant(): bool
    {
        return in_array($this, [self::Owner, self::Admin], true);
    }

    public function canManageMembers(): bool
    {
        return in_array($this, [self::Owner, self::Admin], true);
    }

    public function canOperateBackups(): bool
    {
        return $this !== self::Viewer;
    }

    public function canManageBilling(): bool
    {
        return $this === self::Owner;
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
