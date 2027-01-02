<?php

namespace App\Services\Odoo\Channels;

enum SourceKind: string
{
    case Marketplace = 'marketplace';
    case Gateway = 'gateway';
    case Carrier = 'carrier';

    public function inWords(): string
    {
        return translate('money_source_' . $this->value);
    }

    /** Whether this part settles what the source says. A gateway is settled by the payments and a shipping company on the page of its account, where the statements are kept. */
    public function isSettledHere(): bool
    {
        return $this === self::Marketplace;
    }
}
