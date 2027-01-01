<?php

namespace App\Services\Odoo\Documents\Tills;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Engine\Installation;
use Carbon\CarbonInterface;

/** Notes that a day of the tills is over. The tickets in it are the version, so a ticket that came late is another event. */
class RecordsTillDays
{
    public const CLOSED = 'till.day_closed';

    public function __construct(
        private readonly Installation $installation,
        private readonly TicketsOfADay $tickets,
        private readonly ShopOutbox $outbox,
    ) {
    }

    public function since(CarbonInterface $moment): void
    {
        if (!$this->installation->isOn()) {
            return;
        }
        foreach ($this->tickets->closedSince(moment: $moment) as $closed) {
            $ids = $this->tickets->idsOf(country: $closed->country, legalEntityId: $closed->company, day: $closed->day, currency: $closed->currency);
            $this->outbox->record(new ShopEvent(
                domain: OdooDomain::Invoicing,
                name: self::CLOSED,
                of: new LocalRef(type: TillDays::TYPE, id: "{$closed->day}.{$closed->currency}", version: hash('sha256', implode(',', $ids) . "/{$closed->country}/{$closed->company}")),
                storefrontCountry: $closed->country,
                legalEntityId: $closed->company,
            ));
        }
    }
}
