<?php

namespace App\Services\Odoo\Data;

use App\Enums\Odoo\OdooDomain;

/**
 * Something that happened in the shop and may be told to Odoo. The pair of `name` and `of` (with its version) is told once, however often it is recorded.
 */
final readonly class ShopEvent
{
    /**
     * @param string $orderedBy events of one value are handled one after the other, in the order they were recorded
     * @param array<string, mixed> $facts only what the record itself will not say any more when the event is handled
     */
    public function __construct(
        public OdooDomain $domain,
        public string $name,
        public LocalRef $of,
        public string $orderedBy = '',
        public ?string $storefrontCountry = null,
        public ?int $legalEntityId = null,
        public string $channel = '',
        public array $facts = [],
    ) {
    }
}
