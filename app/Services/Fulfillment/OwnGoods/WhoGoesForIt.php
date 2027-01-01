<?php

namespace App\Services\Fulfillment\OwnGoods;

use App\Enums\Fulfillment\ParcelJob;
use App\Models\ProviderFulfillment;
use App\Models\WhoShipsReturn;
use App\Services\Fulfillment\Decision\Data\ManualChoice;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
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
        $way = $this->rules->ask(shipment: $shipment, job: $job, reference: self::nameOf($job, $nth), units: $units, broughtByService: $service ?: null, isByAPerson: $isByAPerson);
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

    /** Whether a person may name the company for one return here, with the reason kept. */
    public function mayBeChosen(): bool
    {
        return $this->rules->keepsWhy();
    }

    public function chosenByHand(ProviderFulfillment $shipment, ParcelJob $job, int $nth): ?WhoShipsReturn
    {
        return $this->rules->chosenByHand($shipment, self::nameOf($job, $nth));
    }

    /**
     * A person names the company for the next return of this shipment, or leaves it to the rules again. No company hears of it: the return is asked for afterwards,
     * and that ask reads this choice before any rule.
     *
     * @param array<int, int> $units by order line
     *
     * @throws NotDone with every reason
     */
    public function choose(ProviderFulfillment $shipment, ParcelJob $job, int $nth, array $units, ?ManualChoice $choice, string $why): void
    {
        $this->mayBeChosen() || throw new NotDone(translate('who_ships_for_whom_is_switched_off'));
        try {
            $choice === null ? $this->rules->leaveToTheRules($shipment, self::nameOf($job, $nth))
                : $this->rules->choose(shipment: $shipment, job: $job, reference: self::nameOf($job, $nth), choice: $choice, units: $units, why: $why);
        } catch (NotAllowed $refusal) {
            throw new NotDone($refusal->getMessage(), previous: $refusal);
        }
    }

    private static function nameOf(ParcelJob $job, int $nth): string
    {
        return $job->value . '-' . $nth;
    }

    /** In the transaction that writes the ask down: what the owner changes from then on concerns other parcels. */
    public function noteAsked(?WayBack $way): void
    {
        $way === null || $this->rules->noteAsked($way);
    }
}
