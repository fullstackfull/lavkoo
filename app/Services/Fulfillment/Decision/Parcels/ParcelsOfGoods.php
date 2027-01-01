<?php

namespace App\Services\Fulfillment\Decision\Parcels;

use App\Enums\Fulfillment\DeliveryShare;
use App\Enums\Fulfillment\ParcelJob;
use App\Enums\Geography\PlaceLevel;
use App\Services\Fulfillment\Decision\Data\DestinationAsked;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Data\PaymentAsked;
use App\Services\Fulfillment\Decision\Data\SellerAsked;
use App\Services\Fulfillment\Decision\Prices\DeliveryOfSeveralParcels;
use App\Services\Fulfillment\Support\ProviderCurrency;
use App\Services\Geography\Data\PlaceAsked;
use App\Services\Geography\Directory\DirectorySchema;
use App\Services\Shipping\DestinationCountryCode;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Splits the goods of a basket or an order into the parcels they leave in: one for each place they lie in. The basket and the order it becomes are split by the
 * same hand, so what was promised before the payment is what is decided after it.
 *
 * The branch, the speed and the policy of delivery are written down nowhere in the shop, so no rule may ask for them (`RuleFact::isRecorded()`).
 */
final class ParcelsOfGoods
{
    public function __construct(private readonly WhereGoodsLie $where, private readonly ProviderCurrency $currency, private readonly FactsTheShopHolds $facts, private readonly DeliveryOfSeveralParcels $delivery)
    {
    }

    /**
     * @param Collection<int, GoodsLine> $lines
     * @param array<string, FactsOfASale> $sales by the group of the lines
     * @param array<int, PlaceOfGoods> $places of lines whose place was settled before
     * @return list<ParcelOfGoods>
     */
    public function split(Collection $lines, DestinationAsked $to, array $sales, array $places = []): array
    {
        $lines = $this->facts->toldOf($lines);
        $open = $lines->filter(static fn (GoodsLine $line): bool => !isset($places[$line->id]));
        $places += $open->isEmpty() ? [] : $this->where->of($open, $to);

        $rates = $this->currency->forOneReading();
        $parcels = [];
        foreach ($lines->groupBy('group') as $group => $ofTheGroup) {
            $byPlace = $ofTheGroup->groupBy(static fn (GoodsLine $line): string => $places[$line->id]->key());
            $sharedBy = $byPlace->count() > 1 ? $sales[$group]->sharedBy ?? $this->delivery->of(self::marketOf($ofTheGroup)) : null;
            $delivery = $this->deliveryOfEach($byPlace, $sales[$group], $rates, self::marketOf($ofTheGroup), $sharedBy);
            foreach ($byPlace as $key => $ofOnePlace) {
                $parcels[] = $this->parcel((string) $key, $ofOnePlace->values(), $places, $to, $sales[$group], $rates, (float) $ofTheGroup->sum('stored'), $delivery[$key] ?? null, $sharedBy);
            }
        }

        return $parcels;
    }

