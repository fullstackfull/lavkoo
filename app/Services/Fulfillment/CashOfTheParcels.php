<?php

namespace App\Services\Fulfillment;

use App\Models\ProviderFulfillment;
use App\Models\ProviderFulfillmentItem;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\Data\CollectionPlan;
use Illuminate\Support\Collection;

/**
 * What ONE parcel collects at the door, where the order leaves in several: from two warehouses of one carrier, or what was added to an order after its
 * first parcel had gone.
 *
 * The parcels of an order together collect what the customer owes, to the smallest coin. A parcel whose carrier was already told a figure keeps it, for
 * the courier will ask for it whatever is decided here; the parcels that have not been sent share what is left, by the value of their lines. Where more
 * was already asked than is owed, no parcel can put that right, and the next one waits for a person.
 */
class CashOfTheParcels
{
    private const NOT_MADE_YET = 'new';

    public function __construct(private readonly CodAllocator $allocator)
    {
    }

    /**
     * @param Collection<int, ProviderFulfillmentItem> $shipmentItems this parcel's lines
     * @param Collection<int, ProviderFulfillmentItem> $allItems every line of the order that a provider sends and that was not cancelled
     * @return float|null what this parcel collects; null where the parcels cannot come to exactly what is owed
     */
    public function ofOne(CollectionPlan $plan, ProviderIdentity $provider, Collection $shipmentItems, Collection $allItems, int $decimals): ?float
    {
        $share = $plan->codByProvider[$provider->code()] ?? 0.0;
        if (!$plan->isCod || $plan->blockedReason !== null || $shipmentItems->isEmpty()) {
            return $share;
        }

        $parcels = $allItems->toBase()->groupBy(self::keyOf(...));
        $own = self::keyOf($shipmentItems->first());
        if ($parcels->except([$own])->isEmpty()) {
            return $share;
        }

        $told = $this->alreadyTold(fulfillmentIds: $allItems->pluck('provider_fulfillment_id')->filter()->unique()->values()->all(), except: $own);
        $coins = 10 ** $decimals;
        $left = (int) round(array_sum($plan->codByProvider) * $coins) - (int) round(array_sum($told) * $coins);
        if ($left < 0) {
            return null;
        }

        $shares = $this->allocator->allocate(
            amountOwed: $left / $coins,
            valueByCollector: $parcels->except(array_keys($told))->map(static fn (Collection $lines): float => (float) $lines->sum('line_total'))->all(),
            decimals: $decimals,
        );

        return $shares[$own] ?? null;
    }

    /** The parcel a line is in. Lines no parcel was made of yet will leave in one parcel of their provider. */
    public static function keyOf(ProviderFulfillmentItem $line): string
    {
        return $line->provider . ':' . ($line->provider_fulfillment_id ?? self::NOT_MADE_YET);
    }

    /**
     * @param list<int> $fulfillmentIds
     * @return array<string, float> what the other parcels were sent out to collect, by parcel
     */
    private function alreadyTold(array $fulfillmentIds, string $except): array
    {
        $told = [];
        foreach (ProviderFulfillment::whereKey($fulfillmentIds)->get() as $parcel) {
            $key = $parcel->provider . ':' . $parcel->id;
            if ($key !== $except && !$parcel->status->isCancellableLocally()) {
                $told[$key] = (float) $parcel->cod_amount;
            }
        }

        return $told;
    }
}
