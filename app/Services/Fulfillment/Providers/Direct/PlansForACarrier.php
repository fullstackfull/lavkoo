<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Models\DirectParcel;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Contracts\KnowsMoreOfItsParcels;
use App\Services\Fulfillment\Data\MoneyAssessment;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\OwnGoods\BoxOfAParcel;
use App\Services\Fulfillment\OwnGoods\FactsOfAParcel;
use App\Services\Fulfillment\OwnGoods\ParcelPlan;
use Illuminate\Support\Collection;

/** What only the carrier knows about a parcel: whether it takes it, from where, under which service, and what it asks for it. */
abstract class PlansForACarrier implements KnowsMoreOfItsParcels
{
    public function __construct(protected readonly DirectParcels $book)
    {
    }

    /**
     * @return array<string, mixed> the columns of `direct_parcels` that are the carrier's to say
     *
     * @throws DirectRefusal where this carrier does not take the parcel
     */
    abstract protected function columnsOf(DirectPlan $plan): array;

    public function factsOf(ParcelPlan $plan, Collection $lines, array $units, MoneyAssessment $money): FactsOfAParcel
    {
        $planned = $this->book->planned($plan->order, $plan->account, $plan->leavesFrom, $plan->box, $lines, $units, $money);
        $columns = $this->ask($planned);
        $price = $columns['price'] ?? null;
        if ($price !== null && $plan->box->seenPrice !== null && $price > $plan->box->seenPrice) {
            throw DirectRefusal::because('direct_price_changed');
        }
        $service = (string) ($columns['service'] ?? '');
        if ($plan->decision->service !== '' && $plan->decision->service !== $service) {
            throw DirectRefusal::because('direct_this_account_has_no_such_service', $plan->decision->service);
        }

        return new FactsOfAParcel(columns: $columns + $planned->columns(), service: $service, price: $price, currency: $columns['price_currency'] ?? null);
    }

    public function keep(ProviderFulfillment $shipment, FactsOfAParcel $facts): void
    {
        $this->book->keep($shipment, $facts);
    }

    public function boxOf(ProviderFulfillment $shipment): BoxOfAParcel
    {
        return $this->book->boxOf(DirectParcel::where('provider_fulfillment_id', $shipment->id)->first());
    }

    /** @return array<string, mixed> @throws DirectRefusal */
    protected function ask(DirectPlan $plan): array
    {
        try {
            return $this->columnsOf($plan);
        } catch (ProviderUnavailableException $silence) {
            throw new DirectRefusal($silence->getMessage(), previous: $silence);
        }
    }
}
