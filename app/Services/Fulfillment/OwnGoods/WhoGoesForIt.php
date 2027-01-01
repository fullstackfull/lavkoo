<?php

namespace App\Services\Fulfillment\OwnGoods;

use App\Enums\Fulfillment\ParcelJob;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\Fulfillment\Decision\Returns\WayBack;
use App\Services\Fulfillment\Decision\Returns\WhoBringsItBack;
use App\Services\Fulfillment\Depots\NotDone;

/**
 * Asks the owner's rules who goes for goods that come back, before the company that brought them is asked to. Another company that was chosen never heard of the
 * parcel, and no connector here takes goods it did not bring, so that ask waits for a person and says so.
 */
class WhoGoesForIt
{
    public function __construct(private readonly WhoBringsItBack $rules)
    {
    }

    /**
     * @param int $nth which time something of this shipment is asked back: until it is asked, the same number is the same decision
     * @param array<int, int> $units by order line; empty for all that is still out
     * @return WayBack|null null while the owner's rules are off
     *
     * @throws NotDone where it waits, with every reason
     */
    public function mustBeWhoBroughtIt(ProviderFulfillment $shipment, ParcelJob $job, int $nth, array $units, ?string $service, bool $isByAPerson): ?WayBack
    {
        $way = $this->rules->ask(shipment: $shipment, job: $job, reference: $job->value . '-' . $nth, units: $units, broughtByService: $service ?: null, isByAPerson: $isByAPerson);
        if ($way === null) {
            return null;
        }
        if (!$way->mayBeAsked()) {
            throw new NotDone(implode(' ', array_map(static fn (Reason $reason): string => $reason->text(), $way->waitsFor)));
        }
        if (!$way->isByWhoBroughtIt) {
            throw new NotDone((new Reason(key: 'another_company_is_to_bring_this_back_so_arrange_it_there', with: ['company' => $way->answer->chosen->name]))->text());
        }

        return $way;
    }

    /** In the transaction that writes the ask down: what the owner changes from then on concerns other parcels. */
    public function noteAsked(?WayBack $way): void
    {
        $way === null || $this->rules->noteAsked($way);
    }
}
