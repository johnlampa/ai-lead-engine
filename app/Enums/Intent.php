<?php

namespace App\Enums;

enum Intent: string
{
    case Tenant = 'tenant';
    case Owner = 'owner';
    case Maintenance = 'maintenance';
    case Other = 'other';

    public function team(): string
    {
        return match ($this) {
            self::Tenant => 'Leasing',
            self::Owner => 'Owner services',
            self::Maintenance => 'Maintenance',
            self::Other => 'Front desk',
        };
    }

    /** Maintenance requests and spam never belong in the sales pipeline. */
    public function belongsInCrm(): bool
    {
        return in_array($this, [self::Tenant, self::Owner], true);
    }
}
