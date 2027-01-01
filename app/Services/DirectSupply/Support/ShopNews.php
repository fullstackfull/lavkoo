<?php

namespace App\Services\DirectSupply\Support;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\ShopEvent;

/** Hands an event to the outbox of the shop, in the transaction it happens in. Where no outbox is installed there is nobody to tell and nothing is done. */
class ShopNews
{
    public const REQUEST_READY = 'dropship.request_ready';
    public const REQUEST_CALLED_OFF = 'dropship.request_called_off';
    public const BILL_APPROVED = 'purchasing.supplier_bill_approved';
    public const PURCHASE_ORDERED = 'purchasing.order_placed';

    /** @param array<string, mixed> $facts */
    public function tell(OdooDomain $domain, string $name, LocalRef $of, string $orderedBy, ?string $country, ?int $company, string $channel = '', array $facts = []): void
    {
        if (!app()->bound(ShopOutbox::class)) {
            return;
        }
        app(ShopOutbox::class)->record(event: new ShopEvent(
            domain: $domain, name: $name, of: $of, orderedBy: $orderedBy, storefrontCountry: $country === '' ? null : $country, legalEntityId: $company, channel: $channel, facts: $facts,
        ));
    }
}