    /** @param Collection<int, GoodsLine> $lines @param array<int, PlaceOfGoods> $places */
    private function parcel(string $key, Collection $lines, array $places, DestinationAsked $to, FactsOfASale $sale, ProviderCurrency $rates, float $whole, ?string $delivery, ?DeliveryShare $sharedBy): ParcelOfGoods
    {
        $first = $lines->first();
        $place = $places[$first->id];
        $isMixed = $sharedBy !== null;
        $shop = self::marketOf($lines);
        $companies = $lines->map->legalEntityId()->unique();
        $currency = $sale->currency ?? $rates->forMarket($shop);
        // What is owed is shared out by what the goods cost, so the parcels together never ask for more than the whole.
        $cash = !$isMixed || $whole <= 0.0 ? $sale->owed : $sale->owed * (float) $lines->sum('stored') / $whole;
        $asked = $currency->fromStored($cash);

        return new ParcelOfGoods(key: $key, lines: $lines->all(), place: $place, asked: new ParcelAsked(
            job: ParcelJob::Deliver,
            seller: new SellerAsked(
                market: $shop === null ? null : StorefrontCountry::of($shop), legalEntityId: $companies->count() === 1 ? $companies->first() : null, channel: $sale->channel,
                sellerId: $first->sellerId, supplier: $place->isSuppliedByHolder ? $place->heldBy->provider : '', customerId: $sale->customerId, customerGroups: $this->facts->groupsOf($sale->customerId),
                influencerShopId: $sale->influencerShopId,
            ),
            from: $place->from,
            to: $to,
            lines: $lines->map(static fn (GoodsLine $line) => $line->asked($place, $currency))->all(),
            payment: new PaymentAsked(how: $sale->how, cash: $asked === null ? (string) $cash : (string) $asked, cashCurrency: $cash > 0 && $asked !== null ? $currency->code() : null),
            warehouseId: $place->warehouseId, heldBy: $place->heldBy, suppliedByHolder: $place->isSuppliedByHolder, currency: $currency->code(), isMixed: $isMixed, at: now(),
            clock: $shop === null ? null : (StorefrontResolver::configuredStorefronts()[$shop]['timezone'] ?? null), customerPays: $delivery,
        ), sharedBy: $sharedBy);
    }

    /**
     * What the customer pays for the delivery of each parcel, by its place; none where it is not known, or several parcels are priced in different currencies.
     *
     * @param Collection<string, Collection<int, GoodsLine>> $byPlace
     * @return array<string, string>
     */
    private function deliveryOfEach(Collection $byPlace, FactsOfASale $sale, ProviderCurrency $rates, ?string $market, ?DeliveryShare $sharedBy): array
    {
        if ($sale->delivery === null || ($sharedBy !== null && $sale->currency === null && $market === null)) {
            return [];
        }
        $currency = $sale->currency ?? $rates->forMarket($market);
        $whole = $currency->fromStored($sale->delivery);

        return match (true) {
            $whole === null => [],
            $sharedBy === null => [$byPlace->keys()->first() => (string) $whole],
            default => $this->delivery->share($sharedBy, $whole, $currency->decimals(), $byPlace->all()) ?? [],
        };
    }

    /** The one market all these goods are sold in. @param Collection<int, GoodsLine> $lines */
    private static function marketOf(Collection $lines): ?string
    {
        $markets = $lines->map->market()->unique();

        return $markets->count() === 1 ? ($markets->first() ?? StorefrontResolver::fromConfig()->defaultCountry()) : null;
    }

    /** @param object|array<string, mixed>|null $address a saved address, or the copy an order keeps */
    public static function destination(object|array|null $address, ?string $country = null, ?PlaceAsked $place = null): DestinationAsked
    {
        $place ??= PlaceAsked::of($address);
        $number = static fn (string $key): ?int => is_numeric($value = data_get($address, $key)) && (int) $value > 0 ? (int) $value : null;
        $levels = $place->directoryId === null ? [] : self::levelsAbove($place->directoryId);

        return new DestinationAsked(
            country: DestinationCountryCode::of(data_get($address, 'country') ?? $country), governorateId: $number('region_id'), cityId: $place->cityId,
            centreId: $levels[PlaceLevel::Second->value] ?? null, districtId: $levels[PlaceLevel::District->value] ?? null, villageId: $levels[PlaceLevel::Locality->value] ?? null,
            postcode: trim((string) data_get($address, 'zip')) ?: null,
            areas: app(FactsTheShopHolds::class)->areasOf(data_get($address, 'country') ?? $country, data_get($address, 'state')),
        );
    }

    /** @return array<string, int> the places an address lies in, by their level in the directory */
    private static function levelsAbove(int $placeId): array
    {
        $path = DirectorySchema::isThere() ? DB::table('geo_places')->where('id', $placeId)->value('path') : null;

        return $path === null ? [] : DB::table('geo_places')->whereIn('id', [...array_filter(explode('/', (string) $path)), $placeId])->pluck('id', 'level')->map(intval(...))->all();
    }
}
