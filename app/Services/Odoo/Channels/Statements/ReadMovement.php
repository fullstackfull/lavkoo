<?php

namespace App\Services\Odoo\Channels\Statements;

use App\Services\Odoo\Channels\MovementKind;

/** One amount a file names, before anything is written down. */
final readonly class ReadMovement
{
    public function __construct(
        public int $line,
        public string $number,
        public string $label,
        public string $amount,
        public string $currency,
        public ?MovementKind $kind,
        public ?MovementKind $taxOf,
        public string $alikeKey,
        public ?string $day = null,
        public ?string $order = null,
        public ?string $package = null,
        public ?string $item = null,
        public ?string $sku = null,
        public ?string $fulfilledBy = null,
        public ?string $fundedBy = null,
        public ?string $taxInside = null,
        public ?string $payout = null,
        public ?string $originalCurrency = null,
        public ?string $originalAmount = null,
        public ?string $providerRate = null,
    ) {
    }
}
