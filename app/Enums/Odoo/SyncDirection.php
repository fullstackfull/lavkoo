<?php

namespace App\Enums\Odoo;

enum SyncDirection: string
{
    case Off = 'off';
    case FromOdoo = 'from_odoo';
    case ToOdoo = 'to_odoo';
    case Both = 'both';

    public function reads(): bool
    {
        return $this === self::FromOdoo || $this === self::Both;
    }

    public function writes(): bool
    {
        return $this === self::ToOdoo || $this === self::Both;
    }
}
