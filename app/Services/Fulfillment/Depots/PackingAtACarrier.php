<?php

namespace App\Services\Fulfillment\Depots;

use App\Enums\Fulfillment\PatternOfAPlace;
use App\Models\CarrierPlace;
use App\Services\AuditLogger;
use Illuminate\Support\Collection;

/** The orders a place of a shipping company is to pack, and the branches where a customer can take the goods. */
class PackingAtACarrier
{
    public function __construct(private readonly CarrierDesks $desks, private readonly AuditLogger $audit)
    {
    }

    /** @return list<array{order: string, lines: list<array{sku: string, name: ?string, units: int}>}> */
    public function waiting(CarrierPlace $place): array
    {
        $this->desks->mustBeOn($place->provider, $place->account_key, 'packs');

        return $this->desks->goods($place->provider)->ordersToPack($this->desks->account($place->provider, $place->account_key), $place->place_code);
    }

    /** Only an order the company has just named in this very place. */
    public function say(CarrierPlace $place, string $order, bool $isPickedOnly, ?int $by): DeskAnswer
    {
        if (!in_array($order, array_column($this->waiting($place), 'order'), true)) {
            throw new NotDone(translate('this_order_does_not_wait_to_be_packed_here'));
        }
        $answer = $this->desks->goods($place->provider)->sayPacked($this->desks->account($place->provider, $place->account_key), $order, $isPickedOnly);
        $this->audit->record(action: 'carrier_packing.said', subject: $place, after: ['order' => $order, 'picked_only' => $isPickedOnly, 'state' => $answer->state->value, 'by' => $by]);

        return $answer;
    }

    /**
     * The branches written down here as places of pick-up that the company says have every line.
     *
     * @param list<array{sku: string, units: int}> $lines
     * @return Collection<int, CarrierPlace>
     */
    public function branchesWith(string $provider, string $accountKey, string $city, array $lines): Collection
    {
        $this->desks->mustBeOn($provider, $accountKey, 'offers_pickup');
        $told = array_column($this->desks->goods($provider)->branchesWith($this->desks->account($provider, $accountKey), $city, $lines), 'code');

        return CarrierPlace::query()->ofAccount($provider, $accountKey)->where('pattern', PatternOfAPlace::PickUpInABranch)->where('is_active', true)->whereIn('place_code', $told)->orderBy('name')->get();
    }
}
