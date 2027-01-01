<?php

namespace App\Services\Odoo\Data;

/**
 * What one side says about one event or one line of it. Rows of the same `event` are compared; an amount alone never ties two rows.
 *
 * `side` is one of: shop, channel, supplier, carrier, gateway, bank, odoo.
 */
final readonly class MatchingRow
{
    /**
     * @param string $amount signed decimal in `currency`
     * @param array<string, string> $figures further amounts by name (net, tax, fee, quantity, open), decimals as strings
     */
    public function __construct(
        public string $side,
        public string $event,
        public string $reference,
        public string $currency,
        public string $amount,
        public string $happenedOn,
        public array $figures = [],
        public ?LocalRef $local = null,
        public ?RemoteRef $remote = null,
        public bool $isFinal = true,
    ) {
    }
}
