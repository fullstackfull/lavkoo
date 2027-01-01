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
}
