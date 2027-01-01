<?php

namespace App\Services\Payments\Settlements\Enums;

/** A profile is worked out by one person and agreed to by another before any payment points at it. */
enum ProfileState: string
{
    case Draft = 'draft';
    case Proposed = 'proposed';
    case Approved = 'approved';

    public function inWords(): string
    {
        return translate('settlement_profile_' . $this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Draft => 'neutral',
            self::Proposed => 'warning',
            self::Approved => 'success',
        };
    }
}
